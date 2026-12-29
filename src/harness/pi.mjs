import { randomUUID } from 'node:crypto';
import { readFileSync, realpathSync } from 'node:fs';
import { findPackageJSON } from 'node:module';
import { dirname, extname, join } from 'node:path';
import { createInterface } from 'node:readline';
import { setTimeout as delay } from 'node:timers/promises';

let [, script, argument, binary] = process.argv;
let catalog = script === '-';
let options = JSON.parse(catalog ? argument : readFileSync(argument, 'utf8'));
let output = process.stdout.write.bind(process.stdout);
let emit = event => output(`${JSON.stringify(event)}\n`);
let phase = 'startup';
let session, modelRuntime, input;
let stopped = false;

try {
    if (options.store || options.profile) process.env.PI_CODING_AGENT_DIR = options.store ?? options.profile;
    let cli = realpathSync(binary);
    let pi = await import(join(dirname(cli), '..', 'index.js'));
    let library = dirname(findPackageJSON('@earendil-works/pi-ai', cli));
    let { getSupportedThinkingLevels } = await import(join(library, 'dist/compat.js'));
    let profile = options.profile ?? pi.getAgentDir();
    modelRuntime = await pi.ModelRuntime.create({
        authPath: join(profile, 'auth.json'),
        modelsPath: join(profile, 'models.json')
    });
    let { provider, model, effort } = options;
    let url = options.explicitUrl ? process.env.AIHELPER_PROVIDER_URL : undefined;
    delete process.env.AIHELPER_PROVIDER_URL;
    if (options.explicitUrl && (!provider || !url)) throw new Error('Missing Pi endpoint.');
    if (options.explicitKey && provider) {
        await modelRuntime.setRuntimeApiKey(provider, process.env.AIHELPER_PROVIDER_KEY);
        delete process.env.AIHELPER_PROVIDER_KEY;
    }
    let cwd = process.cwd();
    let settingsManager = pi.SettingsManager.create(cwd, profile);
    if (catalog) {
        let failures;
        if (!url && process.env.PI_OFFLINE === undefined) {
            let refresh = await modelRuntime.refresh({
                providers: provider ? [provider] : undefined,
                signal: AbortSignal.timeout(15000)
            });
            if (refresh.aborted) throw new Error('Pi model discovery timed out.');
            failures = refresh.errors;
        }
        let models = await modelRuntime.getAvailable(provider ?? undefined);
        models = models.filter(item => !failures?.has(item.provider) && (!url || item.baseUrl === url));
        let selected =
            models.find(
                item =>
                    item.provider === settingsManager.getDefaultProvider() &&
                    item.id === settingsManager.getDefaultModel()
            ) ?? models[0];
        emit(
            models.map(item => {
                let efforts = item.reasoning
                    ? getSupportedThinkingLevels(item).map(level => (level === 'off' ? 'none' : level))
                    : [];
                return {
                    name: `${item.provider}/${item.id}`,
                    default: item === selected,
                    owned_by: item.provider,
                    context_length: item.contextWindow,
                    max_output_tokens: item.maxTokens,
                    supports_image_to_text: item.input.includes('image'),
                    supports_effort: efforts.length > 0,
                    efforts,
                    costs: {
                        input: item.cost.input / 1e6,
                        input_cached: item.cost.cacheRead / 1e6,
                        input_cache_write: item.cost.cacheWrite / 1e6,
                        output: item.cost.output / 1e6
                    }
                };
            })
        );
    } else {
        input = createInterface({ input: process.stdin, crlfDelay: Infinity });
        let lines = input[Symbol.asyncIterator]();
        let prompt = JSON.parse((await lines.next()).value);
        let selection = modelRuntime.getModel(provider, model);
        if (!selection) throw new Error('Unknown Pi provider or model.');
        if (url && url !== selection.baseUrl) {
            if (!options.explicitKey) throw new Error('Pi endpoint mismatch.');
            selection = { ...selection, baseUrl: url };
        }
        let pending = new Map();
        let controls = (async () => {
            for await (let line of lines) {
                let { text, stop, steering_id: id } = JSON.parse(line);
                if (stop) {
                    stopped = true;
                    await session?.abort();
                    continue;
                }
                if (stopped || !session?.isStreaming) {
                    if (id) emit({ type: 'steering_receipt', id, status: 'not_accepted' });
                    continue;
                }
                if (id) pending.set(id, text);
                let disposition = await session.steer(text).catch(() => undefined);
                if (disposition !== 'queued' && pending.delete(id)) {
                    emit({ type: 'steering_receipt', id, status: 'unconfirmed' });
                }
            }
        })();
        controls.catch(() => {
            stopped = true;
            return session?.abort();
        });
        let manager;
        if (options.session) {
            let found = (await pi.SessionManager.list(cwd)).find(item => item.id === options.session);
            if (!found) throw new Error('Pi session not found in this workspace.');
            manager = pi.SessionManager.open(found.path);
        } else {
            manager = options.resume ? pi.SessionManager.continueRecent(cwd) : pi.SessionManager.create(cwd);
        }
        let servers = Object.entries(options.servers).map(([name, server]) => {
            let headers = {};
            if (server.tokenVariable) {
                headers.Authorization = `Bearer ${process.env[server.tokenVariable]}`;
                delete process.env[server.tokenVariable];
            }
            if (!server.reuse) headers.Connection = 'close';
            return {
                name,
                scope: 'extension',
                source: script,
                config: { url: server.url, headers, exposure: 'direct', timeout: 300 }
            };
        });
        let resourceLoader = new pi.DefaultResourceLoader({
            cwd,
            settingsManager,
            agentDir: pi.getAgentDir(),
            systemPrompt: options.system ?? undefined,
            additionalSkillPaths: options.skills ? [options.skills] : [],
            noExtensions: options.isolated,
            noSkills: options.isolated,
            noContextFiles: options.isolated || !options.memory,
            noPromptTemplates: options.isolated,
            extensionFactories: servers.length
                ? [
                      pi.createMcpExtension({
                          loadConfig: () => ({ servers, errors: [] }),
                          startupWaitMs: 300000
                      })
                  ]
                : []
        });
        await resourceLoader.reload();
        if (stopped) throw new Error('Pi stopped.');
        ({ session } = await pi.createAgentSession({
            cwd,
            modelRuntime,
            settingsManager,
            resourceLoader,
            sessionManager: manager,
            model: selection,
            thinkingLevel: effort === 'none' ? 'off' : (effort ?? undefined)
        }));
        let sessionID = session.sessionId;
        let context = {
            type: 'native.context',
            harness: 'pi',
            session_id: sessionID,
            directory: cwd,
            profile_data_directory: pi.getAgentDir()
        };
        emit({ ...context, state: 'prepared' });
        await session.bindExtensions({});
        let deadline = Date.now() + Math.min(options.timeout, 300) * 1000;
        for (let [name, server] of Object.entries(options.servers)) {
            if (!server.required) continue;
            let prefix = `mcp__${name.replaceAll('-', '_')}__`;
            while (!session.getActiveToolNames().some(tool => tool.startsWith(prefix))) {
                if (stopped) throw new Error('Pi stopped.');
                if (Date.now() >= deadline) throw new Error('Required Pi MCP tools unavailable.');
                await delay(100);
            }
        }

        let images = [];
        let notes = [];
        for (let file of options.files) {
            let extension = extname(file).slice(1).toLowerCase();
            if (!['png', 'jpeg', 'jpg', 'gif', 'webp'].includes(extension) || !selection.input.includes('image')) {
                notes.push(file);
                continue;
            }
            images.push({
                type: 'image',
                data: readFileSync(file, 'base64'),
                mimeType: `image/${extension === 'jpg' ? 'jpeg' : extension}`
            });
        }
        let tools = new Map();
        let latest, promptID, promptMessage;
        let messageID;
        let started = new Map();
        let delivered = false;
        session.subscribe(event => {
            let { type, message, assistantMessageEvent: delta, toolCallId, toolName } = event;
            if (type === 'message_start' && message.role === 'user' && pending.size) {
                let content = Array.isArray(message.content)
                    ? message.content.map(part => part.text ?? '').join('')
                    : message.content;
                for (let [id, text] of pending) {
                    if (content !== text) continue;
                    pending.delete(id);
                    emit({ type: 'steering_receipt', id, status: 'accepted' });
                    break;
                }
            }
            if (type === 'message_end' && message.role === 'user') promptMessage ??= message;
            if (type === 'message_start' && message.role === 'assistant') {
                if (!delivered) {
                    if (promptMessage) {
                        promptID = manager.getBranch().findLast(entry => entry.message === promptMessage)?.id;
                    }
                    if (promptID) emit({ type: 'prompt_admitted', sessionID, promptID });
                    emit({ ...context, state: 'delivered', prompt_id: promptID });
                    delivered = true;
                }
                messageID = randomUUID();
                emit({ type: 'step_start', sessionID });
            }
            if (type === 'message_update' && delta) {
                let id = `${messageID}:${delta.contentIndex}`;
                if (delta.type.endsWith('_start')) started.set(id, Date.now());
                let time = { start: started.get(id) };
                if (delta.type.endsWith('_end')) time.end = Date.now();
                if (delta.type === 'text_delta' || delta.type === 'text_end') {
                    emit({ type: 'text', part: { id, text: delta.delta ?? '', time } });
                }
                if (delta.type === 'thinking_delta' || delta.type === 'thinking_end') {
                    emit({ type: 'reasoning', part: { id, text: delta.delta ?? delta.content, time } });
                }
            }
            if (type === 'tool_execution_start' || type === 'tool_execution_end') {
                let running = type === 'tool_execution_start';
                if (running) tools.set(toolCallId, event.args);
                let state = {
                    status: running ? 'running' : event.isError ? 'error' : 'completed',
                    input: tools.get(toolCallId),
                    output: event.result?.content
                };
                emit({ type: 'tool_use', part: { callID: toolCallId, tool: toolName, state } });
                if (!running) tools.delete(toolCallId);
            }
            if (type === 'message_end' && message.role === 'assistant') {
                latest = message;
                let usage = message.usage;
                emit({
                    type: 'step_finish',
                    part: {
                        tokens: {
                            input: usage.input,
                            output: usage.output,
                            cache: { read: usage.cacheRead, write: usage.cacheWrite }
                        },
                        cost: usage.cost.total,
                        reason: message.stopReason === 'toolUse' ? 'tool-calls' : message.stopReason
                    }
                });
            }
            if (type === 'auto_retry_start') {
                emit({
                    type: 'retry',
                    attempt: event.attempt,
                    nextRetryAt: Date.now() + event.delayMs,
                    error: { type: 'provider.retry', retryAfterMs: event.delayMs }
                });
            }
        });
        if (stopped) throw new Error('Pi stopped.');
        if (session.model?.provider !== provider || session.model?.id !== model) {
            throw new Error('Pi model mismatch.');
        }
        phase = 'inference';
        let text = notes.length ? `${prompt.text}\n\nAttached files: ${notes.join(', ')}` : prompt.text;
        try {
            await session.prompt(text, { images, expandPromptTemplates: false });
            await session.waitForIdle();
        } finally {
            input.close();
            await controls;
            for (let id of pending.keys()) emit({ type: 'steering_receipt', id, status: 'unconfirmed' });
            let branch = manager.getBranch();
            let boundary = branch.findIndex(entry => entry.id === promptID);
            if (boundary >= 0) {
                for (let entry of branch.slice(boundary + 1)) {
                    if (entry.message?.role === 'assistant') emit({ type: 'assistant_message', messageID: entry.id });
                }
            }
        }
        if (stopped || latest?.stopReason !== 'stop') {
            throw new Error(stopped ? 'Pi stopped.' : 'Pi did not confirm a completed response.');
        }
        emit({ ...context, state: 'settled', prompt_id: promptID, outcome: 'completed' });
        emit({ type: 'run_complete' });
    }
} catch (error) {
    if (!catalog)
        emit({
            type: 'error',
            phase,
            error: {
                type: stopped ? 'pi.stopped' : phase === 'startup' ? 'pi.startup' : 'provider.error',
                message: stopped
                    ? 'Pi stopped.'
                    : phase === 'startup'
                      ? 'Pi startup failed: check the SDK, model, session and MCP profile.'
                      : 'Pi did not confirm a completed response.',
                status: error.status,
                requestID: error.requestId
            }
        });
    process.exitCode = 1;
} finally {
    input?.close();
    if (input) process.stdin.pause();
    try {
        await session?.extensionRunner.emit({ type: 'session_shutdown', reason: 'quit' });
    } finally {
        session?.dispose();
        await modelRuntime?.dispose();
    }
}
