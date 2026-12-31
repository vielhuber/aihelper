import { execFileSync, spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { readFileSync } from 'node:fs';
import { lstat, mkdir, mkdtemp, realpath, rm, stat, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { basename, delimiter, dirname, isAbsolute, join, resolve } from 'node:path';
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

let promptRuntime = process.argv[2] === '--aihelper-prompt-runtime';
let profileInspection = process.argv[2] === '--aihelper-profile';
let [binary, timeoutSeconds, rawOptions] = process.argv.slice(promptRuntime || profileInspection ? 3 : 2);
let options = promptRuntime ? {} : JSON.parse(rawOptions);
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
let projectID;
let automationHistoryReady = false;
let automationHistoryWork = Promise.resolve();
let automationHistoryState;
let lastAutomationSnapshot;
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
let acceptsSteering = false;
let outcome;
let streamLost = false;
let recovering = false;
let submissions = Promise.resolve();
let waiting = [];
let steeringInputs = new Map();
let unverifiedSteers = new Set();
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

function confirmSteering(nativeId) {
    let id = steeringInputs.get(nativeId);
    if (!id) return;
    steeringInputs.delete(nativeId);
    unverifiedSteers.delete(nativeId);
    emit({ type: 'steering_receipt', id, status: 'accepted' });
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

async function read(path, signal) {
    let response = await request(path, 'GET', undefined, signal);
    if (response.status === 404) return null;
    if (!response.ok) throw new Error('OpenCode status is unavailable.');
    return await response.json();
}

async function startServer() {
    // Keep the lease in the native server process, even if its bridge exits unexpectedly.
    let command = [binary, 'serve', '--stdio', '--hostname', '127.0.0.1', '--port', '0'];
    if (promptRuntime) {
        // Check freshness after acquiring the same lease used by ordinary turns.
        command = [
            '/bin/sh',
            '-c',
            'for entry in "$1"/* "$1"/.[!.]* "$1"/..?*; do ' +
                '[ -e "$entry" ] || [ -L "$entry" ] || continue; ' +
                'case "$entry" in "$1/.aihelper-server.lock"|"$1/.aihelper-prompt-runtime") ;; *) exit 1;; esac; ' +
                'done; shift; exec "$@"',
            'prompt-runtime',
            dirname(profileLock),
            ...command
        ];
    }
    let lease = profileInspection ? ['--wait', '5'] : ['--nonblock'];
    server = spawn('flock', [...lease, '--no-fork', '--conflict-exit-code', '75', profileLock, ...command], {
        env: environment
    });
    if (promptRuntime || profileInspection) server.stderr.resume();
    else server.stderr.pipe(process.stderr);
    let output = createInterface({ input: server.stdout });
    let ready = false;
    let [line] = await Promise.race([
        once(output, 'line', { signal: AbortSignal.timeout(profileInspection ? 10000 : 5000) }),
        once(server, 'close').then(([code]) => {
            if (!promptRuntime && !profileInspection && !ready && code === 75) {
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

function nativeStoragePath(name) {
    let path = execFileSync(binary, ['debug', 'paths', name], {
        env: environment,
        encoding: 'utf8',
        timeout: 5000
    }).trim();
    if (!isAbsolute(path)) throw new Error('Invalid OpenCode storage path.');
    return path;
}

async function nativeProfile(profile = nativeStoragePath('data')) {
    await mkdir(profile, { recursive: true, mode: 0o700 });
    profileDataDirectory = await realpath(profile);
    let dedicated = await lstat(join(profileDataDirectory, '.aihelper-prompt-runtime')).catch(error => {
        if (error.code !== 'ENOENT') throw error;
        return null;
    });
    if (dedicated) {
        if (!profileInspection)
            fail('opencode.prompt_runtime_profile', 'A dedicated prompt-only profile cannot run an ordinary turn.', {
                phase: 'startup'
            });
        throw new Error('Cannot reuse a dedicated prompt-only profile.');
    }
    profileLock = join(profileDataDirectory, '.aihelper-server.lock');
    await writeFile(profileLock, '', { flag: 'a', mode: 0o600 });
}

function hasNativeCatalogMetadata(model) {
    // A config-only model can synthesize a placeholder with default capabilities and limits.
    return model.time?.released > 0 || model.cost?.length > 0;
}

async function inspectProfile() {
    let providers = options.providers;
    if (!options.allowEnvironment) for (let variable of Object.values(providers)) delete environment[variable];
    if (options.explicitProfile) {
        delete environment.OPENCODE_DB;
        delete environment.OPENCODE_CONFIG;
        delete environment.OPENCODE_CONFIG_CONTENT;
    }
    environment.OPENCODE_DISABLE_AUTOUPDATE = 'true';
    environment.OPENCODE_CONFIG_CONTENT = JSON.stringify({
        ...JSON.parse(environment.OPENCODE_CONFIG_CONTENT || '{}'),
        automations: false,
        warming: false,
        websearch: false
    });
    let profile = nativeStoragePath('data');
    let database = nativeStoragePath('db');
    let legacyAuth = join(profile, 'auth.json');
    let hasEnvironment = Object.values(providers).some(variable => environment[variable]?.trim());
    let exists = name =>
        lstat(name).then(
            () => true,
            error => {
                if (error.code !== 'ENOENT') throw error;
                return false;
            }
        );
    if (!(await exists(database)) && !(await exists(legacyAuth)) && !hasEnvironment)
        return { keys: {}, ids: [], models: [], default: null };
    await nativeProfile(profile);
    if (
        options.explicitProfile &&
        ((await realpath(dirname(database))) !== profileDataDirectory ||
            ((await exists(database)) && dirname(await realpath(database)) !== profileDataDirectory) ||
            ((await exists(legacyAuth)) && dirname(await realpath(legacyAuth)) !== profileDataDirectory))
    )
        throw new Error('OpenCode authentication storage does not match its profile.');
    clientDirectory = await mkdtemp(join(tmpdir(), 'aihelper-opencode-'));
    environment.XDG_STATE_HOME = join(clientDirectory, 'state');
    await startServer();
    // This is the credential list used by the native auth export command.
    let credentials = (await read('/api/credential'))?.data;
    if (!Array.isArray(credentials)) throw new Error();
    let keys = {};
    let active = new Set();
    for (let credential of credentials) {
        let provider = credential.integrationID;
        if (!Object.hasOwn(providers, provider) || credential.active !== true) continue;
        if (active.has(provider)) throw new Error();
        active.add(provider);
        if (credential.value?.type === 'key' && credential.value.key?.trim()) keys[provider] = credential.value.key;
    }
    if (options.allowEnvironment)
        for (let [provider, variable] of Object.entries(providers)) {
            if (!active.has(provider) && environment[variable]?.trim()) keys[provider] = environment[variable];
        }
    if (!options.catalog) {
        return { keys: keys.openrouter ? { openrouter: keys.openrouter } : {}, ids: [], models: [] };
    }
    if (!Object.keys(keys).length) return { keys: {}, ids: [], models: [], default: null };

    // The CLI waits for native plugin/catalog settlement before listing models on this very server.
    let available = execFileSync(binary, ['models', '--server', endpoint.href], {
        env: environment,
        encoding: 'utf8',
        timeout: 15000
    })
        .trim()
        .split('\n');
    let models = [];
    let defaultModel = null;
    if (keys.openrouter && available.some(id => id.trim().startsWith('openrouter/'))) {
        let snapshot = (await read('/api/model'))?.data;
        if (!Array.isArray(snapshot)) throw new Error();
        models = snapshot
            .filter(model => model.providerID === 'openrouter' && hasNativeCatalogMetadata(model))
            .map(({ id, type, enabled, capabilities, limit, cost, variants }) => ({
                id,
                type,
                enabled,
                capabilities,
                limit,
                cost,
                variants: variants?.map(variant => ({
                    id: variant.id,
                    thinking: variant.settings?.reasoning?.enabled === true
                }))
            }));
        let nativeDefault = (await read('/api/model/default').catch(() => null))?.data;
        if (nativeDefault) defaultModel = `${nativeDefault.providerID}/${nativeDefault.id}`;
    }
    return {
        keys: Object.fromEntries(Object.keys(keys).map(provider => [provider, true])),
        ids: available,
        models,
        default: defaultModel
    };
}

async function isolatedPromptRuntime() {
    let profile;
    let owner;
    let automations = [];
    let status = 'failed';
    let reason = 'configuration';
    let deadline;
    let eventLines;
    let runtimeAbort = new AbortController();
    let stopRuntime = () => runtimeAbort.abort();
    process.once('SIGINT', stopRuntime);
    process.once('SIGTERM', stopRuntime);
    let report = (state, details = {}) =>
        emit({ type: 'native.prompt_runtime', state, profile, owner_session_id: owner, automations, ...details });
    try {
        let initial = await messages.next();
        if (initial.done) throw new Error();
        let approved = JSON.parse(initial.value);
        void messages.next().then(stopRuntime, stopRuntime);
        let model = String(approved.model ?? '').match(
            /^(opencode-go|synthetic|openrouter|openai-compatible)\/([a-zA-Z0-9_.:/-]+)$/
        );
        if (
            process.platform !== 'linux' ||
            !model ||
            typeof approved.apiKey !== 'string' ||
            !approved.apiKey.trim() ||
            !Number.isInteger(approved.timeout) ||
            approved.timeout < 1 ||
            approved.timeout > 86400 ||
            !Array.isArray(approved.automations) ||
            !approved.automations.length ||
            typeof approved.profile !== 'string' ||
            !isAbsolute(approved.profile) ||
            resolve(approved.profile) !== approved.profile ||
            approved.profile === '/'
        )
            throw new Error();
        let until = Date.now() + approved.timeout * 1000;
        for (let item of approved.automations) {
            if (
                !item ||
                Object.keys(item).sort().join(',') !== 'at,name,prompt' ||
                typeof item.name !== 'string' ||
                !item.name.trim() ||
                typeof item.prompt !== 'string' ||
                !item.prompt.trim() ||
                typeof item.at !== 'string' ||
                !/(?:Z|[+-]\d{2}:\d{2})$/.test(item.at) ||
                !Number.isFinite(Date.parse(item.at)) ||
                Date.parse(item.at) <= Date.now() ||
                Date.parse(item.at) >= until
            )
                throw new Error();
        }
        let inferenceEndpoint = approved.inferenceEndpoint;
        if (model[1] === 'openai-compatible') {
            let url = new URL(inferenceEndpoint);
            if (
                (url.protocol !== 'https:' && !(url.protocol === 'http:' && url.hostname === '127.0.0.1')) ||
                url.username ||
                url.password ||
                url.search ||
                url.hash
            )
                throw new Error();
        } else if (inferenceEndpoint !== null) throw new Error();
        // The native Linux server also discovers system-wide OpenCode configuration.
        let systemConfig = await lstat('/etc/opencode').catch(error => {
            if (error.code !== 'ENOENT') throw error;
            return null;
        });
        if (systemConfig || (await realpath(dirname(approved.profile))) !== dirname(approved.profile))
            throw new Error();
        await mkdir(approved.profile, { mode: 0o700 });
        profile = approved.profile;
        let data = join(profile, 'opencode', 'data');
        let nativeData = join(data, 'opencode');
        let workdir = join(profile, 'work');
        for (let path of [
            nativeData,
            workdir,
            join(profile, 'home'),
            join(profile, 'config'),
            join(profile, 'cache'),
            join(profile, 'state')
        ]) {
            await mkdir(path, { recursive: true, mode: 0o700 });
        }
        await writeFile(join(nativeData, '.aihelper-prompt-runtime'), 'prompt-runtime\n', { flag: 'wx', mode: 0o600 });
        profileLock = join(nativeData, '.aihelper-server.lock');
        await writeFile(profileLock, '', { flag: 'wx', mode: 0o600 });
        let permissions = [{ action: '*', resource: '*', effect: 'deny' }];
        let selectedModel = { providerID: model[1], id: model[2] };
        let provider = {
            settings: { apiKey: '{env:AIHELPER_PROMPT_MODEL_KEY}' },
            models: { [model[2]]: { capabilities: { tools: false } } }
        };
        if (inferenceEndpoint !== null) {
            provider.package = '@ai-sdk/openai-compatible';
            provider.name = 'Dedicated inference';
            provider.settings.baseURL = inferenceEndpoint;
            provider.models[model[2]].name = model[2];
            provider.models[model[2]].limit = { context: 32000, output: 4096 };
        }
        let config = {
            automations: true,
            websearch: false,
            warming: false,
            snapshots: false,
            permissions,
            agents: {
                build: {
                    system: 'Answer the approved prompt using text only. No tools or external actions are available.',
                    permissions
                },
                title: { disabled: true }
            },
            compaction: { auto: false },
            mcp: { servers: {} },
            instructions: [],
            skills: [],
            plugins: ['-opencode.config.compatibility'],
            providers: { [model[1]]: provider }
        };
        environment = {
            PATH: [dirname(process.execPath), '/usr/local/bin', '/usr/bin', '/bin'].join(delimiter),
            HOME: join(profile, 'home'),
            PWD: workdir,
            XDG_DATA_HOME: data,
            XDG_CONFIG_HOME: join(profile, 'config'),
            XDG_CACHE_HOME: join(profile, 'cache'),
            XDG_STATE_HOME: join(profile, 'state'),
            OPENCODE_CONFIG_CONTENT: JSON.stringify(config),
            OPENCODE_DISABLE_CLAUDE_CODE: 'true',
            OPENCODE_DISABLE_EXTERNAL_SKILLS: 'true',
            OPENCODE_DISABLE_PROJECT_CONFIG: 'true',
            OPENCODE_DISABLE_AUTOUPDATE: 'true',
            OPENCODE_DISABLE_MODELS_FETCH: 'true',
            OPENCODE_PASSWORD: password,
            AIHELPER_PROMPT_MODEL_KEY: approved.apiKey
        };
        process.chdir(workdir);
        binary = execFileSync('/bin/sh', ['-c', 'command -v "$1"', 'sh', binary], {
            env: environment,
            encoding: 'utf8',
            timeout: 5000
        }).trim();
        let versionData = join(profile, 'version-check');
        let version;
        try {
            version = execFileSync(binary, ['--version'], {
                env: { ...environment, XDG_DATA_HOME: versionData },
                encoding: 'utf8',
                timeout: 5000
            })
                .trim()
                .match(/^opencode v(2\.4\.[56])$/)?.[1];
            if (!version || (model[1] === 'openrouter' && version !== '2.4.6')) throw new Error();
        } finally {
            await rm(versionData, { recursive: true, force: true });
        }
        deadline = setTimeout(stopRuntime, Math.max(0, until - Date.now()));
        reason = 'startup';
        if (runtimeAbort.signal.aborted) throw new Error();
        await startServer();
        let info = await read('/api/info');
        let location = await read('/api/location');
        if (info?.version !== version || location?.directory !== workdir) throw new Error();
        let entries = await read(`/api/config?${new URLSearchParams({ 'location[directory]': workdir })}`);
        let documents = entries?.filter(entry => entry.type === 'document') ?? [];
        if (
            documents.length !== 1 ||
            documents[0].path ||
            documents[0].info?.automations !== true ||
            documents[0].info?.websearch !== false ||
            Object.keys(documents[0].info?.mcp?.servers ?? {}).length ||
            JSON.stringify(documents[0].info?.permissions) !== JSON.stringify(permissions) ||
            JSON.stringify(documents[0].info?.agents?.build?.permissions) !== JSON.stringify(permissions) ||
            documents[0].info?.providers?.[model[1]]?.models?.[model[2]]?.capabilities?.tools !== false
        )
            throw new Error();
        let locationQuery = new URLSearchParams({ 'location[directory]': workdir });
        let configured = false;
        for (let delay of [0, 150, 300, 600, 1200]) {
            if (delay) await sleep(delay, undefined, { signal: runtimeAbort.signal });
            let [models, mcp, plugins] = await Promise.all([
                read(`/api/model?${locationQuery}`),
                read(`/api/mcp?${locationQuery}`),
                read(`/api/plugin?${locationQuery}`)
            ]);
            if (
                !Array.isArray(mcp?.data) ||
                mcp.data.length ||
                !Array.isArray(plugins?.data) ||
                plugins.data.some(item => item.source?.type !== 'builtin')
            )
                throw new Error();
            let effectiveModel = models?.data?.find(
                item => item.providerID === selectedModel.providerID && item.id === selectedModel.id
            );
            if (
                effectiveModel?.capabilities?.tools === false &&
                (model[1] !== 'openrouter' || hasNativeCatalogMetadata(effectiveModel)) &&
                ['opencode.config.policy', 'opencode.config.websearch'].every(id =>
                    plugins.data.some(plugin => plugin.id === id && plugin.state.status === 'active')
                )
            ) {
                configured = true;
                break;
            }
        }
        if (!configured) throw new Error();
        async function createSession() {
            if (runtimeAbort.signal.aborted) throw new Error();
            let result = await request('/api/session', 'POST', {
                id: `ses_${randomBytes(13).toString('hex')}`,
                location: { directory: workdir },
                agent: 'build',
                model: selectedModel,
                permissions
            });
            if (!result.ok) throw new Error();
            let data = (await result.json()).data;
            if (
                typeof data?.id !== 'string' ||
                data.location?.directory !== workdir ||
                JSON.stringify(data.permissions) !== JSON.stringify(permissions)
            )
                throw new Error();
            return data.id;
        }
        owner = await createSession();
        for (let item of approved.automations) {
            if (runtimeAbort.signal.aborted) throw new Error();
            automations.push({ target_session_id: await createSession(), name: item.name });
        }
        let eventResponse = await request('/api/event', 'GET', undefined, runtimeAbort.signal);
        if (!eventResponse.ok || !eventResponse.body) throw new Error();
        let eventBody = Readable.fromWeb(eventResponse.body);
        eventBody.on('error', () => {});
        eventLines = createInterface({ input: eventBody });
        eventLines.on('error', () => {});
        let lines = eventLines[Symbol.asyncIterator]();
        let connection;
        do {
            connection = await lines.next();
        } while (!connection.done && !connection.value.startsWith('data:'));
        if (connection.done || JSON.parse(connection.value.slice(5)).type !== 'server.connected') throw new Error();
        reason = 'provisioning';
        report('prepared');
        for (let [index, item] of approved.automations.entries()) {
            if (runtimeAbort.signal.aborted || Date.parse(item.at) <= Date.now()) throw new Error();
            let target = automations[index];
            let outcome = await request('/api/experimental/automation', 'POST', {
                sessionID: owner,
                name: item.name,
                trigger: { type: 'at', at: item.at },
                action: { type: 'prompt', prompt: item.prompt, to: { session: target.target_session_id } }
            });
            if (!outcome.ok) throw new Error();
            let record = (await outcome.json()).data;
            if (
                typeof record?.id !== 'string' ||
                record.sessionID !== owner ||
                record.directory !== workdir ||
                record.action?.type !== 'prompt' ||
                record.action?.prompt !== item.prompt ||
                record.action?.to?.session !== target.target_session_id ||
                record.trigger?.type !== 'at' ||
                Date.parse(record.trigger.at) !== Date.parse(item.at)
            )
                throw new Error();
            target.automation_id = record.id;
            report('scheduled');
        }
        reason = 'completion_unverified';
        for await (let line of lines) {
            if (!line.startsWith('data:')) continue;
            let event = JSON.parse(line.slice(5));
            if (
                event.type === 'permission.asked' ||
                event.type === 'form.created' ||
                event.type.startsWith('session.tool.')
            ) {
                reason = 'unexpected_tool_context';
                throw new Error();
            }
            if (
                !['session.execution.succeeded', 'session.execution.failed', 'session.execution.interrupted'].includes(
                    event.type
                )
            )
                continue;
            let target = automations.find(item => item.target_session_id === event.data?.sessionID);
            if (!target || target.outcome) throw new Error();
            let history = await read(
                `/api/session/${encodeURIComponent(target.target_session_id)}/message?order=asc&limit=200`
            );
            let records = history?.data ?? [];
            let user = records.filter(item => item.type === 'user');
            let idle = records.filter(item => item.type === 'idle');
            let assistant = records.filter(item => item.type === 'assistant');
            let outcome = event.type.slice('session.execution.'.length);
            let record = (await read(`/api/experimental/automation/${encodeURIComponent(target.automation_id)}`))?.data;
            if (
                user.length !== 1 ||
                records[0]?.id !== user[0].id ||
                user[0].metadata?.automation?.id !== target.automation_id ||
                user[0].metadata?.automation?.run !== 1 ||
                record?.status !== 'done' ||
                record?.runCount !== 1 ||
                idle.length !== 1 ||
                idle[0].outcome !== outcome ||
                records.length >= 200 ||
                records.at(-1)?.id !== idle[0].id ||
                (outcome === 'succeeded' &&
                    (assistant.at(-1)?.finish !== 'stop' || !assistant.at(-1)?.time?.completed)) ||
                records.some(
                    item =>
                        !['user', 'assistant', 'idle'].includes(item.type) ||
                        item.content?.some(part => part.type === 'tool')
                )
            )
                throw new Error();
            target.outcome = outcome;
            target.input_id = user[0].id;
            target.completion_id = idle[0].id;
            report('settled');
            if (automations.every(item => item.outcome)) {
                status = automations.every(item => item.outcome === 'succeeded') ? 'completed' : 'failed';
                reason = status === 'completed' ? null : 'native_outcome';
                break;
            }
        }
    } catch {
        if (runtimeAbort.signal.aborted) reason = 'interrupted';
    } finally {
        clearTimeout(deadline);
        eventLines?.close();
        stopRuntime();
        input.close();
        process.stdin.destroy();
        await shutdownServer();
        report('finished', { status, reason });
    }
    return status === 'completed' ? 0 : 1;
}

async function prepareWebSearch() {
    let directory = new URLSearchParams({ 'location[directory]': process.cwd() });
    let configPath = `/api/config?${directory}`;

    async function readProjectConfig() {
        // The first config request boots project services on each private server.
        let seconds = 15;
        let timeout = AbortSignal.timeout(seconds * 1000);
        try {
            return await read(configPath, AbortSignal.any([timeout, events.signal]));
        } catch (error) {
            if (stopping) throw error;
            let reason = timeout.aborted ? `timed out after ${seconds} seconds` : 'failed';
            fail('opencode.startup', `OpenCode project initialization ${reason}; no prompt was submitted.`, {
                phase: 'startup'
            });
            throw error;
        }
    }

    let config = await readProjectConfig();
    let choice = config?.findLast(entry => entry.info?.websearch !== undefined)?.info.websearch;

    async function configured(provider) {
        // Server readiness precedes application of its web search policy and settings.
        let seconds = 15;
        let signal = AbortSignal.any([events.signal, AbortSignal.timeout(seconds * 1000)]);
        async function poll(path) {
            let attempt = AbortSignal.any([signal, AbortSignal.timeout(2500)]);
            return read(`${path}?${directory}`, attempt).catch(() => null);
        }

        let delay = 150;
        while (!signal.aborted) {
            let plugins = await poll('/api/plugin');
            if (
                ['opencode.config.policy', 'opencode.config.websearch'].every(id =>
                    plugins?.data.some(plugin => plugin.id === id && plugin.state.status === 'active')
                )
            ) {
                if (!provider) return true;
                let providers = await poll('/api/websearch/provider');
                if (providers?.data.some(item => item.id === provider)) return true;
            }
            await sleep(delay, undefined, { signal }).catch(error => {
                if (!signal.aborted) throw error;
            });
            delay = Math.min(delay * 2, 600);
        }
        if (!provider && !stopping) {
            let message = `OpenCode plugin readiness timed out after ${seconds} seconds; no prompt was submitted.`;
            fail('opencode.startup', message, { phase: 'startup' });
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
    config = await readProjectConfig();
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
        project_id: projectID,
        prompt_id: promptID,
        native_event_id: event?.id,
        native_sequence: event?.durable?.seq,
        input_id: event?.data?.inboxID,
        accepts_steering: state === 'delivered' || state === 'settled' ? acceptsSteering : undefined,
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

function noticeJob(metadata) {
    if (!metadata) return;
    if (typeof metadata.jobID === 'string' && jobs.has(metadata.jobID)) return jobs.get(metadata.jobID);
    if (typeof metadata.shellID === 'string' && jobs.has(metadata.shellID)) return jobs.get(metadata.shellID);
    if (typeof metadata.childID === 'string')
        return [...jobs.values()].find(job => job.native.childSessionID === metadata.childID);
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
    if (data.sessionID !== session) {
        if (automationHistoryReady && typeof data.sessionID === 'string') {
            if (event.type === 'session.inbox.delivered') void queueAutomationHistory(data.sessionID, false);
            if (
                ['session.execution.succeeded', 'session.execution.failed', 'session.execution.interrupted'].includes(
                    event.type
                )
            )
                void queueAutomationHistory(data.sessionID);
        }
        return;
    }
    if (event.type === 'session.inbox.enqueued') {
        queuedInputs.set(data.inboxID, data.item);
        if (data.inboxID === promptID) admittedPrompt();
        confirmSteering(data.inboxID);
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
        let notice = synthetic && noticeJob(item?.payload?.metadata ?? persisted?.metadata);
        if (own || notice) {
            if (own) {
                acceptsSteering = true;
                deliveredInputs.add(data.inboxID);
                confirmSteering(data.inboxID);
            }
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
                if (!stopping) for (let input of waiting.splice(0)) steer(input);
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
            acceptsSteering = false;
            context('settled', event);
            visible = false;
            executionOwned = false;
            if (outcome !== 'succeeded' && !stopping) {
                terminalError = true;
                emit({
                    type: 'error',
                    sessionID: session,
                    nativeInputIDs: [...deliveredInputs],
                    nativeEventID: event.id,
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
            confirmSteering(id);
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
        confirmSteering(id);
        return;
    }
    if (steeringInputs.has(id)) {
        unverifiedSteers.add(id);
        return;
    }
    if (!stopping)
        fail(
            delivery === 'queue' ? 'opencode.delivery_unverified' : 'opencode.steering_unverified',
            'OpenCode did not confirm the input; it was not replayed.',
            { phase: delivery === 'queue' ? 'reconcile' : 'steering', promptID: id }
        );
}

function steer({ text, steering_id: id }) {
    submissions = submissions
        .then(async () => {
            if (finished || !acceptsSteering || stopping || terminalError) {
                if (id) emit({ type: 'steering_receipt', id, status: 'not_accepted' });
                else if (!stopping && !terminalError)
                    fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', {
                        phase: 'steering'
                    });
                return;
            }
            let nativeId = `msg_${randomBytes(13).toString('hex')}`;
            if (id) steeringInputs.set(nativeId, id);
            await submit(text, nativeId, 'steer');
        })
        .finally(notify);
}

function stop() {
    if (finished || stopTask) return stopTask;
    stopping = true;
    if (!submitting) events.abort();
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

async function nativeMessages(sessionPath, boundaryID) {
    let messages = [];
    let query = 'order=desc';
    let cursors = new Set();
    let ids = new Set();
    while (true) {
        let page = await read(`${sessionPath}/message?limit=200&${query}`);
        if (!Array.isArray(page?.data)) return null;
        if (!page.data.length) return boundaryID ? null : { anchor: null, messages: messages.reverse() };
        for (let message of page.data) {
            if (typeof message?.id !== 'string' || !message.id || ids.has(message.id)) return null;
            ids.add(message.id);
            if (message.id === boundaryID) return { anchor: message, messages: messages.reverse() };
            messages.push(message);
        }
        if (!page.cursor?.next) return boundaryID ? null : { anchor: null, messages: messages.reverse() };
        if (typeof page.cursor.next !== 'string' || cursors.has(page.cursor.next)) return null;
        cursors.add(page.cursor.next);
        query = `cursor=${encodeURIComponent(page.cursor.next)}`;
    }
}

async function history() {
    let result = await nativeMessages(path, promptID);
    return result?.anchor?.type === 'user' ? result.messages : null;
}

function automationTarget(record) {
    if (
        record?.sessionID !== session ||
        record.projectID !== projectID ||
        record.directory !== directory ||
        record.action?.type !== 'prompt' ||
        typeof record.action.to?.session !== 'string' ||
        !record.action.to.session ||
        record.action.to.session === session ||
        typeof record.id !== 'string' ||
        !record.id ||
        !['active', 'paused', 'done'].includes(record.status) ||
        !Number.isInteger(record.runCount) ||
        record.runCount < 0
    )
        return null;
    return {
        automation_id: record.id,
        target_session_id: record.action.to.session,
        status: record.status,
        run_count: record.runCount,
        registered: true
    };
}

function automationReplies(target, snapshot, authorizedIDs, previousCursor) {
    let relevant = new Set(['user', 'synthetic', 'shell', 'assistant', 'idle']);
    let outcomes = ['succeeded', 'failed', 'interrupted'];
    let nonInput = new Set(['agent', 'model', 'system', 'skill', 'compaction']);
    let stoppedReply = (message, following) =>
        message?.type === 'assistant' &&
        message.finish === 'stop' &&
        Number.isFinite(message.time?.completed) &&
        message.time.completed > 0 &&
        following?.type === 'user' &&
        message.time.completed < following.time?.created;
    if (
        previousCursor &&
        !(
            (snapshot.anchor?.type === 'idle' &&
                outcomes.includes(snapshot.anchor.outcome) &&
                Number.isFinite(snapshot.anchor.time?.created)) ||
            stoppedReply(
                snapshot.anchor,
                snapshot.messages.find(message => relevant.has(message.type))
            )
        )
    )
        throw new Error();
    let cursor = previousCursor ?? null;
    let turns = [];
    let inputs = [];
    let assistants = [];
    let exclusive = true;
    let lastAssistant;
    function settle(boundary, outcome) {
        if (exclusive && inputs.length) {
            if (
                (outcome === 'succeeded' || outcome === null) &&
                (!assistants.length ||
                    assistants.at(-1).finish !== 'stop' ||
                    assistants.some(
                        message =>
                            !Number.isFinite(message.time?.completed) || message.time.completed <= 0 || !message.finish
                    ))
            )
                throw new Error();
            let completedAt = boundary.type === 'idle' ? boundary.time?.created : boundary.time?.completed;
            if (!Number.isFinite(completedAt) || assistants.some(message => !Array.isArray(message.content)))
                throw new Error();
            turns.push({
                type: 'native.automation_turn',
                harness: 'opencode',
                source: 'automation',
                id: inputs[0].id,
                owner_session_id: session,
                session_id: target.id,
                parent_session_id: target.parentID ?? null,
                scope: 'independent_reply',
                inputs,
                assistant_message_ids: assistants.map(message => message.id),
                response: assistants
                    .flatMap(message =>
                        (message.content ?? [])
                            .filter(part => part.type === 'text' && typeof part.text === 'string' && part.text)
                            .map(part => part.text)
                    )
                    .join('\n\n'),
                completion_id: boundary.id,
                completed_at: completedAt,
                status: outcome ?? 'reply_completed',
                execution_outcome: outcome,
                error: boundary.error
                    ? { type: boundary.error.type ?? null, message: boundary.error.message ?? null }
                    : null
            });
        }
        cursor = boundary.id;
        inputs = [];
        assistants = [];
        exclusive = true;
        lastAssistant = undefined;
    }
    for (let message of snapshot.messages) {
        if (!relevant.has(message.type) && !nonInput.has(message.type)) throw new Error();
        if (message.type === 'user') {
            if (stoppedReply(lastAssistant, message)) settle(lastAssistant, null);
            lastAssistant = undefined;
            let automation = message.metadata?.automation;
            if (!authorizedIDs.has(automation?.id)) {
                exclusive = false;
                continue;
            }
            if (
                !Number.isInteger(automation.run) ||
                automation.run < 1 ||
                !Number.isFinite(automation.dueAt) ||
                !Number.isFinite(message.time?.created) ||
                typeof message.text !== 'string' ||
                (automation.name !== undefined && typeof automation.name !== 'string')
            )
                throw new Error();
            inputs.push({
                id: message.id,
                automation_id: automation.id,
                automation_name: automation.name ?? null,
                automation_run: automation.run,
                due_at: automation.dueAt,
                delivered_at: message.time.created,
                text: message.text
            });
            continue;
        }
        if (message.type === 'synthetic' || message.type === 'shell') {
            exclusive = false;
            lastAssistant = undefined;
        }
        if (message.type === 'assistant') {
            if (!inputs.length) exclusive = false;
            assistants.push(message);
            lastAssistant = message;
        }
        if (message.type === 'idle') {
            if (!outcomes.includes(message.outcome) || !Number.isFinite(message.time?.created)) throw new Error();
            settle(message, message.outcome);
        }
    }
    return { cursor, turns };
}

function automationHistoryScope() {
    return {
        owner_session_id: session,
        project_id: projectID,
        directory,
        profile_data_directory: profileDataDirectory
    };
}

function reportAutomationHistory(status, state, turns, failedTargets = []) {
    let event = {
        type: 'native.automation_history',
        harness: 'opencode',
        ...automationHistoryScope(),
        status,
        state,
        turns,
        failed_target_session_ids: failedTargets
    };
    let snapshot = JSON.stringify({ status, state, failedTargets });
    if (turns.length || snapshot !== lastAutomationSnapshot) {
        lastAutomationSnapshot = snapshot;
        emit(event);
    }
}

async function collectAutomationHistory(onlyTarget, readReplies) {
    try {
        let scope = automationHistoryScope();
        if (typeof projectID !== 'string' || !projectID) throw new Error();
        let previous = automationHistoryState ??
            options.automationHistory ?? { ...scope, automation_targets: [], cursors: {} };
        if (
            Object.keys(scope).some(key => previous[key] !== scope[key]) ||
            !Array.isArray(previous.automation_targets) ||
            !previous.cursors ||
            typeof previous.cursors !== 'object'
        )
            throw new Error();
        let observed = new Map();
        for (let mapping of previous.automation_targets) {
            if (
                typeof mapping.automation_id !== 'string' ||
                !mapping.automation_id ||
                typeof mapping.target_session_id !== 'string' ||
                !mapping.target_session_id ||
                mapping.target_session_id === session ||
                observed.has(mapping.automation_id) ||
                !['active', 'paused', 'done'].includes(mapping.status) ||
                !Number.isInteger(mapping.run_count) ||
                mapping.run_count < 0 ||
                typeof mapping.registered !== 'boolean'
            )
                throw new Error();
            observed.set(mapping.automation_id, {
                automation_id: mapping.automation_id,
                target_session_id: mapping.target_session_id,
                status: mapping.status,
                run_count: mapping.run_count,
                registered: mapping.registered
            });
        }
        let cursors = new Map(Object.entries(previous.cursors));
        if (
            [...cursors].some(
                ([targetID, cursor]) =>
                    ![...observed.values()].some(mapping => mapping.target_session_id === targetID) ||
                    (cursor !== null && (typeof cursor !== 'string' || !cursor))
            )
        )
            throw new Error();
        let registry = await read(
            `/api/experimental/automation?${new URLSearchParams({ sessionID: session, directory })}`
        );
        if (!Array.isArray(registry?.data)) throw new Error();
        let mappings = new Map();
        for (let record of registry.data) {
            if (record.sessionID !== session || record.projectID !== projectID || record.directory !== directory)
                throw new Error();
            let mapping = automationTarget(record);
            if (mapping) mappings.set(mapping.automation_id, mapping);
        }
        for (let [id, mapping] of observed) {
            let current = mappings.get(id);
            if (current && current.target_session_id !== mapping.target_session_id) throw new Error();
            if (current) continue;
            let record = await read(`/api/experimental/automation/${encodeURIComponent(id)}`);
            if (record !== null) throw new Error();
            mappings.set(id, { ...mapping, registered: false });
        }
        let targets = new Map();
        let failed = [];
        for (let mapping of mappings.values()) {
            if (!targets.has(mapping.target_session_id)) targets.set(mapping.target_session_id, []);
            targets.get(mapping.target_session_id).push(mapping);
        }
        let verifiedMappings = [];
        let turns = [];
        for (let [targetID, targetMappings] of targets) {
            if (
                onlyTarget &&
                onlyTarget !== targetID &&
                targetMappings.every(mapping => observed.has(mapping.automation_id))
            ) {
                verifiedMappings.push(...targetMappings);
                continue;
            }
            let verified = false;
            try {
                let targetPath = `/api/session/${encodeURIComponent(targetID)}`;
                let target = (await read(targetPath))?.data;
                if (
                    target?.id !== targetID ||
                    target.projectID !== projectID ||
                    target.location?.directory !== directory
                )
                    throw new Error();
                verifiedMappings.push(...targetMappings);
                verified = true;
                if (readReplies && (!onlyTarget || onlyTarget === targetID)) {
                    let cursor = cursors.get(targetID) ?? null;
                    let snapshot = await nativeMessages(targetPath, cursor);
                    if (!snapshot) throw new Error();
                    let authorizedIDs = new Set(targetMappings.map(mapping => mapping.automation_id));
                    let unknownIDs = new Set(
                        snapshot.messages
                            .filter(
                                message =>
                                    message.type === 'user' && typeof message.metadata?.automation?.id === 'string'
                            )
                            .map(message => message.metadata.automation.id)
                            .filter(id => !authorizedIDs.has(id))
                    );
                    for (let id of unknownIDs) {
                        let record = (await read(`/api/experimental/automation/${encodeURIComponent(id)}`))?.data;
                        // A new owner timer can appear between the registry and the message snapshot.
                        // Do not advance past a record whose foreign ownership is not verified.
                        if (
                            record?.id !== id ||
                            typeof record.sessionID !== 'string' ||
                            record.sessionID === session ||
                            record.action?.type !== 'prompt' ||
                            record.action.to?.session !== targetID
                        )
                            throw new Error();
                    }
                    let result = automationReplies(target, snapshot, authorizedIDs, cursor);
                    cursors.set(targetID, result.cursor);
                    turns.push(...result.turns);
                }
            } catch {
                failed.push(targetID);
                if (!verified)
                    verifiedMappings.push(...targetMappings.filter(mapping => observed.has(mapping.automation_id)));
            }
        }
        automationHistoryState = {
            ...scope,
            automation_targets: verifiedMappings,
            cursors: Object.fromEntries(cursors)
        };
        reportAutomationHistory(failed.length ? 'partial' : 'complete', automationHistoryState, turns, failed);
    } catch {
        reportAutomationHistory('unavailable', null, []);
    }
}

function queueAutomationHistory(target = null, readReplies = true) {
    automationHistoryWork = automationHistoryWork.then(() => collectAutomationHistory(target, readReplies));
    return automationHistoryWork;
}

async function reconcile() {
    let records = await history().catch(() => null);
    if (!records) return false;
    admittedPrompt();
    promoted = true;
    deliveredInputs.add(promptID);
    let verified = false;
    let other = false;
    let failure;
    for (let message of records) {
        if (message.type === 'idle') {
            verified = message.outcome === 'succeeded';
            if (!verified && !terminalError && !stopping) {
                terminalError = true;
                emit({
                    type: 'error',
                    nativeOutcome: message.outcome,
                    nativeInputIDs: [...deliveredInputs],
                    nativeCompletionID: message.id,
                    nativeMessageID: failure?.id,
                    error: message.error ??
                        failure?.error ?? { type: 'aborted', message: `OpenCode execution ${message.outcome}.` }
                });
            }
            if (!verified) break;
            failure = undefined;
            continue;
        }
        if (message.type === 'user' || message.type === 'synthetic') {
            let job = message.type === 'synthetic' ? noticeJob(message.metadata) : undefined;
            if (ownedInputs.has(message.id) || job) {
                if (ownedInputs.has(message.id)) {
                    deliveredInputs.add(message.id);
                    confirmSteering(message.id);
                }
                if (job) job.resultDelivered = true;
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
        if (message.error && message.time.completed !== undefined) failure = message;
    }
    if (!verified && failure && !terminalError && !stopping) {
        terminalError = true;
        emit({
            type: 'error',
            nativeInputIDs: [...deliveredInputs],
            nativeMessageID: failure.id,
            error: failure.error
        });
    }
    return verified && !other && [...ownedInputs].every(id => deliveredInputs.has(id) || unverifiedSteers.has(id));
}

if (profileInspection) {
    let snapshot;
    try {
        snapshot = await inspectProfile();
    } catch {
        process.exitCode = 1;
    } finally {
        input.close();
        await shutdownServer().finally(async () => {
            if (clientDirectory) await rm(clientDirectory, { recursive: true, force: true });
        });
    }
    if (snapshot) emit(snapshot);
    await new Promise(resolve => process.stdout.write('', resolve));
    process.exit(process.exitCode ?? 0);
}

if (promptRuntime) {
    let exitCode = await isolatedPromptRuntime();
    await new Promise(resolve => process.stdout.write('', resolve));
    process.exit(exitCode);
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
            if (!message.text) continue;
            if (promoted || stopping) steer(message);
            else waiting.push(message);
        }
        await stop();
    })();
    void followups.catch(() => stop());
    if (!binary.includes('/'))
        binary = execFileSync('/bin/sh', ['-c', 'command -v "$1"', 'sh', binary], { encoding: 'utf8' }).trim();
    binary = resolve(binary);
    for (let variable of ['OPENCODE_DB', 'OPENCODE_CONFIG', 'OPENCODE_CONFIG_CONTENT'])
        if (environment[variable] === '') delete environment[variable];
    await nativeProfile();
    if (environment.AIHELPER_OPENCODE_AUTH_UNAVAILABLE === '1') {
        fail(
            'opencode.profile_auth_unavailable',
            'No active credential for the selected provider was confirmed in this profile.',
            {
                phase: 'startup'
            }
        );
        throw new Error();
    }
    delete environment.AIHELPER_OPENCODE_AUTH_UNAVAILABLE;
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
    projectID = target.projectID;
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
    automationHistoryReady = true;
    void queueAutomationHistory();
    submitting = true;
    submissions = submit(JSON.parse(initial.value).text, promptID, 'queue', files);
    await submissions;
    while (!stopping && !terminalError && !streamLost) {
        let eventSignal = changed;
        if (outcome) {
            await submissions;
            await reconcileJobs();
            if (waiting.some(input => !input.steering_id)) {
                fail('opencode.steering_unsubmitted', 'OpenCode ended before accepting a follow-up.', {
                    phase: 'steering'
                });
                break;
            }
            let pendingSteers = [...ownedInputs].some(
                id => !deliveredInputs.has(id) && !cancelledInputs.has(id) && !unverifiedSteers.has(id)
            );
            let pendingJobs = [...jobs.values()].some(job => !job.status || job.status === 'running');
            if (!pendingSteers && !pendingJobs && background) {
                let nativeJobs = await read(
                    `/api/experimental/job?sessionID=${encodeURIComponent(session)}&descendants=true`
                );
                let inbox = await read(`${path}/inbox`);
                let active = await read('/api/session/active');
                pendingJobs =
                    nativeJobs?.data.some(job => jobs.has(job.id)) ||
                    inbox?.data.some(item => item.type === 'synthetic' && noticeJob(item.payload?.metadata)) ||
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
    let failure = [...jobs.values()].find(
        job =>
            job.status !== 'completed' &&
            !(
                verified &&
                job.resultDelivered &&
                (job.status === 'error' || (job.status === 'cancelled' && job.cancellation === 'confirmed'))
            )
    );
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
    for (let { steering_id: id } of waiting.splice(0)) {
        if (id) emit({ type: 'steering_receipt', id, status: 'not_accepted' });
    }
    let collectHistory = automationHistoryReady && !stopping;
    automationHistoryReady = false;
    events.abort();
    if (collectHistory) await queueAutomationHistory();
    else await automationHistoryWork;
    if (submitting) context('detached');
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
