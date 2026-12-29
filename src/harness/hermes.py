import base64
import json
import mimetypes
import os
import shutil
import sys
import tempfile
import threading
import time
import uuid
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from datetime import datetime
from pathlib import Path

inspecting = sys.argv[0] == "-"
options = json.loads(sys.argv[1] if inspecting else Path(sys.argv[1]).read_text())
profile = options.get("store") or options["profile"]
if profile:
    os.environ["HERMES_HOME"] = profile
if not inspecting:
    os.environ["HERMES_INTERACTIVE"] = "1"
    os.environ["HERMES_SINGLE_QUERY_SESSION"] = "1"

output = sys.stdout
sys.stdout = sys.stderr
lock = threading.Lock()
phase = "startup"
stopped = threading.Event()
steering = set()
jobs = {}
failed_jobs = set()
cancel_pending = threading.Event()
task_id = str(uuid.uuid4())


def emit(event):
    with lock:
        print(json.dumps(event, ensure_ascii=False), file=output, flush=True)


def report_job(identifier, status, **details):
    emit({"type": "background_job", "job": {"id": identifier, "status": status, **details}})


def owned_job(identifier):
    process = process_registry.get(identifier)
    if process and process.id == identifier and process.owner_task_id == task_id:
        return process
    return None


def cancel_job(identifier):
    if not owned_job(identifier):
        return "lost"
    process_registry.kill_process(identifier)
    if not owned_job(identifier) or process_registry.poll(identifier)["status"] != "exited":
        return "lost"
    return "cancelled" if stopped.is_set() or cancel_pending.is_set() else "timed_out"


def monitor_jobs():
    # A job can finish or expire long before the model returns.
    while active.is_set() or jobs:
        for identifier, deadline in list(jobs.items()):
            state = process_registry.poll(identifier) if owned_job(identifier) else {"status": "lost"}
            status = state["status"]
            if status == "running":
                if not stopped.is_set() and not cancel_pending.is_set() and time.time() < deadline:
                    continue
                status = cancel_job(identifier)
            elif status == "exited":
                status = "completed" if state.get("exit_code") == 0 else "failed"
            else:
                status = "lost"
            jobs.pop(identifier)
            report_job(identifier, status, exit_code=state.get("exit_code"))
            if status != "completed":
                failed_jobs.add(identifier)
        if active.is_set() or jobs:
            time.sleep(0.25)


def tool_event(identifier, name, arguments, result=None):
    reasoning_delta(None)
    state = {"input": arguments, "status": "running"}
    if result is not None:
        try:
            data = json.loads(result) if isinstance(result, str) else result
        except json.JSONDecodeError:
            data = None
        data = data if isinstance(data, dict) else {}
        failed = data.get("error") or data.get("success") is False
        state.update(output=result, status="error" if failed else "completed")
        if name == "terminal" and data.get("session_id") and not (
            data.get("persist_on_release") or arguments.get("persist_on_release")
        ):
            job_id = data["session_id"]
            process = owned_job(job_id)
            if not process:
                failed_jobs.add(job_id)
                report_job(job_id, "lost")
            else:
                timeout = float(arguments.get("timeout") or options["timeout"])
                deadline = process.started_at + timeout
                report_job(job_id, "running", deadline=int(deadline * 1000),
                           remaining_ms=max(0, int((deadline - time.time()) * 1000)))
                jobs[job_id] = deadline
    emit({"type": "tool_use", "part": {"callID": identifier, "tool": name, "state": state}})


def read_controls():
    with control:
        for line in control:
            request = json.loads(line)
            if request.get("stop"):
                stopped.set()
                if active.is_set():
                    agent.interrupt()
                return
            identifier = request.get("steering_id")
            with control_lock:
                accepted = active.is_set() and agent.steer(request["text"], ticket=identifier)
                if identifier and accepted:
                    steering.add(identifier)
                elif identifier:
                    emit({"type": "steering_receipt", "id": identifier, "status": "not_accepted"})


def reasoning_delta(delta):
    global reasoning_id, reasoning_start, preview
    if not reasoning_id:
        if not delta:
            return
        reasoning_id = str(uuid.uuid4())
        reasoning_start = int(time.time() * 1000)
        preview = ""
    timing = {"start": reasoning_start}
    if delta:
        if len(preview) <= 32768:
            preview += delta[:32769 - len(preview)]
    else:
        timing["end"] = int(time.time() * 1000)
    emit({"type": "reasoning", "part": {"id": reasoning_id, "text": delta or preview, "time": timing}})
    if not delta:
        reasoning_id = None


