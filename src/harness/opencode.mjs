import { execFileSync, spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { readFileSync } from 'node:fs';
import { mkdir, mkdtemp, rm, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { delimiter, isAbsolute, join, resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { Readable } from 'node:stream';
import { setTimeout as sleep } from 'node:timers/promises';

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

let [binary, timeoutSeconds, ...args] = process.argv.slice(2);
let requestedSession = args.includes('--session') ? args[args.indexOf('--session') + 1] : undefined;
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
let runner;
let session;
let prompt;
let stopping = false;
let finished = false;
let terminalError = false;
let submissions = Promise.resolve();
let steeringInputs = new Set();
let renderedReplies = new Set();
let waiting = [];
let jobs = new Map();
let reasoningParts = new Map();
let queuedInputs = new Map();
let admissions = new Map();
let pendingDeliveries = new Map();
let nativeInputReports = Promise.resolve();
let acceptingNativeInputs = true;
let markExecutionEnded;
let executionEnded = new Promise(resolve => {
    markExecutionEnded = resolve;
});
let jobCheck;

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

function reportJob(job, status, cancellation) {
    if (job.status === status && job.cancellation === cancellation && job.reportedDeadline === job.deadline) return;
    job.status = status;
    job.cancellation = cancellation;
    job.reportedDeadline = job.deadline;
    emit({
        type: 'background_job',
        job: {
            id: job.id,
            kind: job.kind ?? 'unknown',
            session_id: job.owner?.sessionID,
            child_session_id: job.owner?.childSessionID,
            shell_id: job.owner?.shellID,
            started_at: job.owner?.time.started,
            status,
            deadline: job.deadline,
            remaining_ms: status === 'running' ? Math.max(0, job.deadline - Date.now()) : undefined,
            cancellation
        }
    });
    if ((status === 'lost' || cancellation === 'unconfirmed') && !stopping && !finished && !terminalError) {
        fail(`opencode.background.${status}`, `OpenCode background work could not be verified (${status}).`, {
            phase: 'background'
        });
        runner.kill('SIGINT');
        setTimeout(() => {
            if (runner.exitCode === null && runner.signalCode === null) runner.kill('SIGKILL');
        }, 4000).unref();
    }
}

function trackJob(id) {
    if (!jobs.has(id)) jobs.set(id, { id });
    return jobs.get(id);
}

async function checkJobs() {
    let candidates = [...jobs.values()].filter(job => !job.status || job.status === 'running');
    if (
        !session ||
        prompt?.active === null ||
        !candidates.some(
            job =>
                job.attached ||
                (prompt && job.native?.status === 'running' && job.native.time.started >= prompt.created)
        )
    )
        return;
    let active = await read(`/api/experimental/job?sessionID=${encodeURIComponent(session)}&descendants=true`)
        .then(result => result?.data)
        .catch(() => undefined);
    await Promise.all(
        candidates.map(async job => {
            let current = active?.find(info => info.id === job.id);
            let info = job.native?.status === 'running' ? (current ?? job.native) : (job.native ?? current);
            // An attached ID is ours only when observed on the private server or named by our shell call.
            if (prompt && info && info.time.started < (prompt.deliveredAt ?? prompt.created)) {
                delete job.attached;
                return;
            }
            if (prompt?.active && current && job.native) job.attached ??= Date.now();
            if (!job.attached) return;
            if (!info || !(job.native || (job.runtime !== undefined && info.sessionID === session))) {
                if (finished || Date.now() - job.attached >= 4000) reportJob(job, 'lost', 'unconfirmed');
                return;
            }
            job.kind = info.kind;
            job.owner = info;
            job.deadline = info.time.started + (job.runtime || fallbackRuntime);
            let shell = info.shellID
                ? (job.shellExit ??
                  (await read(`/api/shell/${encodeURIComponent(info.shellID)}`)
                      .then(result => (result === null ? null : result.data))
                      .catch(() => undefined)))
                : undefined;
            // A shell's job can be recorded as completed even if the command exited nonzero.
            let status = info.shellID
                ? ({
                      running: 'running',
                      timeout: 'timeout',
                      killed: 'cancelled',
                      exited: shell?.exit === 0 ? 'completed' : 'error'
                  }[shell?.status] ?? (info.status === 'completed' ? undefined : info.status))
                : info.status;
            if (status === undefined) {
                if (finished || Date.now() - (job.unverifiedSince ??= Date.now()) >= 4000) {
                    reportJob(job, 'lost', 'unconfirmed');
                }
                return;
            }
            delete job.unverifiedSince;
            if (status !== 'running') {
                reportJob(
                    job,
                    status === 'cancelled' ? (job.cancelReason ?? status) : status,
                    status === 'cancelled' ? 'confirmed' : undefined
                );
                return;
            }

            job.misses = shell === null || (!info.shellID && active && !current) ? (job.misses ?? 0) + 1 : 0;
            if (!job.cancelReason && (stopping || finished || Date.now() >= job.deadline || job.misses >= 2)) {
                job.cancelReason = stopping ? 'cancelled' : Date.now() >= job.deadline ? 'timeout' : 'lost';
                job.cancelAt = Date.now();
                await request(`/api/experimental/job/${encodeURIComponent(job.id)}/cancel`, 'POST').catch(() => {});
            }
            if (job.cancelReason && Date.now() - job.cancelAt >= 4000) {
                reportJob(job, job.cancelReason, 'unconfirmed');
                return;
            }
            if (!info.shellID || shell?.status === 'running') reportJob(job, 'running');
        })
    );
}

function pollJobs() {
    jobCheck ??= checkJobs()
        .catch(() => {})
        .finally(() => {
            jobCheck = undefined;
        });
    return jobCheck;
}

async function cancelGlobalForm(form) {
    if (form.sessionID !== 'global' || stopping || finished) return;
    if (!terminalError) {
        fail('opencode.form_unanswerable', 'OpenCode requested interactive MCP input in a headless run.', {
            phase: 'run'
        });
    }
    await request(`/api/session/global/form/${encodeURIComponent(form.id)}`, 'DELETE').catch(() => {});
}

function reportNativeInput(delivery) {
    if (!acceptingNativeInputs) return;
    let { sessionID, inboxID, payload } = delivery;
    nativeInputReports = nativeInputReports.then(async () => {
        if (payload === undefined) {
            // The delivery may be observed even when admission preceded this subscription.
            let path = `/api/session/${encodeURIComponent(sessionID)}/message/${encodeURIComponent(inboxID)}`;
            let message = (await read(path).catch(() => null))?.data;
            if (message?.id !== inboxID || message.type !== 'user') return;
            payload = message;
        }
        let automation = payload.metadata?.automation;
        if (typeof automation?.id !== 'string') return;
        emit({
            type: 'native.input',
            id: inboxID,
            harness: 'opencode',
            source: 'automation',
            session_id: sessionID,
            automation_id: automation.id,
            automation_name: typeof automation.name === 'string' ? automation.name : undefined,
            automation_run: typeof automation.run === 'number' ? automation.run : undefined,
            text: payload.text,
            scope: 'shared_turn',
            delivered_at: delivery.created,
            native_event_id: delivery.id
        });
    });
}

async function watchRun() {
    let readiness = setTimeout(() => events.abort(), 5000);
    let lines;
    try {
        let response = await request(
            '/api/event?types=experimental.job.updated&types=shell.exited&types=form.created' +
                '&types=session.inbox.enqueued&types=session.inbox.delivered&types=session.inbox.cancelled' +
                '&types=session.execution.succeeded&types=session.execution.failed&types=session.execution.interrupted' +
                '&types=session.reasoning.started&types=session.reasoning.ended&types=session.step.ended',
            'GET',
            undefined,
            events.signal
        );
        if (!response.ok || !response.body) throw new Error('Could not subscribe to OpenCode job status.');
        lines = createInterface({ input: Readable.fromWeb(response.body) })[Symbol.asyncIterator]();
        let connection;
        do {
            connection = await lines.next();
        } while (!connection.done && !connection.value.startsWith('data:'));
        if (connection.done || JSON.parse(connection.value.slice(5)).type !== 'server.connected') {
            throw new Error('OpenCode event subscription is not ready.');
        }
    } finally {
        clearTimeout(readiness);
    }
    (async () => {
        for await (let line of lines) {
            if (!line.startsWith('data:')) continue;
            let event = JSON.parse(line.slice(5));
            let targetSession = session ?? requestedSession;
            if (event.type === 'session.inbox.enqueued') {
                let { item, inboxID, sessionID } = event.data;
                if (targetSession && sessionID !== targetSession) continue;
                let automation = item.type === 'user' ? item.payload.metadata?.automation : undefined;
                if (typeof automation?.id === 'string') {
                    queuedInputs.set(inboxID, {
                        sessionID,
                        payload: { text: item.payload.text, metadata: { automation } }
                    });
                    continue;
                }
                queuedInputs.set(inboxID, null);
                if (item.type !== 'user' || admissions.has(sessionID) || !runner) continue;
                admissions.set(sessionID, { id: inboxID, created: event.created, active: null });
                if (sessionID === targetSession) bindSession(sessionID);
            }
            if (event.type === 'session.inbox.cancelled' || event.type === 'session.inbox.delivered') {
                let { inboxID, sessionID } = event.data;
                let admission = admissions.get(sessionID);
                let queued = queuedInputs.get(inboxID);
                if (queued === undefined || queued?.sessionID === sessionID) {
                    queuedInputs.set(inboxID, null);
                    if (
                        event.type === 'session.inbox.delivered' &&
                        (!targetSession || sessionID === targetSession) &&
                        admission?.active !== false
                    ) {
                        let delivered = {
                            sessionID,
                            inboxID,
                            payload: queued?.payload,
                            created: event.created,
                            id: event.id
                        };
                        if (admission?.active && sessionID === session) {
                            reportNativeInput(delivered);
                        } else {
                            let pending = pendingDeliveries.get(sessionID) ?? [];
                            pending.push(delivered);
                            pendingDeliveries.set(sessionID, pending);
                        }
                    }
                }
                if (
                    event.type === 'session.inbox.delivered' &&
                    admission?.active === null &&
                    inboxID === admission.id
                ) {
                    admission.active = true;
                    admission.deliveredAt = event.created;
                    // Inputs delivered before our prompt can still belong to this execution.
                    if (sessionID === session) {
                        for (let delivered of pendingDeliveries.get(session) ?? []) reportNativeInput(delivered);
                        pendingDeliveries.delete(session);
                    }
                }
            }
            let admission = admissions.get(event.data.sessionID);
            if (event.type === 'session.step.ended' && event.data.finish === 'stop' && !admission?.deliveredAt) {
                // An earlier automatic reply ended before the caller's prompt was delivered.
                pendingDeliveries.delete(event.data.sessionID);
            }
            if (event.type.startsWith('session.execution.')) {
                if (admission?.active) {
                    admission.active = false;
                    if (event.data.sessionID === session) markExecutionEnded();
                } else if (!admission?.deliveredAt) {
                    pendingDeliveries.delete(event.data.sessionID);
                }
            }
            if (runner && event.type === 'form.created' && event.location?.directory === process.cwd()) {
                void cancelGlobalForm(event.data.form);
            }
            if (event.type === 'experimental.job.updated') {
                trackJob(event.data.info.id).native = event.data.info;
            }
            if (event.type === 'shell.exited') {
                trackJob(event.data.id).shellExit = event.data;
            }
            if (
                session === event.data.sessionID &&
                (event.type === 'session.reasoning.started' || event.type === 'session.reasoning.ended')
            ) {
                let { assistantMessageID, ordinal } = event.data;
                let projected = `prt_${assistantMessageID.replace(/^msg_/, '')}_reasoning-${ordinal}`;
                // OpenCode's CLI changes the ID when it projects a part from the message store.
                if (!reasoningParts.has(projected))
                    reasoningParts.set(projected, `prt_${event.id.replace(/^evt_/, '')}`);
            }
        }
    })()
        .catch(() => {})
        .finally(markExecutionEnded);
}

function bindSession(id) {
    if ((session ?? requestedSession) && id !== (session ?? requestedSession)) return;
    session ??= id;
    if (!prompt && admissions.has(session)) {
        prompt = admissions.get(session);
        emit({ type: 'prompt_admitted', sessionID: session, promptID: prompt.id });
        if (prompt.deliveredAt !== undefined) {
            for (let delivered of pendingDeliveries.get(session) ?? []) reportNativeInput(delivered);
            pendingDeliveries.delete(session);
        }
        if (prompt.active === false) markExecutionEnded();
    }
    if (session && !stopping && !terminalError) {
        for (let text of waiting.splice(0)) submit(text);
    }
}

function submit(text) {
    let id = 'msg_' + randomBytes(13).toString('hex');
    let path = `/api/session/${encodeURIComponent(session)}`;
    submissions = submissions.then(async () => {
        if (stopping || terminalError) return;
        if (finished) {
            if (!terminalError)
                fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', {
                    phase: 'steering',
                    promptID: id
                });
            return;
        }
        steeringInputs.add(id);
        try {
            let response = await request(`${path}/prompt`, 'POST', { id, text, delivery: 'steer' });
            if (response.ok) {
                await response.arrayBuffer();
                return;
            }
        } catch {
            // The admission response can be lost even after the inbox accepted it.
        }
        if (stopping) return;
        let inbox = await read(`${path}/inbox`).catch(() => null);
        if (inbox?.data.some(item => item.id === id)) return;
        let delivered = await read(`${path}/message/${id}`).catch(() => null);
        if (delivered?.data?.id === id && delivered.data.type === 'user') return;
        if (stopping) return;
        fail('opencode.steering_unverified', 'OpenCode did not confirm the follow-up; it was not replayed.', {
            phase: 'steering',
            promptID: id
        });
    });
}

async function stop() {
    if (stopping || finished) return;
    stopping = true;
    if (runner) {
        await submissions;
        await jobCheck;
        await pollJobs();
        runner.kill('SIGINT');
    } else {
        server?.kill();
    }
}

process.once('SIGINT', () => void stop());
process.once('SIGTERM', () => void stop());

try {
    let initial = await messages.next();
    if (initial.done) throw new Error('No initial prompt.');
    let followups = (async () => {
        for await (let line of messages) {
            let message = JSON.parse(line);
            if (message.stop) await stop();
            if (!message.text || stopping) continue;
            if (finished) {
                if (!terminalError && acceptingNativeInputs)
                    fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', {
                        phase: 'steering'
                    });
                continue;
            }
            if (session) submit(message.text);
            else waiting.push(message.text);
        }
        await stop();
    })();
    // A client may stop while the private server is still starting.
    void followups.catch(() => stop());
    if (!binary.includes('/')) {
        binary = execFileSync('/bin/sh', ['-c', 'command -v "$1"', 'sh', binary], { encoding: 'utf8' }).trim();
    }
    binary = resolve(binary);
    let profile = execFileSync(binary, ['debug', 'paths', 'data'], {
        env: environment,
        encoding: 'utf8',
        timeout: 5000
    }).trim();
    if (!isAbsolute(profile)) throw new Error('Invalid OpenCode data directory.');
    await mkdir(profile, { recursive: true, mode: 0o700 });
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
    if (stopping) throw new Error('OpenCode stopped before submission.');
    await startServer();
    await prepareWebSearch();
    if (stopping) throw new Error('OpenCode stopped before submission.');
    // Native service discovery also covers clients that invoke the executable directly.
    let info = await read('/api/info');
    if (!Number.isInteger(info?.pid) || info.pid <= 0 || typeof info.version !== 'string') throw new Error();
    await writeFile(
        registration,
        JSON.stringify({ url: endpoint.href, pid: info.pid, version: info.version, password }),
        {
            mode: 0o600
        }
    );
    if (!requestedSession) {
        let continuing = args.indexOf('--continue');
        if (continuing !== -1) {
            try {
                let location = await read('/api/location');
                if (typeof location?.directory !== 'string' || location.directory === '') throw new Error();
                let query = new URLSearchParams({
                    directory: location.directory,
                    parentID: 'null',
                    archived: 'false',
                    order: 'desc',
                    limit: '1'
                });
                let page = await read(`/api/session?${query}`);
                let latest = page.data[0];
                if (latest && (latest.location.directory !== location.directory || typeof latest.id !== 'string'))
                    throw new Error();
                requestedSession = latest?.id;
                args.splice(continuing, 1);
            } catch {
                // Let the native runner resolve the session if its selection API is unavailable.
            }
        }
        if (!args.includes('--continue')) {
            // The native CLI creates a missing explicitly named session with this ID.
            requestedSession ??= `ses_${randomBytes(13).toString('hex')}`;
            args.push('--session', requestedSession);
        }
    }
    await watchRun();
    if (stopping) throw new Error('OpenCode stopped before submission.');
    runner = spawn(binary, [...args, '--server', endpoint.href], { env: environment });
    let directory = new URLSearchParams({ 'location[directory]': process.cwd() });
    void read(`/api/form?${directory}`)
        .then(result => Promise.all((result?.data ?? []).map(cancelGlobalForm)))
        .catch(() => {});
    runner.stderr.pipe(process.stderr);
    createInterface({ input: runner.stdout }).on('line', line => {
        let event;
        try {
            event = JSON.parse(line);
        } catch {
            return;
        }
        if (event.sessionID && (session ?? requestedSession) && event.sessionID !== (session ?? requestedSession)) {
            if (!terminalError)
                fail('opencode.session_mismatch', 'OpenCode reported a different session.', { phase: 'run' });
            runner.kill('SIGINT');
            return;
        }
        if (event.type === 'error') terminalError = true;
        if (event.sessionID) bindSession(event.sessionID);
        if (event.type === 'step_finish' && typeof event.part?.messageID === 'string') {
            renderedReplies.add(event.part.messageID);
        }
        if (event.type === 'background_wait') {
            for (let job of event.jobs) trackJob(job.id).attached ??= Date.now();
            void pollJobs();
        }
        if (event.type === 'tool_use' && ['bash', 'shell'].includes(event.part?.tool)) {
            let state = event.part.state;
            let metadata = state.metadata?.metadata ?? state.metadata;
            if (metadata?.shellID && (metadata.status === 'running' || state.input?.background === true)) {
                // OpenCode uses the same ID for the shell and its background job.
                let job = trackJob(metadata.shellID);
                job.attached ??= Date.now();
                job.runtime = state.input?.background === true ? Number(state.input.timeout) : 0;
                void pollJobs();
            }
        }
        if (event.type === 'reasoning' && reasoningParts.has(event.part.id)) {
            event.part.id = reasoningParts.get(event.part.id);
        }
        emit(event);
    });
    let closed = once(runner, 'close');
    runner.stdin.on('error', () => {});
    runner.stdin.end(JSON.parse(initial.value).text);
    let timer = setInterval(() => {
        if (!stopping) void pollJobs();
    }, 750);
    let [code] = await Promise.race([closed, followups.then(() => closed)]).finally(() => clearInterval(timer));
    finished = true;
    await submissions;
    await jobCheck;
    await pollJobs();
    for (
        let settleBy = Date.now() + 4000;
        [...jobs.values()].some(job => job.attached && job.kind && (!job.status || job.status === 'running')) &&
        Date.now() < settleBy;
    ) {
        await sleep(200);
        await pollJobs();
    }
    let owned = [...jobs.values()].filter(job => job.attached);
    for (let job of owned) {
        if (!job.status || job.status === 'running') reportJob(job, job.cancelReason ?? 'lost', 'unconfirmed');
    }
    let failure = owned.find(job => job.status !== 'completed');
    if (failure && !terminalError && !stopping) {
        fail(
            `opencode.background.${failure.status}`,
            `OpenCode background work did not complete successfully (${failure.status}).`,
            {
                phase: 'background'
            }
        );
    }
    if (waiting.length && !stopping && !terminalError) {
        fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', { phase: 'steering' });
    }
    if (prompt?.active && !stopping) {
        await Promise.race([executionEnded, sleep(2500, undefined, { ref: false })]);
    }
    if (code === 0 && !terminalError && !stopping && steeringInputs.size) {
        // Admission is not completion: a late steer can wake a successor after the CLI settles.
        let query = 'order=desc';
        let outcome;
        let pending = new Set(steeringInputs);
        try {
            while (pending.size) {
                let page = await read(`/api/session/${encodeURIComponent(session)}/message?limit=200&${query}`);
                if (!page?.data.length) break;
                for (let message of page.data) {
                    if (message.type === 'idle') outcome = { message, rendered: true };
                    if (
                        message.type === 'assistant' &&
                        message.finish &&
                        message.time?.completed !== undefined &&
                        outcome &&
                        !renderedReplies.has(message.id)
                    ) {
                        outcome.rendered = false;
                    }
                    if (message.type !== 'user' || !pending.has(message.id) || !outcome) continue;
                    if (outcome.message.outcome !== 'succeeded') {
                        terminalError = true;
                        emit({
                            type: 'error',
                            phase: 'steering',
                            promptID: message.id,
                            error: outcome.message.error ?? {
                                type: 'opencode.steering_interrupted',
                                message: 'OpenCode did not complete the follow-up.'
                            }
                        });
                        break;
                    }
                    if (outcome.rendered) pending.delete(message.id);
                }
                if (terminalError || !page.cursor?.next || page.data.some(message => message.id === prompt?.id)) break;
                query = `cursor=${encodeURIComponent(page.cursor.next)}`;
            }
        } catch {
            // A lost history response cannot confirm a distinct native execution.
        }
        if (pending.size && !terminalError) {
            fail(
                'opencode.steering_unverified',
                'OpenCode did not confirm completion of the follow-up; it was not replayed.',
                {
                    phase: 'steering',
                    promptID: pending.values().next().value
                }
            );
        }
    }
    acceptingNativeInputs = false;
    await nativeInputReports;
    if (code === 0 && !terminalError && !stopping) {
        emit({ type: 'run_complete' });
    }
    process.exitCode = terminalError || stopping ? 1 : (code ?? 1);
} catch {
    if (!terminalError && (!stopping || !runner)) {
        fail(
            runner ? 'opencode.delivery_unverified' : stopping ? 'opencode.startup_interrupted' : 'opencode.startup',
            runner
                ? 'OpenCode lost its runner connection; the prompt was not replayed.'
                : stopping
                  ? 'OpenCode was interrupted before the prompt was submitted.'
                  : 'OpenCode could not prepare its private headless server; no prompt was submitted.',
            { phase: runner ? 'reconcile' : 'startup' }
        );
    }
    process.exitCode = 1;
    runner?.kill('SIGINT');
} finally {
    events.abort();
    input.close();
    process.stdin.destroy();
    await shutdownServer().finally(async () => {
        if (clientDirectory) await rm(clientDirectory, { recursive: true, force: true });
    });
}
