import { execFileSync, spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { readFileSync } from 'node:fs';
import { mkdir, mkdtemp, realpath, rm, stat, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { basename, delimiter, isAbsolute, join, resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { Readable } from 'node:stream';
import { setTimeout as sleep } from 'node:timers/promises';
import { pathToFileURL } from 'node:url';

if (process.argv[2] === '--aihelper-client') {
    let [binary, registration, ...args] = process.argv.slice(3);
    let environment = process.env;
    let local =
        ['service status', 'debug paths', 'mcp add', 'plugin add', 'plugin remove'].includes(
            args.slice(0, 2).join(' ')
        ) || ['--help', '-h', '--version', '-v'].includes(args[0]);
    if (!local) {
        try {
            let connection = JSON.parse(readFileSync(registration, 'utf8'));
            let url = new URL(connection.url);
            if (
                url.protocol !== 'http:' ||
                url.hostname !== '127.0.0.1' ||
                url.username ||
                url.password ||
                typeof connection.password !== 'string' ||
                connection.password === ''
            )
                throw new Error();
            for (let index = 0; index < args.length && args[index] !== '--'; index++) {
                let argument = args[index];
                if (argument === '--standalone' || argument.startsWith('--standalone=')) throw new Error();
                if (argument !== '--server' && !argument.startsWith('--server=')) continue;
                let target = argument === '--server' ? args[index + 1] : argument.slice(9);
                if (new URL(target).href !== url.href) throw new Error();
                args.splice(index, argument === '--server' ? 2 : 1);
                index--;
            }
            args.unshift('--server', url.href);
            environment = { ...environment, OPENCODE_PASSWORD: connection.password };
        } catch {
            process.stderr.write('OpenCode must use the private aihelper server for this run.\n');
            process.exit(1);
        }
    }
    let result = spawnSync(binary, args, { env: environment, stdio: 'inherit' });
    process.exit(result.status ?? 1);
}

let [binary, timeoutSeconds, rawOptions] = process.argv.slice(2);
let options = JSON.parse(rawOptions);
let fallbackRuntime = Number(timeoutSeconds) * 1000;
let password = randomBytes(32).toString('base64url');
let environment = { ...process.env, PWD: process.cwd(), OPENCODE_PASSWORD: password };
let input = createInterface({ input: process.stdin });
let messages = input[Symbol.asyncIterator]();
let events = new AbortController();
let server;
let endpoint;
let profileLock;
let clientDirectory;
let session;
let promptID = `msg_${randomBytes(13).toString('hex')}`;
let path;
let directory;
let profileDataDirectory;
let stopTask;
let promotedAt;
let stopping = false;
let finished = false;
let terminalError = false;
let successful = false;
let submitting = false;
let admitted = false;
let promoted = false;
let visible = false;
let shared = false;
let executionActive = false;
let precedingAutomation = [];
let precedingInput = false;
let executionOwned = false;
let outcome;
let streamLost = false;
let recovering = false;
let submissions = Promise.resolve();
let waiting = [];
let ownedInputs = new Set([promptID]);
let deliveredInputs = new Set();
let cancelledInputs = new Set();
let queuedInputs = new Map();
let reportedInputs = new Set();
let assistantSteps = new Map();
let jobs = new Map();
let expectedJobs = new Set();
let expectedChildren = new Set();
let ownedSessions = new Set();
let handledRequests = new Set();
let background = false;
let signalChange;
let changed = new Promise(resolve => {
    signalChange = resolve;
});

function notify() {
    signalChange();
    changed = new Promise(resolve => {
        signalChange = resolve;
    });
}

function emit(event) {
    process.stdout.write(JSON.stringify(event) + '\n');
}

function fail(type, message, fields = {}) {
    terminalError = true;
    emit({ type: 'error', ...fields, error: { type, message } });
}

async function request(path, method = 'GET', body, signal = AbortSignal.timeout(2500)) {
    return fetch(new URL(path, endpoint), {
        method,
        headers: {
            Authorization: `Basic ${Buffer.from(`opencode:${password}`).toString('base64')}`,
            'Content-Type': 'application/json',
            'x-opencode-directory': encodeURIComponent(process.cwd())
        },
        redirect: 'error',
        body: body === undefined ? undefined : JSON.stringify(body),
        signal
    });
}

async function read(path) {
    let response = await request(path);
    if (response.status === 404) return null;
    if (!response.ok) throw new Error('OpenCode status is unavailable.');
    return await response.json();
}

async function startServer() {
    // Keep the lease in the native server process, even if its bridge exits unexpectedly.
    server = spawn(
        'flock',
        [
            '--nonblock',
            '--no-fork',
            '--conflict-exit-code',
            '75',
            profileLock,
            binary,
            'serve',
            '--stdio',
            '--hostname',
            '127.0.0.1',
            '--port',
            '0'
        ],
        { env: environment }
    );
    server.stderr.pipe(process.stderr);
    let output = createInterface({ input: server.stdout });
    let ready = false;
    let [line] = await Promise.race([
        once(output, 'line', { signal: AbortSignal.timeout(5000) }),
        once(server, 'close').then(([code]) => {
            if (!ready && code === 75) {
                fail('opencode.profile_busy', 'An aihelper OpenCode server already owns this profile.', {
                    phase: 'startup'
                });
            }
            throw new Error('OpenCode server exited before readiness.');
        })
    ]);
    ready = true;
    endpoint = new URL(JSON.parse(line).url);
    if (endpoint.protocol !== 'http:' || endpoint.hostname !== '127.0.0.1') {
        throw new Error('Invalid loopback endpoint.');
    }
}

async function shutdownServer() {
    let child = server;
    if (!child?.pid || child.exitCode !== null || child.signalCode !== null) return;
    let cleanup = setTimeout(() => child.kill('SIGKILL'), 1500);
    child.stdin.end();
    await once(child, 'close').catch(() => {});
    clearTimeout(cleanup);
}

async function prepareWebSearch() {
    let directory = new URLSearchParams({ 'location[directory]': process.cwd() });
    let configPath = `/api/config?${directory}`;
    let config = await read(configPath);
    let choice = config?.findLast(entry => entry.info?.websearch !== undefined)?.info.websearch;

    async function configured(provider) {
        // Server readiness precedes application of its web search policy and settings.
        for (let delay of [0, 150, 300, 600]) {
            if (delay) await sleep(delay);
            if (stopping) return false;
            let plugins = await read(`/api/plugin?${directory}`).catch(() => null);
            if (
                !['opencode.config.policy', 'opencode.config.websearch'].every(id =>
                    plugins?.data.some(plugin => plugin.id === id && plugin.state.status === 'active')
                )
            )
                continue;
            if (!provider) return true;
            let providers = await read(`/api/websearch/provider?${directory}`).catch(() => null);
            if (providers?.data.some(item => item.id === provider)) return true;
        }
        return false;
    }

    if (choice === false) {
        if (!(await configured())) throw new Error('Could not verify disabled OpenCode web search.');
        return;
    }
    if (choice?.provider && choice.provider !== 'random' && (await configured(choice.provider))) return;
    if (stopping) return;

    // Inline settings override project config, but not managed settings. Retain the existing inline document.
    let inline = config?.findLast(entry => entry.type === 'document' && !entry.path)?.info;
    environment.OPENCODE_CONFIG_CONTENT = JSON.stringify({ ...inline, websearch: false });
    await shutdownServer();
    if (stopping) return;
    await startServer();
    config = await read(configPath);
    if (
        config?.findLast(entry => entry.info?.websearch !== undefined)?.info.websearch !== false ||
        !(await configured())
    ) {
        throw new Error('Could not disable unconfigured OpenCode web search.');
    }
}

function context(state, event) {
    if (recovering && state === 'delivered') return;
    emit({
        type: 'native.context',
        harness: 'opencode',
        state,
        session_id: session,
        directory,
        profile_data_directory: profileDataDirectory,
        prompt_id: promptID,
        native_event_id: event?.id,
        native_sequence: event?.durable?.seq,
        input_id: event?.data?.inboxID,
        outcome: state === 'settled' ? outcome : undefined
    });
}

function admittedPrompt() {
    if (admitted) return;
    admitted = true;
    emit({ type: 'prompt_admitted', sessionID: session, promptID });
}

function render(type, part, timestamp = Date.now()) {
    emit({ type, sessionID: session, timestamp, part });
}

function step(messageID, timestamp) {
    if (!assistantSteps.has(messageID)) {
        let info = { started: timestamp, parts: new Map(), tools: new Map(), ended: false };
        assistantSteps.set(messageID, info);
        render('step_start', { id: `prt_${messageID}_step_start`, messageID }, timestamp);
    }
    return assistantSteps.get(messageID);
}

function renderText(messageID, kind, ordinal, text, timestamp, complete, eventID) {
    let info = step(messageID, timestamp);
    let key = `${kind}:${ordinal}`;
    let part = info.parts.get(key);
    if (!part) {
        part = {
            id: eventID ? eventID.replace(/^evt_/, 'prt_') : `prt_${messageID.replace(/^msg_/, '')}_${kind}-${ordinal}`,
            text: '',
            started: timestamp,
            ended: false
        };
        info.parts.set(key, part);
    }
    if (part.ended) return;
    if (complete && !text.startsWith(part.text)) {
        fail('opencode.part_mismatch', 'OpenCode could not reconcile a streamed part with its native message.', {
            phase: 'reconcile'
        });
        return;
    }
    let delta = complete ? text.slice(part.text.length) : text;
    part.text += delta;
    if (kind === 'text') {
        render(
            'text',
            {
                id: part.id,
                messageID,
                text: delta,
                time: { start: part.started, ...(complete ? { end: timestamp } : {}) }
            },
            timestamp
        );
    } else if (complete) {
        render(
            'reasoning',
            { id: part.id, messageID, text: part.text, time: { start: part.started, end: timestamp } },
            timestamp
        );
    } else if (delta) {
        render('reasoning', { id: part.id, messageID, text: delta, time: { start: part.started } }, timestamp);
    }
    part.ended = complete;
}

function renderTool(messageID, item, timestamp) {
    let info = step(messageID, timestamp);
    let existing = info.tools.get(item.id);
    if (existing?.ended) return;
    let state = item.state;
    if (!['completed', 'error'].includes(state.status)) return;
    let textParts = (state.content ?? []).filter(content => content.type === 'text').map(content => content.text);
    let output = ['shell', 'bash'].includes(item.name) ? (textParts[0] ?? '') : textParts.filter(Boolean).join('\n');
    if (item.name === 'read' && output.startsWith('{')) {
        try {
            let page = JSON.parse(output);
            if (typeof page.content === 'string' && (page.type === 'text-page' || page.encoding === 'utf8')) {
                output = page.content;
            }
            if (Array.isArray(page.entries)) {
                output = page.entries
                    .map(entry => (typeof entry === 'string' ? entry : entry.path))
                    .filter(Boolean)
                    .join('\n');
            }
        } catch {
            // The native tool output is already usable if it is not a page envelope.
        }
    }
    render(
        'tool_use',
        {
            id: item.id,
            messageID,
            tool: item.name ?? existing?.name ?? 'tool',
            state: {
                status: state.status,
                input: state.input ?? existing?.input ?? {},
                ...(state.status === 'completed' ? { output } : { error: state.error?.message ?? output }),
                metadata: state.metadata
            }
        },
        timestamp
    );
    info.tools.set(item.id, { ...existing, ended: true });
    let shellID = state.metadata?.shellID ?? state.metadata?.metadata?.shellID;
    if (['generate_image', 'generate_video'].includes(item.name) && typeof state.metadata?.jobID === 'string') {
        expectedJobs.add(state.metadata.jobID);
    }
    if (
        ['shell', 'bash'].includes(item.name) &&
        shellID &&
        (state.input?.background === true || state.metadata?.status === 'running')
    )
        expectedJobs.add(shellID);
    if (
        item.name === 'subagent' &&
        state.metadata?.status === 'running' &&
        typeof state.metadata.sessionID === 'string'
    ) {
        expectedChildren.add(state.metadata.sessionID);
    }
    if (shellID && state.input?.background === true && jobs.has(shellID)) {
        let job = jobs.get(shellID);
        job.runtime = Number(state.input.timeout) || fallbackRuntime;
        reportJob(job, job.native.status);
    }
}

function finishStep(messageID, data, timestamp) {
    let info = step(messageID, timestamp);
    if (info.ended) return;
    info.ended = true;
    render(
        'step_finish',
        {
            id: `prt_${messageID}_step_finish`,
            messageID,
            reason: data.finish,
            tokens: data.tokens,
            cost: data.cost,
            snapshot: data.snapshot
        },
        timestamp
    );
}

function renderNative(event) {
    let data = event.data;
    let messageID = data.assistantMessageID;
    if (typeof messageID !== 'string') return;
    let time = event.created ?? Date.now();
    if (event.type === 'session.step.started') {
        step(messageID, time);
        return;
    }
    if (!assistantSteps.has(messageID)) return;
    if (event.type === 'session.step.ended') {
        finishStep(messageID, data, time);
        return;
    }
    if (event.type === 'session.retry.scheduled') {
        emit({
            type: 'retry',
            sessionID: session,
            timestamp: time,
            messageID,
            attempt: data.attempt,
            nextRetryAt: data.at,
            error: data.error
        });
        return;
    }
    let partEvent = /^session\.(text|reasoning)\.(started|delta|ended)$/.exec(event.type);
    if (partEvent) {
        let [, kind, status] = partEvent;
        if (status === 'started') {
            let info = assistantSteps.get(messageID);
            let key = `${kind}:${data.ordinal}`;
            info.parts.set(key, { id: event.id.replace(/^evt_/, 'prt_'), text: '', started: time, ended: false });
            return;
        }
        renderText(
            messageID,
            kind,
            data.ordinal,
            status === 'delta' ? data.delta : data.text,
            time,
            status === 'ended',
            event.id
        );
        return;
    }
    let tools = assistantSteps.get(messageID).tools;
    if (event.type === 'session.tool.input.started') tools.set(data.id, { name: data.name });
    if (event.type === 'session.tool.called') tools.set(data.id, { ...tools.get(data.id), input: data.input });
    if (event.type === 'session.tool.success' || event.type === 'session.tool.failed') {
        let tool = tools.get(data.id);
        if (!tool?.name) return;
        renderTool(
            messageID,
            {
                id: data.id,
                name: tool.name,
                state: {
                    status: event.type === 'session.tool.success' ? 'completed' : 'error',
                    input: tool.input,
                    content: data.content,
                    error: data.error,
                    metadata: data.metadata
                }
            },
            time
        );
    }
}

function reportJob(job, status, cancellation) {
    let info = job.native;
    let deadline = info.time.started + (job.runtime || fallbackRuntime);
    if (job.status === status && job.cancellation === cancellation && job.deadline === deadline) return;
    job.status = status;
    job.cancellation = cancellation;
    job.deadline = deadline;
    clearTimeout(job.timer);
    if (status !== 'running') clearTimeout(job.confirmationTimer);
    if (status === 'running' && !job.cancelReason) {
        job.timer = setTimeout(
            async () => {
                job.cancelReason = 'timeout';
                let response = await request(
                    `/api/experimental/job/${encodeURIComponent(info.id)}/cancel`,
                    'POST'
                ).catch(() => null);
                if (!response?.ok) {
                    reportJob(job, 'timeout', 'unconfirmed');
                    fail('opencode.background.timeout', 'OpenCode could not cancel an expired background job.', {
                        phase: 'background'
                    });
                    notify();
                    return;
                }
                if (job.status === 'running') {
                    job.confirmationTimer = setTimeout(() => {
                        if (job.status !== 'running') return;
                        reportJob(job, 'timeout', 'unconfirmed');
                        fail('opencode.background.timeout', 'OpenCode did not confirm background job cancellation.', {
                            phase: 'background'
                        });
                        notify();
                    }, 4000);
                    job.confirmationTimer.unref();
                }
            },
            Math.max(1, deadline - Date.now())
        );
        job.timer.unref();
    }
    emit({
        type: 'background_job',
        job: {
            id: info.id,
            kind: info.kind,
            session_id: info.sessionID,
            child_session_id: info.childSessionID,
            shell_id: info.shellID,
            started_at: info.time.started,
            status,
            deadline,
            remaining_ms: status === 'running' ? Math.max(0, deadline - Date.now()) : undefined,
            cancellation
        }
    });
}

function updateJob(info, confirmed = false) {
    let job = jobs.get(info.id);
    if (!job) {
        if (
            !ownedSessions.has(info.sessionID) ||
            (!confirmed && (!visible || info.status !== 'running' || info.time.started < promotedAt))
        )
            return;
        job = { native: info };
        jobs.set(info.id, job);
        background = true;
    }
    job.native = info;
    if (info.childSessionID) ownedSessions.add(info.childSessionID);
    let status = info.status;
    if (status === 'cancelled' && job.cancelReason) status = job.cancelReason;
    if (info.shellID && status === 'completed' && job.status !== 'completed' && job.status !== 'error') {
        // Shell completion and the job notification can be distinct native events.
        job.needsShell = true;
        job.confirmationTimer ??= setTimeout(() => {
            if (!job.needsShell) return;
            reportJob(job, 'lost', 'unconfirmed');
            fail('opencode.background.lost', 'OpenCode did not confirm the native shell result.', {
                phase: 'background'
            });
            notify();
        }, 4000);
        job.confirmationTimer.unref();
        return;
    }
    if (info.shellID && status === 'completed' && ['completed', 'error'].includes(job.status)) return;
    reportJob(job, status, info.status === 'cancelled' ? 'confirmed' : undefined);
}

async function reconcileJobs() {
    for (let job of jobs.values()) {
        if (!job.needsShell && job.status !== 'running') continue;
        if (!job.native.shellID) continue;
        let shell = (await read(`/api/shell/${encodeURIComponent(job.native.shellID)}`).catch(() => null))?.data;
        if (!shell) continue;
        let status = {
            running: 'running',
            timeout: 'timeout',
            killed: job.cancelReason ?? 'cancelled',
            exited: shell.exit === 0 ? 'completed' : 'error'
        }[shell.status];
        if (status) reportJob(job, status, shell.status === 'killed' ? 'confirmed' : undefined);
        if (status && status !== 'running') job.needsShell = false;
    }
}

async function reportNativeInput(delivery) {
    if (reportedInputs.has(delivery.id)) return;
    let payload = delivery.payload;
    if (!payload) {
        let message = (await read(`${path}/message/${encodeURIComponent(delivery.id)}`).catch(() => null))?.data;
        if (message?.id !== delivery.id || message.type !== 'user') return;
        payload = message;
    }
    let automation = payload.metadata?.automation;
    if (typeof automation?.id !== 'string') return;
    reportedInputs.add(delivery.id);
    emit({
        type: 'native.input',
        id: delivery.id,
        harness: 'opencode',
        source: 'automation',
        session_id: session,
        automation_id: automation.id,
        automation_name: typeof automation.name === 'string' ? automation.name : undefined,
        automation_run: typeof automation.run === 'number' ? automation.run : undefined,
        text: payload.text,
        scope: 'shared_turn',
        delivered_at: delivery.created,
        native_event_id: delivery.eventID
    });
}

async function permissionReply(requestInfo) {
    let owner = requestInfo.sessionID;
    if (!ownedSessions.has(owner) || handledRequests.has(requestInfo.id)) return;
    handledRequests.add(requestInfo.id);
    let ownsRequest =
        visible &&
        ownedSessions.has(owner) &&
        !shared &&
        !recovering &&
        (!requestInfo.source?.messageID || owner !== session || assistantSteps.has(requestInfo.source.messageID));
    let decision = ownsRequest && requestInfo.metadata?.required !== true ? 'once' : 'reject';
    let response = await request(
        `/api/session/${encodeURIComponent(owner)}/permission/${encodeURIComponent(requestInfo.id)}/reply`,
        'POST',
        {
            decision,
            ...(decision === 'reject'
                ? { message: 'This headless run cannot verify or obtain permission for this request.' }
                : {})
        }
    ).catch(() => null);
    if (!response?.ok && ownsRequest)
        fail('opencode.permission_unverified', 'OpenCode permission request could not be settled.', {
            phase: 'run',
            requestID: requestInfo.id,
            sessionID: owner,
            requestStatus: 'unverified'
        });
}

async function cancelForm(form, location) {
    let global = form.sessionID === 'global';
    if (global && location?.directory !== directory) return;
    if (!global && !ownedSessions.has(form.sessionID) && form.sessionID !== session) return;
    if (handledRequests.has(form.id)) return;
    handledRequests.add(form.id);
    let question = !global && form.metadata?.kind === 'question';
    let response = await request(
        `/api/session/${encodeURIComponent(form.sessionID)}/form/${encodeURIComponent(form.id)}` +
            (question
                ? '?message=' +
                  encodeURIComponent(
                      'This non-interactive run cannot ask the user questions. Continue without an answer.'
                  )
                : ''),
        'DELETE'
    ).catch(() => null);
    if ((global || !question || !response?.ok) && !terminalError) {
        fail(
            'opencode.form_unanswerable',
            'OpenCode requested interactive input that cannot be safely answered in a headless run.',
            {
                phase: 'run',
                requestID: form.id,
                sessionID: form.sessionID,
                requestStatus: response?.ok ? 'cancelled' : 'unverified'
            }
        );
    }
}

async function settlePendingRequests() {
    let [permissions, forms, globals] = await Promise.all([
        read(`${path}/permission`),
        read(`${path}/form`),
        read(`/api/form?${new URLSearchParams({ 'location[directory]': directory })}`)
    ]);
    for (let permission of permissions?.data ?? []) await permissionReply(permission);
    for (let form of forms?.data ?? []) await cancelForm(form);
    for (let form of globals?.data ?? []) await cancelForm(form, globals.location);
}

function ownsNotice(metadata) {
    if (!metadata) return false;
    if (typeof metadata.jobID === 'string' && jobs.has(metadata.jobID)) return true;
    if (typeof metadata.shellID === 'string' && jobs.has(metadata.shellID)) return true;
    return (
        typeof metadata.childID === 'string' &&
        [...jobs.values()].some(job => job.native.childSessionID === metadata.childID)
    );
}

async function handleEvent(event) {
    let data = event.data ?? {};
    if (event.type === 'permission.asked') {
        await permissionReply(data);
        return;
    }
    if (event.type === 'form.created') {
        await cancelForm(data.form, event.location);
        return;
    }
    if (event.type === 'experimental.job.updated') {
        updateJob(data.info);
        await reconcileJobs();
        return;
    }
    if (event.type === 'shell.exited' && jobs.has(data.id)) {
        let job = jobs.get(data.id);
        let status = {
            timeout: 'timeout',
            killed: job.cancelReason ?? 'cancelled',
            exited: data.exit === 0 ? 'completed' : 'error'
        }[data.status];
        if (status) reportJob(job, status, data.status === 'killed' ? 'confirmed' : undefined);
        return;
    }
    if (data.sessionID !== session) return;
    if (event.type === 'session.inbox.enqueued') {
        queuedInputs.set(data.inboxID, data.item);
        if (data.inboxID === promptID) admittedPrompt();
    }
    if (event.type === 'session.inbox.cancelled') {
        cancelledInputs.add(data.inboxID);
        queuedInputs.delete(data.inboxID);
    }
    if (event.type === 'session.execution.started') {
        executionActive = true;
        executionOwned = false;
    }
    if (event.type === 'session.inbox.delivered') {
        let item = queuedInputs.get(data.inboxID);
        queuedInputs.delete(data.inboxID);
        let own = ownedInputs.has(data.inboxID);
        let delivery = {
            id: data.inboxID,
            payload: item?.type === 'user' ? item.payload : undefined,
            created: event.created,
            eventID: event.id
        };
        let persisted = !item
            ? (await read(`${path}/message/${encodeURIComponent(data.inboxID)}`).catch(() => null))?.data
            : null;
        if (persisted?.type === 'user') delivery.payload = persisted;
        let automation = typeof delivery.payload?.metadata?.automation?.id === 'string';
        let synthetic = item?.type === 'synthetic' || persisted?.type === 'synthetic';
        let notice = synthetic && ownsNotice(item?.payload?.metadata ?? persisted?.metadata);
        if (own || notice) {
            if (own) deliveredInputs.add(data.inboxID);
            let resumed = !executionOwned;
            executionOwned = true;
            visible = true;
            outcome = undefined;
            if (data.inboxID !== promptID && resumed) context('delivered', event);
            if (data.inboxID === promptID) {
                admittedPrompt();
                promoted = true;
                promotedAt = event.created;
                shared = precedingInput;
                context('delivered', event);
                for (let delivery of precedingAutomation) await reportNativeInput(delivery);
                precedingAutomation = [];
                if (!stopping) for (let text of waiting.splice(0)) steer(text);
            }
        } else if (automation) {
            if (visible) {
                shared = true;
                await reportNativeInput(delivery);
            } else {
                precedingInput = true;
                precedingAutomation.push(delivery);
            }
        } else if (visible) {
            visible = false;
            shared = true;
            fail('opencode.foreign_input', 'An unrelated native input was delivered during this execution.', {
                phase: 'run'
            });
        } else {
            precedingInput = true;
        }
    }
    if (!promoted && event.type === 'session.step.ended' && data.finish === 'stop') {
        precedingAutomation = [];
        precedingInput = false;
    }
    if (event.type.startsWith('session.execution.') && event.type !== 'session.execution.started') {
        executionActive = false;
        if (executionOwned) {
            outcome = event.type.slice('session.execution.'.length);
            context('settled', event);
            visible = false;
            executionOwned = false;
            if (outcome !== 'succeeded' && !stopping) {
                terminalError = true;
                emit({
                    type: 'error',
                    sessionID: session,
                    nativeOutcome: outcome,
                    error: data.error ?? { type: 'aborted', message: `OpenCode execution ${outcome}.` }
                });
            }
        } else {
            precedingAutomation = [];
            precedingInput = false;
        }
    }
    if (visible && !recovering) renderNative(event);
}

async function watchRun() {
    let readiness = setTimeout(() => events.abort(), 5000);
    let lines;
    try {
        let response = await request('/api/event', 'GET', undefined, events.signal);
        if (!response.ok || !response.body) throw new Error('Could not subscribe to OpenCode events.');
        lines = createInterface({ input: Readable.fromWeb(response.body) })[Symbol.asyncIterator]();
        let connection;
        do {
            connection = await lines.next();
        } while (!connection.done && !connection.value.startsWith('data:'));
        if (connection.done || JSON.parse(connection.value.slice(5)).type !== 'server.connected')
            throw new Error('OpenCode event stream is not ready.');
    } finally {
        clearTimeout(readiness);
    }
    (async () => {
        for await (let line of lines) {
            if (!line.startsWith('data:')) continue;
            await handleEvent(JSON.parse(line.slice(5)));
            notify();
        }
    })()
        .catch(() => {})
        .finally(() => {
            streamLost = !events.signal.aborted;
            notify();
        });
}

async function submit(text, id, delivery, files) {
    ownedInputs.add(id);
    try {
        let response = await request(
            `${path}/prompt`,
            'POST',
            { id, text, delivery, files },
            AbortSignal.timeout(15000)
        );
        if (response.ok && (await response.json()).data?.id === id) {
            if (id === promptID) admittedPrompt();
            return;
        }
    } catch {
        // A request that lost its response may already have been accepted.
    }
    if (deliveredInputs.has(id) || queuedInputs.has(id) || (id === promptID && admitted)) return;
    let inbox = await read(`${path}/inbox`).catch(() => null);
    let delivered = (await read(`${path}/message/${encodeURIComponent(id)}`).catch(() => null))?.data;
    if (inbox?.data.some(item => item.id === id) || (delivered?.id === id && delivered.type === 'user')) {
        if (id === promptID) admittedPrompt();
        return;
    }
    if (!stopping)
        fail(
            delivery === 'queue' ? 'opencode.delivery_unverified' : 'opencode.steering_unverified',
            'OpenCode did not confirm the input; it was not replayed.',
            { phase: delivery === 'queue' ? 'reconcile' : 'steering', promptID: id }
        );
}

function steer(text) {
    submissions = submissions
        .then(async () => {
            if (stopping || terminalError) return;
            if (finished || outcome) {
                fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', {
                    phase: 'steering'
                });
                return;
            }
            await submit(text, `msg_${randomBytes(13).toString('hex')}`, 'steer');
        })
        .finally(notify);
}

function stop() {
    if (finished || stopTask) return stopTask;
    stopping = true;
    stopTask = (async () => {
        await submissions;
        if (!path || !submitting) return;
        for (let id of ownedInputs) {
            if (deliveredInputs.has(id)) continue;
            let response = await request(`${path}/inbox/${encodeURIComponent(id)}`, 'DELETE').catch(() => null);
            if (!response?.ok) {
                fail('opencode.cancel_unverified', 'OpenCode did not confirm cancellation of the pending input.', {
                    phase: 'run',
                    promptID: id
                });
                continue;
            }
            let message = (await read(`${path}/message/${encodeURIComponent(id)}`).catch(() => null))?.data;
            if (message?.id === id) deliveredInputs.add(id);
        }
        for (let job of jobs.values()) {
            if (job.status !== 'running' || shared) continue;
            job.cancelReason = 'cancelled';
            await request(`/api/experimental/job/${encodeURIComponent(job.native.id)}/cancel`, 'POST').catch(() => {});
        }
        if (promoted && executionOwned && executionActive && !shared) {
            await request(`${path}/interrupt`, 'POST').catch(() => {});
        }
        // An inbox cancellation does not interrupt the preceding execution.
        let active = await read('/api/session/active').catch(() => null);
        if (executionActive || active?.data?.[session] !== undefined) {
            if (!executionOwned || shared) emit({ type: 'native.stop_wait', sessionID: session });
            await request(
                `/api/experimental/session/${encodeURIComponent(session)}/wait`,
                'POST',
                undefined,
                AbortSignal.timeout(fallbackRuntime)
            ).catch(() => null);
        }
    })().finally(notify);
    notify();
    return stopTask;
}

async function history() {
    let messages = [];
    let query = 'order=desc';
    while (true) {
        let page = await read(`${path}/message?limit=200&${query}`);
        if (!page?.data.length) return null;
        for (let message of page.data) {
            if (message.id === promptID && message.type === 'user') return messages.reverse();
            messages.push(message);
        }
        if (!page.cursor?.next) return null;
        query = `cursor=${encodeURIComponent(page.cursor.next)}`;
    }
}

async function reconcile() {
    let records = await history().catch(() => null);
    if (!records) return false;
    admittedPrompt();
    promoted = true;
    deliveredInputs.add(promptID);
    let verified = false;
    let other = false;
    for (let message of records) {
        if (message.type === 'idle') {
            verified = message.outcome === 'succeeded';
            if (!verified && !terminalError && !stopping) {
                terminalError = true;
                emit({
                    type: 'error',
                    nativeOutcome: message.outcome,
                    error: message.error ?? { type: 'aborted', message: `OpenCode execution ${message.outcome}.` }
                });
            }
            if (!verified) break;
            continue;
        }
        if (message.type === 'user' || message.type === 'synthetic') {
            if (ownedInputs.has(message.id) || (message.type === 'synthetic' && ownsNotice(message.metadata))) {
                if (ownedInputs.has(message.id)) deliveredInputs.add(message.id);
                verified = false;
            } else if (message.type === 'user' && message.metadata?.automation?.id && !verified) {
                await reportNativeInput({ id: message.id, payload: message, created: message.time?.created });
            } else {
                if (!verified) other = true;
                break;
            }
            continue;
        }
        if (message.type === 'shell') {
            if (!verified) other = true;
            break;
        }
        if (message.type !== 'assistant') continue;
        if (verified) break;
        let timestamp = message.time.completed ?? message.time.created;
        step(message.id, message.time.created);
        let ordinals = { text: 0, reasoning: 0 };
        for (let part of message.content ?? []) {
            if (part.type === 'tool') renderTool(message.id, part, timestamp);
            else if (part.type === 'text' || part.type === 'reasoning') {
                let ordinal = ordinals[part.type]++;
                renderText(message.id, part.type, ordinal, part.text, timestamp, true);
            }
        }
        if (message.finish && message.time.completed !== undefined) finishStep(message.id, message, timestamp);
        if (message.error && !terminalError && !stopping && message.time.completed !== undefined) {
            terminalError = true;
            emit({ type: 'error', error: message.error });
        }
    }
    return verified && !other && [...ownedInputs].every(id => deliveredInputs.has(id));
}

process.once('SIGINT', () => void stop());
process.once('SIGTERM', () => void stop());

try {
    let initial = await messages.next();
    if (initial.done) throw new Error('No initial prompt.');
    let followups = (async () => {
        for await (let line of messages) {
            let message = JSON.parse(line);
            if (message.stop) {
                await stop();
                continue;
            }
            if (!message.text || stopping) continue;
            if (promoted) steer(message.text);
            else waiting.push(message.text);
        }
        await stop();
    })();
    void followups.catch(() => stop());
    if (!binary.includes('/'))
        binary = execFileSync('/bin/sh', ['-c', 'command -v "$1"', 'sh', binary], { encoding: 'utf8' }).trim();
    binary = resolve(binary);
    let profile = execFileSync(binary, ['debug', 'paths', 'data'], {
        env: environment,
        encoding: 'utf8',
        timeout: 5000
    }).trim();
    if (!isAbsolute(profile)) throw new Error('Invalid OpenCode data directory.');
    await mkdir(profile, { recursive: true, mode: 0o700 });
    profileDataDirectory = await realpath(profile);
    profileLock = join(profile, '.aihelper-server.lock');
    await writeFile(profileLock, '', { flag: 'a', mode: 0o600 });
    clientDirectory = await mkdtemp(join(tmpdir(), 'aihelper-opencode-'));
    environment.XDG_STATE_HOME = join(clientDirectory, 'state');
    let registry = join(environment.XDG_STATE_HOME, 'opencode');
    await mkdir(registry, { recursive: true, mode: 0o700 });
    let registration = join(registry, 'service.json');
    let command = [process.execPath, process.argv[1], '--aihelper-client', binary, registration]
        .map(value => `'${value.replaceAll("'", "'\\''")}'`)
        .join(' ');
    await writeFile(join(clientDirectory, 'opencode'), `#!/bin/sh\nexec ${command} "$@"\n`, { mode: 0o700 });
    await symlink('opencode', join(clientDirectory, 'opencode2'));
    environment.PATH = [clientDirectory, environment.PATH].filter(Boolean).join(delimiter);
    if (stopping) throw new Error();
    await startServer();
    await prepareWebSearch();
    if (stopping) throw new Error();
    let info = await read('/api/info');
    if (!Number.isInteger(info?.pid) || info.pid <= 0 || typeof info.version !== 'string') throw new Error();
    await writeFile(
        registration,
        JSON.stringify({ url: endpoint.href, pid: info.pid, version: info.version, password }),
        { mode: 0o600 }
    );
    let location = await read('/api/location');
    if (typeof location?.directory !== 'string' || !location.directory) throw new Error();
    directory = location.directory;
    session = options.sessionID;
    if (!session && options.resume) {
        let query = new URLSearchParams({
            directory: location.directory,
            parentID: 'null',
            archived: 'false',
            order: 'desc',
            limit: '1'
        });
        session = (await read(`/api/session?${query}`))?.data[0]?.id;
    }
    session ??= `ses_${randomBytes(13).toString('hex')}`;
    path = `/api/session/${encodeURIComponent(session)}`;
    let target = (await read(path))?.data;
    if (!target) {
        let created = await request('/api/session', 'POST', {
            id: session,
            location: { directory: location.directory },
            model: options.model,
            agent: options.agent
        });
        if (!created.ok) throw new Error();
        target = (await created.json()).data;
    }
    if (target?.id !== session || target.location?.directory !== location.directory)
        throw new Error('OpenCode session location mismatch.');
    ownedSessions.add(session);
    let modelChanged =
        options.model &&
        (target.model?.providerID !== options.model.providerID ||
            target.model?.id !== options.model.id ||
            (target.model?.variant ?? 'default') !== (options.model.variant ?? 'default'));
    let agentChanged = options.agent && target.agent !== options.agent;
    if (modelChanged || agentChanged) {
        let nativeActive = await read('/api/session/active');
        if (nativeActive?.data?.[session] !== undefined) {
            fail('opencode.target_busy', 'OpenCode cannot change the model or agent of an active native session.', {
                phase: 'startup'
            });
            await request(
                `/api/experimental/session/${encodeURIComponent(session)}/wait`,
                'POST',
                undefined,
                AbortSignal.timeout(fallbackRuntime)
            ).catch(() => null);
            throw new Error();
        }
    }
    if (modelChanged) {
        let selected = await request(`${path}/model`, 'POST', { model: options.model });
        if (!selected.ok) throw new Error();
    }
    if (agentChanged) {
        let selected = await request(`${path}/agent`, 'POST', { agent: options.agent });
        if (!selected.ok) throw new Error();
    }
    let files = [];
    for (let file of options.files ?? []) {
        let target = resolve(file);
        let metadata = await stat(target);
        if (!metadata.isFile() || metadata.size > 10 * 1024 * 1024) throw new Error('Invalid OpenCode attachment.');
        files.push({ uri: pathToFileURL(target).href, name: basename(target) });
    }
    await watchRun();
    let active = await read('/api/session/active');
    if (active?.data?.[session] !== undefined) {
        executionActive = true;
        precedingInput = true;
    }
    await settlePendingRequests();
    if (stopping || terminalError || streamLost) throw new Error();
    context('prepared');
    submitting = true;
    submissions = submit(JSON.parse(initial.value).text, promptID, 'queue', files);
    await submissions;
    while (!stopping && !terminalError && !streamLost) {
        let eventSignal = changed;
        if (outcome) {
            await submissions;
            await reconcileJobs();
            if (waiting.length) {
                fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', {
                    phase: 'steering'
                });
                break;
            }
            let pendingSteers = [...ownedInputs].some(id => !deliveredInputs.has(id) && !cancelledInputs.has(id));
            let pendingJobs = [...jobs.values()].some(job => !job.status || job.status === 'running');
            if (!pendingSteers && !pendingJobs && background) {
                let nativeJobs = await read(
                    `/api/experimental/job?sessionID=${encodeURIComponent(session)}&descendants=true`
                );
                let inbox = await read(`${path}/inbox`);
                let active = await read('/api/session/active');
                pendingJobs =
                    nativeJobs?.data.some(job => jobs.has(job.id)) ||
                    inbox?.data.some(item => item.type === 'synthetic' && ownsNotice(item.payload?.metadata)) ||
                    (active?.data?.[session] !== undefined && executionOwned);
            }
            if (!pendingSteers && !pendingJobs && outcome) break;
        }
        await eventSignal;
    }
    if (streamLost && !stopping && !terminalError && submitting) {
        // A local server does not retain the live event log. Reattach once and use only persisted output.
        recovering = true;
        context('detached');
        events.abort();
        events = new AbortController();
        streamLost = false;
        try {
            await watchRun();
            await settlePendingRequests();
            if (!terminalError && !stopping) {
                await request(
                    `/api/experimental/session/${encodeURIComponent(session)}/wait`,
                    'POST',
                    undefined,
                    AbortSignal.timeout(fallbackRuntime)
                ).catch(() => null);
            }
        } catch {
            // The message projection is still authoritative if the event stream cannot be restored.
        }
    }
    if (stopping) await stopTask;
    finished = true;
    await submissions;
    await reconcileJobs();
    let verified = submitting && (await reconcile());
    if (submitting && (expectedJobs.size || expectedChildren.size)) {
        let registered =
            (
                await read(`/api/experimental/job?sessionID=${encodeURIComponent(session)}&descendants=true`).catch(
                    () => null
                )
            )?.data ?? [];
        for (let job of registered) {
            if (expectedJobs.has(job.id) || expectedChildren.has(job.childSessionID)) updateJob(job, true);
        }
        await reconcileJobs();
        if (
            [...expectedJobs].some(id => !jobs.has(id)) ||
            [...expectedChildren].some(id => ![...jobs.values()].some(job => job.native.childSessionID === id))
        ) {
            if (!terminalError && !stopping)
                fail('opencode.background.lost', 'OpenCode did not confirm an identified native background job.', {
                    phase: 'background'
                });
        }
    }
    let failure = [...jobs.values()].find(job => job.status !== 'completed');
    if (failure && !terminalError && !stopping)
        fail(
            `opencode.background.${failure.status ?? 'lost'}`,
            'OpenCode background work did not complete successfully.',
            { phase: 'background' }
        );
    if (!terminalError && !stopping && !verified)
        fail(
            'opencode.unverified_turn',
            'OpenCode exited without a verified successful turn; the prompt was not replayed.',
            { phase: 'reconcile' }
        );
    successful = !terminalError && !stopping && verified;
    process.exitCode = terminalError || stopping ? 1 : 0;
} catch {
    if (!terminalError && (!stopping || !submitting))
        fail(
            submitting
                ? 'opencode.delivery_unverified'
                : stopping
                  ? 'opencode.startup_interrupted'
                  : 'opencode.startup',
            submitting
                ? 'OpenCode lost its native client connection; the prompt was not replayed.'
                : 'OpenCode could not prepare its private headless server; no prompt was submitted.',
            { phase: submitting ? 'reconcile' : 'startup' }
        );
    process.exitCode = 1;
} finally {
    if (submitting) context('detached');
    events.abort();
    for (let job of jobs.values()) {
        clearTimeout(job.timer);
        clearTimeout(job.confirmationTimer);
    }
    input.close();
    process.stdin.destroy();
    await shutdownServer().finally(async () => {
        if (clientDirectory) await rm(clientDirectory, { recursive: true, force: true });
    });
    if (successful) emit({ type: 'run_complete' });
}