def text_delta(delta):
    global block, last_text
    reasoning_delta(None)
    if delta is None and not block:
        return
    if not block:
        block = str(uuid.uuid4())
        last_text = ""
    if delta:
        last_text += delta
    emit({"type": "text", "part": {"id": block, "text": delta or "",
                                    "time": {} if delta is not None else {"end": int(time.time() * 1000)}}})
    if delta is None:
        block = None


def read_session(store, session_id, cwd):
    record = store.sessions.get(session_id)
    if not record or record.cwd != cwd:
        raise ValueError("Session not found in workspace")
    return store.messages.read_resume_conversations(session_id)


def emit_automation_history(store, session_id, cwd, history):
    # A profile can hold unrelated jobs. Only a native create receipt in this conversation proves ownership.
    calls = set()
    owned = set()
    for row in history:
        message = row.as_openai_message()
        if message["role"] == "assistant":
            for call in message.get("tool_calls") or []:
                function = call.get("function", {})
                if function.get("name") != "cronjob_manage":
                    continue
                try:
                    arguments = json.loads(function["arguments"])
                except (KeyError, TypeError, json.JSONDecodeError):
                    continue
                if isinstance(arguments, dict) and arguments.get("action") == "create":
                    calls.add(call["id"])
        if message["role"] != "tool" or message.get("tool_call_id") not in calls:
            continue
        calls.remove(message["tool_call_id"])
        try:
            receipt = json.loads(message["content"])
        except (TypeError, json.JSONDecodeError):
            continue
        if isinstance(receipt, dict) and receipt.get("success") is True and receipt.get("job_id"):
            owned.add(receipt["job_id"])
    turns, missing = [], []
    if owned:
        from cron.executions import list_executions
        from persistence.authority.bindings import cron_request_id

        for job_id in sorted(owned):
            executions = []
            cursor = None
            while True:
                page = list_executions(job_id=job_id, limit=500, before_claimed_at=cursor)
                executions.extend(page)
                if len(page) < 500:
                    break
                cursor = page[-1]["claimed_at"]
            for run in executions:
                if run["status"] in ("unknown", "missed"):
                    missing.append(run["id"])
                    continue
                if run["status"] not in ("completed", "failed", "cancelled"):
                    continue
                request = cron_request_id(job_id, run["id"])
                admissions = store.admissions.match(request_id=request)
                if len(admissions) != 1:
                    missing.append(run["id"])
                    continue
                target = admissions[0].target_session_id
                record = store.sessions.get(target)
                if not record or record.source != "cron" or target == session_id:
                    missing.append(run["id"])
                    continue
                replies = store.messages.read_resume_conversations(target).model
                if sum(row.role == "user" for row in replies) != 1:
                    missing.append(run["id"])
                    continue
                answers = [row for row in replies if row.role == "assistant" and row.message_uid]
                if not answers or not run["finished_at"]:
                    missing.append(run["id"])
                    continue
                turns.append({
                    "type": "native.automation_turn", "harness": "hermes", "source": "automation",
                    "id": request, "automation_id": job_id, "owner_session_id": session_id,
                    "session_id": target, "scope": "independent_reply", "status": run["status"],
                    "assistant_message_ids": [row.message_uid for row in answers],
                    "response": "\n\n".join(row.content for row in answers if isinstance(row.content, str)),
                    "completion_id": run["id"],
                    "completed_at": int(datetime.fromisoformat(run["finished_at"]).timestamp() * 1000)
                })
    if not owned and not inspecting:
        return
    turns.sort(key=lambda turn: (turn["completed_at"], turn["id"]))
    emit({"type": "native.automation_history", "harness": "hermes", "owner_session_id": session_id,
          "directory": cwd, "profile_data_directory": str(get_hermes_home()), "turns": turns,
          "status": "partial" if missing else "complete", "failed_execution_ids": missing})


try:
    from hermes_constants import get_hermes_home, parse_reasoning_effort

    if inspecting and options.get("session"):
        from persistence_assembly import open_persistence_reader

        with open_persistence_reader(get_hermes_home()) as store:
            session_id = options["session"]
            cwd = str(Path(options["directory"]).resolve())
            emit_automation_history(store, session_id, cwd, read_session(store, session_id, cwd).display)
        sys.exit(0)

    from run_agent import AIAgent

    provider = options["provider"]
    url = os.environ.pop("AIHELPER_PROVIDER_URL") if options["explicitUrl"] else None
    key = os.environ.pop("AIHELPER_PROVIDER_KEY") if options["explicitKey"] else None
    if inspecting:
        from agent.models_dev import get_model_info
        from hermes_cli.config import load_config
        from agent.reasoning_effort import offered_effort_levels
        from hermes_cli.models import fetch_api_models, list_available_providers, provider_model_ids
        from hermes_cli.runtime_provider import resolve_runtime_provider

        config = load_config()
        default = config.get("model")
        providers = [provider] if provider and options["explicitKey"] else [
            entry["id"] for entry in list_available_providers()
            if entry["authenticated"] and (not provider or provider == entry["id"])
        ]
        models = []
        for source in providers:
            if provider and (key is not None or url):
                runtime = resolve_runtime_provider(requested=provider, explicit_api_key=key,
                                                   explicit_base_url=url if key is not None else None)
                if runtime["provider"] != source or (url and runtime["base_url"] != url):
                    raise ValueError("Provider mismatch")
                identifiers = fetch_api_models(runtime.get("api_key"), runtime["base_url"],
                                               api_mode=runtime["api_mode"]) or []
            else:
                identifiers = provider_model_ids(source, force_refresh=True)
            for model in identifiers:
                item = {"name": source + "/" + model, "owned_by": source,
                        "default": isinstance(default, dict) and default.get("provider") == source
                        and default.get("default") == model}
                info = get_model_info(source, model, config=config)
                if info:
                    item.update(context_length=info.context_window or None, max_output_tokens=info.max_output or None,
                                supports_image_to_text=info.supports_vision(), supports_temperature=info.temperature,
                                open_weights=info.open_weights,
                                supports_tools=info.tool_call, supports_effort=info.reasoning,
                                efforts=offered_effort_levels(source, model, url) if info.reasoning else [])
                    if info.has_cost_data():
                        item["costs"] = {"input": info.cost_input / 1e6, "output": info.cost_output / 1e6}
                        if info.cost_cache_read is not None:
                            item["costs"]["input_cached"] = info.cost_cache_read / 1e6
                        if info.cost_cache_write is not None:
                            item["costs"]["input_cache_write"] = info.cost_cache_write / 1e6
                models.append(item)
        if models and not any(item["default"] for item in models):
            models[0]["default"] = True
        emit(models)
        sys.exit(0)

    from agent.runtime_scope import bind_profile_scope
    from agent.session_source import CLI_FAMILY_SOURCES
    from hermes_cli.gateway_session_store import SurfaceLabelReader
    from hermes_cli.runtime_provider import resolve_runtime_provider
    from persistence_assembly import open_persistence, profile_scope
    from terminal_backends.process_registry import process_registry

    control = os.fdopen(os.dup(0), encoding="utf-8")
    prompt = json.loads(control.readline())["text"]
    active = threading.Event()
    control_lock = threading.Lock()
    threading.Thread(target=read_controls, daemon=True).start()
    model = options["model"]
    with bind_profile_scope(options["profile"] or get_hermes_home()):
        runtime = resolve_runtime_provider(requested=provider, target_model=model, explicit_api_key=key,
                                           explicit_base_url=url if key is not None else None)
    if runtime["provider"] != provider or (url and runtime["base_url"] != url):
        raise ValueError("Provider mismatch")
    with ExitStack() as stack:
        store = stack.enter_context(open_persistence(profile_scope(), eager=True))
        session_id = options["session"]
        cwd = os.getcwd()
        if not session_id and options["resume"]:
            sessions = SurfaceLabelReader(store).search_sessions(
                source=sorted(CLI_FAMILY_SOURCES), workspace_key=cwd, limit=1, skip_launch_stubs=True
            )
            if sessions:
                session_id = sessions[0]["id"]
        conversation = None
        if session_id:
            conversation = read_session(store, session_id, cwd)
            store.sessions.reopen(session_id)

        if options["skills"]:
            directory = get_hermes_home() / "skills"
            directory.mkdir(mode=0o700, parents=True, exist_ok=True)
            skills = stack.enter_context(tempfile.TemporaryDirectory(dir=directory, prefix="aihelper-"))
            shutil.copytree(options["skills"], skills, dirs_exist_ok=True)

        if options["servers"]:
            from tools.mcp.manager import register_mcp_servers, get_registered_mcp_server_names, shutdown_all_managers

            servers = {}
            for name, server in options["servers"].items():
                headers = {}
                if server["tokenVariable"]:
                    headers["Authorization"] = "Bearer " + os.environ.pop(server["tokenVariable"])
                if not server["reuse"]:
                    headers["Connection"] = "close"
                servers[name] = {"url": server["url"], "headers": headers, "timeout": 300, "connect_timeout": 300}
            stack.callback(shutdown_all_managers)
            register_mcp_servers(servers)
            registered = get_registered_mcp_server_names()
            if any(server["required"] and name not in registered for name, server in options["servers"].items()):
                raise RuntimeError("Required MCP server unavailable")

        images, notes = [], []
        for path in options["files"]:
            mime = mimetypes.guess_type(path)[0]
            if mime in ("image/png", "image/jpeg", "image/gif", "image/webp"):
                data = base64.b64encode(Path(path).read_bytes()).decode("ascii")
                images.append({"type": "image_url", "image_url": {"url": f"data:{mime};base64,{data}"}})
            else:
                notes.append(path)
        if notes:
            prompt += "\n\nAttached files: " + ", ".join(notes)
        if images:
            prompt = [{"type": "text", "text": prompt}, *images]

        block, last_text, reasoning_id = None, "", None
        agent = AIAgent(
            model=model, provider=provider, requested_provider=provider, api_key=runtime.get("api_key"),
            api_mode=runtime.get("api_mode"), base_url=runtime.get("base_url"),
            credential_pool=runtime.get("credential_pool"), acp_command=runtime.get("command"),
            acp_args=runtime.get("args"), quiet_mode=True, platform="cli", cwd=cwd,
            session_id=session_id, persistence=store, skip_memory=not options["memory"],
            skip_background_review=not options["memory"], fallback_model={},
            disabled_toolsets=["memory"] if not options["memory"] else None,
            skip_context_files=options["isolated"], ephemeral_system_prompt=options["system"],
            reasoning_config=parse_reasoning_effort(options["effort"]) if options["effort"] else None,
            stream_delta_callback=text_delta, reasoning_callback=reasoning_delta,
            tool_start_callback=tool_event, tool_complete_callback=tool_event
        )
        stack.callback(agent.close)
        context = {"type": "native.context", "harness": "hermes", "session_id": agent.session_id,
                   "directory": cwd, "profile_data_directory": str(get_hermes_home())}
        emit({**context, "state": "prepared"})
        history = []
        if conversation:
            emit_automation_history(store, session_id, cwd, conversation.display)
            history = [row.as_openai_message() for row in conversation.model]
        active.set()
        if stopped.is_set():
            raise RuntimeError("Stopped before submission")
        executor = stack.enter_context(ThreadPoolExecutor(max_workers=1))
        stack.callback(cancel_pending.set)
        monitor = executor.submit(monitor_jobs)
        try:
            emit({"type": "step_start", "sessionID": agent.session_id})
            phase = "inference"
            emit({**context, "state": "delivered"})
            result = agent.run_conversation(prompt, conversation_history=history, task_id=task_id,
                                            persist_user_message_uid=task_id)
        finally:
            with control_lock:
                active.clear()
                for identifier in steering:
                    evidence = agent.steer_evidence(identifier)
                    unread = agent.withdraw_steer(identifier)
                    status = "not_accepted" if unread else "accepted" if evidence == "consumed" else "unconfirmed"
                    emit({"type": "steering_receipt", "id": identifier, "status": status})
        reasoning_delta(None)
        session_id = result.get("session_id") or agent.session_id
        if session_id != context["session_id"]:
            context["session_id"] = session_id
            emit({**context, "state": "prepared"})
        rows = store.messages.read_resume_conversations(session_id).model
        boundary = next((i for i, row in enumerate(rows) if row.message_uid == task_id and row.role == "user"), None)
        if boundary is not None:
            emit({"type": "prompt_admitted", "sessionID": session_id, "promptID": task_id})
            for row in rows[boundary + 1:]:
                if row.role == "assistant" and row.message_uid:
                    emit({"type": "assistant_message", "messageID": row.message_uid})

        final = result.get("final_response") or ""
        success = result.get("completed") and not any(result.get(key) for key in ("failed", "partial", "interrupted"))
        if success and final and final.strip() != last_text.strip():
            text_delta(final.removeprefix(last_text))
        text_delta(None)
        if jobs:
            emit({**context, "state": "delivered", "accepts_steering": False})
        if success:
            phase = "background"
        monitor.result()
        success = success and not failed_jobs and not stopped.is_set()
        emit({"type": "step_finish", "part": {
            "tokens": {"input": agent.session_input_tokens, "output": agent.session_output_tokens,
                       "cache": {"read": agent.session_cache_read_tokens, "write": agent.session_cache_write_tokens}},
            "cost": agent.session_estimated_cost_usd, "reason": "stop" if success else "error"
        }})
        if not success:
            raise RuntimeError("No verified completion")
        emit({**context, "state": "settled", "outcome": "completed"})
        emit({"type": "run_complete"})
except Exception as error:
    if not inspecting:
        for identifier in jobs:
            report_job(identifier, "lost" if cancel_job(identifier) == "lost" else "cancelled")
        emit({"type": "error", "phase": phase, "error": {
            "type": "hermes.stopped" if stopped.is_set() else
                    "provider.error" if phase == "inference" else "hermes." + phase,
            "message": "Hermes Agent stopped." if stopped.is_set() else f"Hermes Agent failed during {phase}.",
            "status": getattr(error, "status_code", None), "requestID": getattr(error, "request_id", None)
        }})
    sys.exit(1)
