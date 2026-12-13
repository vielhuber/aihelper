[![build status](https://github.com/vielhuber/aihelper/actions/workflows/ci.yml/badge.svg)](https://github.com/vielhuber/aihelper/actions)
[![github tag](https://img.shields.io/github/v/tag/vielhuber/aihelper)](https://github.com/vielhuber/aihelper/tags)
[![code style](https://img.shields.io/badge/code_style-psr--12-ff69b4.svg)](https://www.php-fig.org/psr/psr-12/)
[![license](https://img.shields.io/github/license/vielhuber/aihelper)](https://github.com/vielhuber/aihelper/blob/main/LICENSE.md)
[![last commit](https://img.shields.io/github/last-commit/vielhuber/aihelper)](https://github.com/vielhuber/aihelper/commits)
[![php version support](https://img.shields.io/packagist/php-v/vielhuber/aihelper)](https://packagist.org/packages/vielhuber/aihelper)
[![packagist downloads](https://img.shields.io/packagist/dt/vielhuber/aihelper)](https://packagist.org/packages/vielhuber/aihelper)

# 🤖 aihelper 🤖

aihelper provides a single, consistent php interface for multiple ai providers. it supports chat and vision use cases, session-aware conversations, structured evaluations with typesafe, robust retry logic, logging, simple cost tracking, and optional model context protocol (mcp) integration — with a shared factory and result format.

## installation

```
composer require vielhuber/aihelper
```

## usage

```php
use vielhuber\aihelper\aihelper;

$ai = aihelper::create(
    provider: 'anthropic', // anthropic|google|openai|xai|deepseek|openrouter|cliproxyapi|elevenlabs|typesafe|nvidia|llamacpp|lmstudio|claudecode|codex|opencode|antigravity
    model: 'claude-opus-4-1', // claude-opus-4-1|gemini-2.5-pro|gpt-5|grok-4|deepseek-chat|qwen/qwen3-coder-next|...
    effort: null, // null|none|minimal|low|medium|high|xhigh|max|ultra — reasoning effort, ignored when the provider/model has no supported reasoning control
    temperature: 1.0, // controls the randomness of the text generated
    api_key: '**API Key**',
    log: 'output.log',
    max_tries: 1,
    timeout: 300, // maximum timeout (increase for long tasks)
    mcp_servers: [
        [
            'name' => 'example-mcp',
            'url' => 'https://modelcontextprotocol.io/mcp',
            'authorization_token' => '...',
            'allowed_tools' => ['tool_name_1', 'tool_name_2'], // optional: restrict to specific tools (null or omit = all tools allowed)
            'default_tool_arguments' => ['tool_name_1' => ['optional_argument' => 'default']],
            'forced_tool_arguments' => ['tool_name_1' => ['fixed_argument' => 'value']],
            'reuse_connection' => false // optional: cli harness only, send Connection: close so no idle socket survives a proxy that reaps them (costs one handshake per call)
        ]
    ],
    mcp_servers_call_type: 'remote', // remote = provider calls mcp servers directly, local = client-side tool loop via aihelper
    session_id: null, // submit session to continue a conversation (get with $ai->getSessionId())
    cli_session_id: null, // cli harness only: resume this exact native session (get with $ai->getCliSessionId())
    cli_resume_latest: true, // cli harness only: without cli_session_id, continue the newest session in cli_workdir instead of starting fresh
    cli_native_memory: true, // cli harness only: let the harness load and maintain its own automatic long-term memory
    cli_session_home: null, // cli harness only: persistent native history, configuration and skills for this session
    cli_auth_home: null, // cli harness only: persistent authentication profile shared by separate session homes
    history: null, // submit messages (get with $ai->getSessionContent()),
    system_prompt: null, // chat providers: cli harnesses receive a real system prompt, other chat providers prepend it to the session (same as writing it into `history` yourself or calling $ai->setSystemPrompt() later)
    stream: false,
    url: null, // overwrite connection url (e.g. for llamacpp/lmstudio)
    enable_thinking: null, // true|false|null — force reasoning/thinking on/off; null = provider default (see below)
    auto_compact: false // true = transparently compact the session when it approaches the model's context window
);

$ai->ask(prompt: 'Wer wurde 2018 Fußball-Weltmeister?');
// ['response' => 'Frankreich.', 'success' => true, 'costs' => 0.001]

$ai->ask(prompt: 'Was ist auf dem Bild zu sehen?', files: 'lorem.jpg');
// ['response' => 'Auf dem Bild ist eine Katze zu sehen.', 'success' => true, 'costs' => 0.001]

$ai->ask(prompt: 'Was wird in der Audiodatei gesagt?', files: 'lorem.mp3');
// ['response' => 'In der Aufnahme wird gesagt: "Hallo, wie geht es dir?"', 'success' => true, 'costs' => 0.001]

$ai->ask(prompt: 'Wie lautet das erste Wort in der PDF?', files: 'lorem.pdf');
// ['response' => 'Das erste Wort lautet "Lorem".', 'success' => true, 'costs' => 0.001]

$ai->ask(prompt: 'Fasse die folgenden Dokumente zusammen.', files: ['1.pdf', '2.jpg']);
// ['response' => '...', 'success' => true, 'costs' => 0.001]

$ai->ask(prompt: 'Was habe ich vorher gefragt?');
// ['response' => 'Du hast gefragt: "Wie lautet das erste Wort in der PDF?"', 'success' => true, 'costs' => 0.001]

$ai = aihelper::create(provider: 'openai', model: 'gpt-image-1', api_key: '**API Key**');

$ai->image(
    prompt: 'a red cat on a blue couch',  // text description of the desired image
    size: '1024x1024',                    // e.g. '512x512'|'1024x1024'|'1792x1024'
    n: 1,                                 // number of images to generate
    input_file: null,                     // path|url|base64 — switches to edit/variation mode
    output_file: null                     // path — when set, file is written and the path is returned instead base64
);
// ['response' => 'iVBORw0KGgo...', 'success' => true, 'costs' => 0.04]

$ai->image(prompt: 'a red cat on a blue couch', output_file: '/tmp/cat.png');
// ['response' => '/tmp/cat.png', 'success' => true, 'costs' => 0.04]

$ai->image(prompt: 'a red cat on a blue couch', n: 3, output_file: '/tmp/cat.png');
// ['response' => ['/tmp/cat-1.png', '/tmp/cat-2.png', '/tmp/cat-3.png'], 'success' => true, 'costs' => 0.12]

$ai->image(prompt: 'add a hat', input_file: 'cat.png'); // edit / variation

$ai = aihelper::create(provider: 'openai', model: 'gpt-4o-mini-tts', api_key: '**API Key**');

$ai->audio(
    prompt: 'Hallo, wie geht es dir?', // text to synthesize
    voice: 'alloy',                    // provider voice id (e.g. 'alloy'|'echo'|'nova')
    speed: null,                       // optional, e.g 1.2
    output_file: null                  // path — when set, file is written and the path is returned instead base64
);
// ['response' => 'SUQzBAA...', 'success' => true, 'costs' => 0.001]

$ai->audio(prompt: 'Hallo, wie geht es dir?', output_file: '/tmp/hi.mp3');
// ['response' => '/tmp/hi.mp3', 'success' => true, 'costs' => 0.001]

aihelper::getProviders() // gets overview of providers and models with costs and additional infos

aihelper::create(provider: '...', api_key: '...')->fetchModels() // get resolved model catalog

$ai->ping() // gets health, returns true|false

$ai->getSessionId() // get current session id

$ai->getSessionContent() // gets messages in chat history

// manually populate history
$ai = aihelper::create(...);
$ai->prependPromptToSession(prompt: '...', files: [...]);
$ai->appendPromptToSession(prompt: '...', files: [...]);

aihelper::getMcpOnlineStatus(
    url: 'https://modelcontextprotocol.io/mcp',
    authorization_token: '...'
);
// true|false

aihelper::getMcpMetaInfo(
    url: 'https://modelcontextprotocol.io/mcp',
    authorization_token: '...'
);
// ['name' => '...', 'online' => true, 'instructions' => '...', 'tools' => ['...']]

aihelper::callMcpTool(
    name: 'foo-123',
    args: ['foo' => 'bar'],
    url: 'https://modelcontextprotocol.io/mcp',
    authorization_token: '...'
);
// ['jsonrpc' => '2.0', 'id' => 123, 'result' => ['content' => [['type' => 'text', 'text' => '...']]]]
```

when `ARTIFICIAL_ANALYSIS_API_KEY` is set, model catalogs include Artificial Analysis benchmarks. complete benchmark datasets are cached for 24 hours in the system temporary directory, shared by PHP processes using the same API key and local user. a file lock prevents duplicate concurrent fetches. fetch failures keep the last successful dataset, or leave benchmark fields empty without interrupting normal model discovery. failed fetches wait five minutes before retrying; HTTP 429 respects `Retry-After` and `X-RateLimit-Reset` instead.

performance fields use `performance_v3` means rather than the deprecated medians: output speed is measured in tokens per second, first-token and first-answer-token latency in seconds. `artificial_analysis_response_time` stays `null` because the Free API has no equivalent v3 end-to-end metric. missing measurements stay `null`, not zero; the discontinued Coding and Agentic Index fields also stay `null`.

applications displaying benchmark data must visibly credit [Artificial Analysis](https://artificialanalysis.ai/), for example with a source link, as required by the [API documentation](https://artificialanalysis.ai/data-api/docs#attribution-and-licensing).

### typesafe / jev evaluations

[typesafe](https://docs.typesafe.ai/introduction) evaluates text or structured data with Jev instead of generating a chat response. use the existing factory and `evaluate(state:, questions:)`, without additional question classes:

```php
use vielhuber\aihelper\aihelper;

$ai = aihelper::create(provider: 'typesafe', model: 'jev-latest', api_key: $apiKey);

$ticket = [
    'message' => 'Meine Rechnung wurde doppelt abgebucht. Bitte sofort erstatten.',
    'order' => [
        'number' => 'A-104',
        'amount' => 49.9,
        'currency' => 'EUR'
    ]
];

$result = $ai->evaluate(
    state: $ticket,
    questions: [
        [
            'type' => 'choice',
            'key' => 'team',
            'instructions' => 'Welches Team ist zuständig?',
            'criteria' => [
                'support' => 'Technische Probleme',
                'sales' => 'Kaufberatung',
                'billing' => 'Rechnungen und Zahlungen'
            ]
        ],
        [
            'type' => 'score',
            'key' => 'urgency',
            'instructions' => 'Wie dringend ist die Anfrage?',
            'criteria' => [
                'Keine zeitliche Dringlichkeit',
                'Zeitnahe Bearbeitung erforderlich',
                'Sofortiges Handeln erforderlich'
            ]
        ],
        [
            'type' => 'noul',
            'key' => 'refund',
            'instructions' => 'Wird eine Rückerstattung verlangt?'
        ]
    ]
);

if (!$result['success']) {
    throw new RuntimeException($result['response'] ?? 'Evaluation aborted.');
}

$answers = $result['response'];
$team = $answers->team->choice;
$urgency = $answers->urgency->score;
$refund = $answers->refund->noul;
```

`questions` is a non-empty list. each entry has a `type` and a unique, non-empty string `key`. the adapter converts these keys to the native TypeSafe question IDs; the model does not see them. keep a single entry for one question, or mix any number of the three question types in one request. the response is always an object keyed by these IDs, even for one question. multiple questions are not a fourth primitive.

| type     | criteria                                                           | answer fields                                                                                              |
| -------- | ------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------- |
| `choice` | a map of option names to descriptions (up to 255 options)          | `choice`: string; `confidence`: float from 0 to 1; `probabilities`: object with every option's probability |
| `score`  | an ordered list of 2–10 level descriptions                         | `score`: float from 0 to the last level index; `confidence`, `probabilities`, `legend`                     |
| `noul`   | optional descriptions under the string keys `'true'` and `'false'` | `noul`: float from 0 to 1, the probability of yes, **not a boolean**                                       |

a three-level score ranges from 0 to 2 and can fall between levels. score `probabilities` and `legend` use zero-based level keys, accessible as `$answers->urgency->probabilities->{'0'}`. confidence is separate from the winning option's probability and does not guarantee correctness. no automatic thresholds, rounding or boolean conversion are applied.

`state` accepts a string or JSON-compatible PHP arrays/objects, including nested records and message lists. paths and URLs are only text, not attachments to fetch. convert images, audio, video and binary files to text or structured data first. instructions and individual criterion descriptions also support structured arrays/objects. instructions, choice descriptions and noul descriptions may be `null`; score level descriptions must not be `null`. the live API rejects null score levels with HTTP 422, matching the [HTTP reference](https://docs.typesafe.ai/api), despite the broader nullable `EntryType` claim in the [advanced documentation](https://docs.typesafe.ai/primitives/advanced). aihelper rejects these levels before sending a request. for a noul, optional criteria can be added as follows (use string keys, not PHP booleans):

```php
'criteria' => [
    'true' => 'An explicit request to return money.',
    'false' => 'A billing question without a refund request.'
]
```

the result retains `success`, `response` and `costs`, plus `aborted`. successful evaluations also expose `model` (the resolved version), `input_tokens`, `output_tokens` and `request_id` (when supplied by the server, otherwise `null`). numeric zero is a valid answer. `costs` is in USD and retains small amounts without rounding them to zero: the documented Jev 1.13 price is $0.042 per million input tokens; output tokens are free.

`model` defaults to `jev-latest`; `jev-preview` and the pinned `jev-1.13.0` are also available. `fetchModels()` merges authenticated discovery with the known catalog; `ping()` requires successful authenticated discovery, not just an offline fallback. pass `api_key` explicitly (for example from `TYPESAFE_API_KEY` loaded by the application). no new dependency is needed.

evaluations are stateless: repeated calls neither read nor update chat history. chat-only factory options such as history, system prompts, MCP, streaming, temperature, effort and auto-compaction are ignored for TypeSafe. `ask()` throws `BadMethodCallException`; `evaluate()` on other providers does the same. existing chat providers are unchanged.

invalid question shapes or non-positive `timeout` / `max_tries` values raise `InvalidArgumentException`; non-JSON-compatible data raises `JsonException`. HTTP, connection and malformed-response failures return `success => false` with an error string in `response`. cancellation through `abort_callback` returns `aborted => true` and `response => null`. TypeSafe defaults to three total attempts (`max_tries: 1` disables retries); only connection failures (including interrupted response bodies), HTTP 408/429 and 5xx are retried, with exponential backoff and `Retry-After` / `retry-after-ms` support. waits remain cancellable. `timeout` defaults to 300 seconds per HTTP request; a server-requested retry delay exceeding this timeout ends the call instead of retrying early. authentication and validation errors are not retried.

Jev's documented input limits are 64k tokens for the whole request and 32k for the state plus the longest question. English currently has the best accuracy; verify other languages against representative data. the provider does not estimate or truncate these inputs. see the [API contract](https://docs.typesafe.ai/api), [state formats](https://docs.typesafe.ai/concepts/state), [primitives](https://docs.typesafe.ai/primitives) and [current models/pricing](https://docs.typesafe.ai/models).

run the isolated provider contract tests without API credentials or paid requests:

```sh
./vendor/bin/phpunit --filter test__typesafe_
```

with a valid `TYPESAFE_API_KEY` in `.env`, the following live test makes seven paid evaluations: each primitive individually, mixed and structured questions, the maximum choice/score sizes, and all three model names. without the key, it is skipped:

```sh
./vendor/bin/phpunit --filter test__ai_typesafe
```

### cli harnesses

Codex defaults to `gpt-6.2-sol`. Select `gpt-6.3-astra` with Codex CLI 0.177.1 or later for vision and reasoning efforts through `ultra`. Previous models remain selectable. OpenAI API and CLIProxyAPI discovery include release metadata for Astra 6.3, Astra 6.2 and Sol 6.2: vision, tool support, supported API reasoning efforts and [standard token rates](https://developers.openai.com/api/docs/pricing).

the providers `claudecode`, `codex`, `opencode` and `antigravity` drive the locally installed cli agent instead of a chat completion endpoint. they own their system prompt, tools and history, so only the newest user turn is handed over. install and log them in once:

```
npm i -g @anthropic-ai/claude-code @openai/codex
curl -fsSL https://opencode.ai/v2/install | bash
curl -fsSL https://antigravity.google/cli/install.sh | bash
claude auth login
codex login --device-auth
opencode auth login --standalone
agy
```

a successful terminal event followed by exit code `0` may return `success: true` with `response: ''`, including when streaming. missing completion events, aborts and provider errors do not qualify; ordinary empty api responses remain errors and retain their retry behavior.

opencode requires the native v2 server/session API and the Node.js bridge for both single-prompt and steering runs. each invocation uses a private, authenticated loopback server without additional npm packages. the bridge is the native API client; it no longer starts a second noninteractive CLI runner. log in to OpenCode Go, Synthetic or OpenRouter in the native cli. for a dedicated OpenRouter profile:

```sh
XDG_DATA_HOME="$PROFILE/opencode/data" XDG_CONFIG_HOME="$PROFILE/opencode/config" opencode auth login openrouter --standalone
```

```php
$ai = aihelper::create(
    provider: 'opencode',
    model: 'openrouter/openai/gpt-6.2-sol',
    effort: 'xhigh',
    cli_auth_home: '/path/to/profile',
    cli_session_home: '/path/to/chat'
);
```

OpenRouter uses the active native key of the selected authentication profile (including keys migrated by the native CLI from a supported legacy `auth.json`). `OPENROUTER_API_KEY` is also supported for unprofiled local use; explicit profiles do not inherit ambient provider keys. for SSH, connect OpenRouter in the authorized profile on the execution host. isolated chats keep their session database separate. the direct API provider `openrouter` remains unchanged.

the profile catalog uses the native model listing and, for OpenRouter, its structured model snapshot on the same private leased server. discovery does not submit prompts; keep the auth directory separate from session/timer storage. Go and Synthetic retain their existing metadata and default selection. OpenRouter preserves the full model id, exposes the native `efforts`, `native_variants` and `effort_variants` (including confirmed `none`/`thinking` toggles via `none`/`high`) and the available tool/modality flags and token limits. base prices in `costs` are USD per token, including `input_cache_write`; missing rates are null and additional prices are in `cost_tiers` (`tier`, `costs`). actual billed costs come from native steps, not catalog estimates.

opencode cli commands launched from the running harness use that same private server. the bridge publishes its native service registration in a run-specific state directory and routes cli commands through the native `--server` flag, without exporting the private password to the tool shell. each aihelper server also holds a nonblocking `flock` lease in the data directory reported by `opencode debug paths data`; a competing aihelper run fails with `opencode.profile_busy` instead of starting another server or inheriting its tool context. the lease lasts for the native server process, not the client request. this requires util-linux `flock` with `--no-fork` on the execution host and has been verified on Linux. service lifecycle changes and standalone execution are not available through the run's cli binding; a missing server causes the command to fail rather than start a competing service. these mechanisms protect cooperating aihelper runs, not independently started OpenCode servers outside the harness environment.

opencode owns inference retries. aihelper never resubmits an accepted or unverified prompt. failures keep the existing response message and include structured `error` details and `partial_response` when available. errors may also include observed `native_input_ids`, `native_event_id`, `native_completion_id` and `native_message_id`; an unverified admission is not retry permission. `background_jobs` reports attached work separately from model output; verified jobs have their own deadline, including explicit background shell timeouts. a failed or confirmed cancelled job retains its own status, but does not fail a verified successful run if its native result was delivered before the successful completion. lost, timed-out or otherwise unconfirmed jobs still fail the run. the headless run keeps a configured, available named web search provider; otherwise native `websearch` is disabled for that run only.

`setInputCallback()` supplies follow-up text while any of the four harnesses is running; return `null` when no input is waiting. codex uses its app server, claude code its streaming input, opencode its native session steering API and antigravity its ACP server (agy 1.5 or newer).

for delivery tracking, return `['id' => $uuid, 'text' => $text]` and pass a second callback `function (string $id, string $status): void`. give each input a unique UUID and reserve it before returning it. the receipt is reported at most once: `accepted` means the native harness acknowledged the input, `not_accepted` means it was not submitted, and `unconfirmed` means it may have reached the harness. only `not_accepted` is safe to enqueue again automatically. if the caller or worker is interrupted, an outstanding reservation is unconfirmed. a receipt is not a reply or completion signal. string-returning callbacks remain supported without receipts.

ordinary new prompts use native `session.prompt` with `delivery: queue`, a single caller-generated native message id and native file attachments on the execution host. selecting a model or variant uses the native session model; selecting a session never changes its working location. a follow-up from `setInputCallback()` uses native `delivery: steer` after the initial prompt has been delivered. admission is not completion: the client subscribes before submitting, associates output with the observed native inbox delivery and assistant ids, and reconciles the stored message and idle records once before reporting success. text and reasoning deltas are streamed with stable part ids; tool results, usage and errors come from native events or the corresponding stored parts. if the stream is lost, it attempts one reattachment to the same server and reconciles stored output rather than resubmitting. v2.4.5's local server does not retain the full live event log; missing completion or missing ownership is an error, not a reason to replay. native model/agent selection is session-wide; if an already active session would require a model/agent change, the client rejects the change instead of altering the independent work.

when an observed native OpenCode automation prompt is delivered into the same execution as the caller's prompt, aihelper reports it as `native.input` and returns the observed inputs in the optional `native_inputs` array (also on failure). `scope: shared_turn` means the response is the output of the shared native execution, not a verified answer to either prompt in isolation. a queue item has its own admission/delivery identity, not necessarily its own execution or idle marker. a completed automatic reply before the caller's delivery is not streamed as the caller's answer. cancelled and merely queued items are not reported as delivered, and a different native session is not attached to the current response. new sessions use an explicit native id; when resuming the latest session without an explicit id, the bridge selects the latest non-archived root session for the native directory using the native API.

pending inputs are cancelled by their exact native inbox ids. a session interrupt is used only for an observed, non-shared active execution. when cancellation leaves earlier or shared native work active in that session, the bridge waits through the native session wait endpoint (bounded by the configured runtime limit) before releasing the private server; it does not pause automations. background jobs retain their own ids, owner sessions, deadlines and confirmed status; an unverified job or input cannot produce a successful result.

#### MCP and client context

normal requests retain the existing MCP and skills configuration, native tool execution, the existing native non-interactive permission policy (non-required asks in the verified foreground scope may be approved once; required or unbound requests are not granted), and native CLI binding. native remote HTTP and local stdio MCP servers remain supported by OpenCode. each ask uses a new private server with the current config and token environment, so it does not inherit a previous runtime's dynamic registrations or old connections. do not use dynamic MCP registration to keep a normal turn's credentials alive across turns. unsupported/global headless forms are cancelled and reported as structured `opencode.form_unanswerable` errors, with the native request identity and cancellation status when known. ordinary native questions are cancelled without inventing a user answer.

in streaming mode the client also emits `native_context` events with `type: native.context`, `harness: opencode`, `session_id`, `prompt_id`, native `directory`, canonical `profile_data_directory`, native `project_id` and `state` (`prepared`, `delivered`, `settled`, or `detached`). observed deliveries/settlements also carry `native_event_id`, `native_sequence` and, when present, `input_id` or native `outcome`. `prepared` identifies the resolved session, location and intended message before admission; it is not delivery. `detached` means the per-turn client no longer has live ownership; it is not proof of native completion. these are lifecycle observations, not permission grants. on stream loss the client releases the live context and does not renew it automatically.

OpenCode 2.4.5 attaches `params._meta["ai.opencode/sessionID"]` to native MCP tool calls, including regular calls over HTTP or stdio. it does not attach a per-input or per-execution authorization identity. a client that issues turn-specific MCP credentials must bind them to the actual selected native session and current allowed tool context, deny mismatched or unknown requests and revoke them on completion, stop, disconnect or worker restart. the same-session timer and prior/next native execution cannot be distinguished safely by session id alone; never grant independent autonomous MCP access using stale turn credentials or the lifecycle observations alone. native runtime MCP configuration is location-scoped, so the receiving consumer must enforce this gate before production use; a native target may otherwise see the same configured MCP server. the bridge adds no independent autonomous grants.

### independent opencode automation replies

#### history during a regular native server connection

ordinary local and SSH turns read separate prompt-automation destinations through the same authenticated native server that processes the foreground turn. the bridge reads the registry, verifies the owner, project, canonical location and actual destination session, and paginates its native messages before submission, on relevant destination events and before server shutdown. a reply can therefore be imported while the foreground turn is still running. the destination is not added to the foreground response or to its authorized tool sessions. the history path only performs GET requests and requires neither the SQLite CLI nor direct database access.

pass the last atomically persisted native history state from the same authorized owner and profile to the OpenCode instance before the next ordinary ask:

```php
$opencode->setOpenCodeAutomationHistoryState($savedHistoryState); // ?array; null for the first read
$result = $opencode->ask($prompt);
```

the public method `setOpenCodeAutomationHistoryState(?array $state): static` is optional. streaming consumers receive `native_automation_history` SSE events; the foreground result also contains the optional `native_automation_history` array of the same batches, including when the foreground request fails. each batch has `type: native.automation_history`, `harness: opencode`, `owner_session_id`, `project_id`, `directory`, `profile_data_directory`, `status: complete|partial|unavailable`, `state`, `turns` and `failed_target_session_ids`. a non-null `state` contains the same four scope fields, `automation_targets` (native `automation_id`, `target_session_id`, `status`, `run_count`, `registered`) and `cursors` (destination session id to last reconciled native completion message id, or null; an empty map may be serialized as an empty PHP array). a previously observed mapping can remain with `registered: false` if its definition has been deleted; this does not establish ownership for unobserved deletions. an unknown automation id whose foreign ownership cannot be independently verified leaves the destination cursor unchanged.

each recovered `native.automation_turn` has `owner_session_id`, actual destination `session_id`, `parent_session_id`, first native input `id`, `harness: opencode`, `source: automation`, `scope: independent_reply`, `inputs` (native `id`, `automation_id`, `automation_name`, `automation_run`, `due_at`, `delivered_at`, `text`), `assistant_message_ids`, `response`, `completion_id`, `completed_at`, `status`, `execution_outcome` and `error`. timestamps are native Unix milliseconds. confirmed idle records identify an execution outcome; a completed reply before a subsequent user input may instead have `status: reply_completed` and `execution_outcome: null`. responses with mixed/unproven input ownership or no verified boundary are not projected. neither the target's parent relation nor its response text establishes automation ownership.

the cursor is a native message identity, not a SQL sequence. opaque server page cursors are used internally to locate that boundary. a `partial` batch retains the previous cursor of any failed destination; an `unavailable` batch has null state and must not replace the last saved state. a successful scan may have no new turns. persist non-null state together with the accepted records atomically; deduplicate streaming and final batches by the authorized host/profile, owner, destination, input and completion identities. use only state previously observed and persisted by the trusted consumer under the same currently authorized SSH route and native scope, never state supplied by the model or another chat. the bridge does not persist state on behalf of the consumer.

if output is lost, pass the last committed state to the next actually authorized regular turn: history is recovered from stored native API records without repeating the old inference. once the ordinary server has stopped, no GET is possible; this contract does not start a server solely for history, retain a long-lived service, or enable remote idle execution. do not call the legacy offline reader as a prerequisite or fallback for regular SSH imports. autonomous MCP and shell permissions remain unchanged and require independent verified authorization.

#### legacy offline history

for an isolated OpenCode v2 profile, including the dedicated tool-free prompt runtime, a client can also recover native automation replies without calling `ask()`, starting another OpenCode server or replaying a prompt using the existing offline read-only contract:

```php
$history = aihelper::getOpenCodeAutomationTurns(
    cli_session_home: $profile,
    session_id: $nativeSessionId,
    after_sequence: $savedCursor
);
```

pass the exact profile and native session id; start with cursor `0` and subsequently pass only the returned `cursor`. an optional `cli_workdir` also binds local reads to the selected native directory. empty profile/session arguments or negative cursors throw an invalid-argument exception. the read-only SQLite snapshot returns `null` for unavailable history, missing session or a cursor that is not a confirmed native boundary (do not advance the saved cursor). otherwise it returns `session_id`, `parent_session_id`, `child_session_ids` (direct children), `automation_targets` and `turns`. query children separately if needed; their replies never become the parent's reply.

the same reader works over SSH for a caller-authorized remote profile:

```php
$history = aihelper::getOpenCodeAutomationTurns(
    cli_session_home: $remoteProfile,
    session_id: $nativeSessionId,
    after_sequence: $savedCursor,
    cli_workdir: $nativeDirectory,
    cli_ssh_host: $host,
    cli_ssh_user: $user,
    cli_ssh_port: $port,
    cli_ssh_key: $privateKeyFile,
    cli_ssh_known_hosts: $verifiedKnownHostsFile
);
```

when the remote harness uses its native default XDG/HOME storage instead of a configured `cli_session_home`, pass `null` for the now-nullable `cli_session_home` and the exact canonical `profile_data_directory` observed in its authorized `native_context` event:

```php
$history = aihelper::getOpenCodeAutomationTurns(
    cli_session_home: null,
    session_id: $nativeSessionId,
    after_sequence: $savedCursor,
    cli_workdir: $nativeDirectory,
    cli_ssh_host: $host,
    cli_ssh_user: $user,
    cli_ssh_port: $port,
    cli_ssh_key: $privateKeyFile,
    cli_ssh_known_hosts: $verifiedKnownHostsFile,
    profile_data_directory: $nativeProfileDataDirectory
);
```

the trailing optional `?string $profile_data_directory = null` parameter also supports local reads with an explicit canonical native working directory. it identifies the native `opencode` directory containing `opencode.db`, not a database filename or a guessed HOME/XDG path. if both profile arguments are set, the derived profile data directory must match exactly. the trusted consumer supplies its currently authorized SSH route and exact observed profile/directory, not values selected by the model. retain the native `prepared` location and confirm the data directory against the authorized profile when one is configured. remote paths must be absolute and canonical; the remote host must supply `sqlite3` with JSON support and `realpath`. the separate read-only query uses strict host-key verification (the optional known-hosts file must already contain the independently verified key, otherwise OpenSSH's trusted default files are used), no multiplexed turn socket, reverse/agent forwarding, remote MCP context, database copy or inference. authentication failure, symlink/profile/location mismatch, unsupported schema or unverified cursor returns `null`. key cursor state by authorized host, canonical native data directory, native location, session and input identity. only query explicitly authorized sessions and their observed automation targets; a shared directory or native session alone cannot grant access.

`automation_targets` lists actual OpenCode prompt automations created by the queried session whose stored native destination (`action.to.session`) is another existing session in the automation's project. entries contain `automation_id`, `target_session_id`, native `status` and `run_count` (admission state, not reply completion); `null` means the registry cannot be read and `[]` means no matching targets. this includes paused and completed automations so their recorded replies remain discoverable. a client can subscribe to the exact target session using the same history API and a separate cursor, and associate replies using the recorded automation IDs, not the prompt text or the target's parent relation. retain observed associations if a timer is later deleted; its missing current definition cannot establish new ownership. targets with multiple automation owners must not be presented as exclusive replies of one owner unless all input identities establish that ownership. no timers, sessions or permissions are created or changed by this reader; a separate native destination is not a separate security context. do not authorize autonomous MCP requests from a target mapping alone: the current native execution and permitted client tool context must be established, otherwise the client must deny the call.

each `native.automation_turn` contains `harness: opencode`, `source: automation`, `scope: independent_reply`, the native first input message `id`, `session_id`, `parent_session_id`, `sequence`, `inputs` (native message id, sequence, automation id/name/run, due and delivery times and text), `assistant_message_ids`, `response`, `completion_id`, `completed_at`, `status`, `execution_outcome` and `error`. time fields are native Unix milliseconds. an idle boundary records the native execution outcome (`succeeded`, `failed`, `interrupted`). a completed model reply followed by a later user input before an idle boundary has `status: reply_completed` and `execution_outcome: null`: it does not claim independent execution success. mixed ordinary-user, synthetic-input or direct-shell groups are not reported as independent automation replies.

persist the cursor atomically with the recovered records, keyed by profile, session and native input id. use `native_inputs` and the optional foreground result's `native_turn` (`session_id`, `prompt_id`, `assistant_message_ids`) to avoid duplicating already recorded shared inputs or assistant messages. poll after persisting the foreground result; do not advance the autonomous cursor across an unfinished foreground turn. a recovered group can contain multiple native timer inputs; do not invent an individual reply for each. steering completion requires the native idle outcome and the corresponding recorded assistant replies to have been reconciled by the client; unverified completions fail without resubmitting the native message. attached background job records additionally identify their native owner session, child session or shell when known.

the history reader does not keep a runtime alive. OpenCode v2.4.5 schedules automations only while a native server is running; stopping an ordinary per-turn server can defer timers until the next server start. aihelper does not start a resident runtime for ordinary MCP-enabled profiles.

#### dedicated prompt-only idle runtime

for independently authorized text-only one-shot prompts, an owning client worker can opt into the separate native lifecycle on Linux with OpenCode v2.4.5 or v2.4.6 (OpenRouter requires v2.4.6):

```php
$result = aihelper::runOpenCodePromptAutomations(
    cli_session_home: $newPrivateProfile,
    model: 'opencode-go/kimi-k3',
    api_key: $explicitInferenceKey,
    automations: [
        ['name' => 'Reminder', 'prompt' => $approvedText, 'at' => $approvedIsoDateTime]
    ],
    timeout: 3600,
    on_event: $persistNativeRuntimeEvent
);
```

this is a blocking ownership operation for a separate worker, not an `ask()` invocation. the consumer explicitly approves the text, model/inference-only credential, one-shot times with offsets, and lifetime (1–86400 seconds); it must choose an unused absolute profile path below an existing canonical private parent. supported model selections are `opencode-go/<model>`, `synthetic/<model>` and `openrouter/<publisher>/<model>` if the native model catalog confirms the configuration, or `openai-compatible/<model>` with an explicitly trusted `inference_endpoint` (HTTPS, or loopback HTTP for isolated local inference). no arbitrary native config, MCP servers, shell/code/event/recurring automation actions, skills, attachments, existing profiles or remote runtime arguments are accepted. timers are created and delivered only through the native OpenCode automation API; the adapter never submits a foreground prompt or runs a separate scheduler.

the runtime uses a new native data/config/home/cache/state/work directory, an allowlisted environment with only the explicit inference credential, no project or inherited skills/config, and no system OpenCode config (its presence is rejected). the native server has its own authenticated private loopback endpoint and the established exclusive OS lease. before provisioning, the runtime verifies native version, location, effective model tool capability, deny permissions, loaded config, native MCP catalog and built-in plugin provenance. session permissions deny every tool, and no permission/form is granted. unexpected tool activity or uncertain completion fails closed. the dedicated profile is marked so normal `ask()` cannot later reuse it. the boundary assumes a trusted local OS account and installed binary, not isolation from an adversarial process that controls that same account.

`on_event` receives `type: native.prompt_runtime`, `state: prepared|scheduled|settled|finished`, profile, `owner_session_id`, and an `automations` list containing native `target_session_id`, name, the confirmed `automation_id` when scheduled, and native `outcome`, `input_id` and `completion_id` when settled. persist observed identities immediately (not the inference credential). `finished` is also the return value and carries `status: completed|failed` and `reason`; success requires each admitted timer's native execution outcome and stored target history. read each target with `getOpenCodeAutomationTurns(cli_session_home: ..., session_id: ..., cli_workdir: $profile . '/work')` and its own cursor, including after the owner worker has ended. terminating the owner closes the control channel and native process; the deadline bounds the runtime and the lease is released on shutdown. the worker must not be the original chat's request worker. this API deliberately does not reopen an existing dedicated profile or recreate ambiguous/pending timers after a crash; persisted history remains readable for reconciliation, and unfinished work is not automatically replayed. an existing ordinary profile (even one with deny rules) is never converted: native shell automations can retain prior approvals. recurring/unbounded work and remote idle execution remain disabled.

in particular, a persistent server must not reuse per-turn MCP URLs, credentials, permissions or SSH reverse tunnels. v2.4.5's MCP call metadata supplies a session id but no automation, execution or caller-message id, and timer delivery has no synchronous client authorization handshake before tool execution. a client needs a trusted runtime-scoped gateway that binds tool calls to a verified current native execution (or denies them until that binding exists); without it, keeping a turn-configured server alive is not safe. the per-turn lifecycle remains unchanged locally and over SSH. the native API client also cancels session forms and handles permissions according to the existing headless policy; MCP elicitations are location-scoped global forms without session ownership. there is no safe deferred client reply contract for these requests through the current adapter, so unanswerable requests remain fail-closed rather than automatically approved. other harnesses retain their native behavior.

claude code's tracked background tasks may remain active after a successful turn. aihelper waits for their
completion notifications and subsequent replies instead of treating their lack of stdout as inactivity.
each task has an absolute runtime limit: `timeout` seconds, or the longer explicit bash `timeout` (milliseconds).
progress does not extend that limit. reaching it terminates the harness and emits a separate background warning;
a completed reply stays successful, while an unfinished reply still fails. a completed harness without pending
tasks is closed after a 20-second exit grace period. streamed harnesses send SSE keepalive comments once a second
so consumers can persist pending text even when no further model event arrives; keepalives do not reset inactivity.

by default every turn continues the newest thread of `cli_workdir` and opens a new one only when that directory has none yet.
set `cli_resume_latest: false` for an explicitly fresh thread, then persist `$ai->getCliSessionId()` and pass it as
`cli_session_id` on later calls to resume that exact native thread. an explicit `cli_session_id` always takes precedence.
codex keeps injected config and skills isolated per aihelper session while storing its threads in the native
`~/.codex` state. to include threads originally started by aihelper's non-interactive `codex exec`, resume from
an interactive terminal with `codex resume --last --include-non-interactive`.
antigravity has no option for its configuration directory, so every run gets its own home (the session home, or
`~/.gemini/aihelper/<session>`) that shares the login, `~/.ssh` and `~/.gitconfig` of the account. the system prompt
becomes the global rule file there, which the cli caps at 24 kb. its models are base models whose
`effort` becomes `--effort`; a level the model lacks takes the next lower one. resume such a conversation by hand with
`HOME=<that home> agy --conversation <id>`.

pass `cli_session_home` to keep one harness session's native history, configuration and skills in a dedicated
persistent directory. pass `cli_auth_home` separately to share one authenticated subscription across multiple
session homes without sharing their histories or configuration. both options work for claude code, codex,
opencode and antigravity and can also be changed before the first request with `setCliStorage()`.

set `cli_native_memory: false` when the caller supplies its own long-term memory. claude code then disables auto
memory while retaining `CLAUDE.md`, plugins and skills; codex neither generates nor loads its native memories.
opencode currently has no equivalent automatic semantic memory layer, so the option does not alter its sessions
or instruction files.

set `cli_ssh_host` to run the agent on another machine instead of locally — the working directory, the login and the threads are then that machine's:

```php
$ai = aihelper::create(
    provider: 'claudecode',
    system_prompt: 'Du bist ein Assistent für Tabellen und Tickets.',
    cli_workdir: '/var/www/project', // optional, defaults to a throwaway directory per session
    cli_ssh_host: 'host.docker.internal', // optional, runs locally when omitted
    cli_ssh_user: 'root', // optional
    cli_ssh_port: 22, // optional
    cli_ssh_key: '/root/.ssh/id_ed25519', // optional
    cli_ssh_reverse_tunnel: '40123:127.0.0.1:8000', // optional: -R forward opened for the agent run only, e.g. to reach a local mcp without a public address
    cli_skills: [
        'excel' =>
            "---\nname: excel\ndescription: create and read xlsx files. use for tables and grades.\n---\n\nuse the excel_create_file tool ...",
        'jira' =>
            "---\nname: jira\ndescription: read jira issues via jql. use for tickets, sprints, backlogs.\n---\n\n..."
    ]
);
// get cli usage limits for claude code, codex, opencode and antigravity
$ai->getCliUsageLimits();
// [
//     ['type' => '5-hour', 'scope' => null, 'percent used' => 20, 'resets_at' => '2026-06-29T17:59:00+02:00'],
//     ['type' => 'weekly', 'scope' => null, 'percent used' => 10, 'resets_at' => '2026-07-06T03:03:00+02:00'],
//     ['type' => 'weekly', 'scope' => 'Fable', 'percent used' => 93, 'resets_at' => '2026-07-06T03:03:00+02:00']
// ]

// list quotas for the active OpenCode Go and Synthetic keys in this profile
$opencode = aihelper::create(provider: 'opencode', cli_auth_home: '/path/to/profile');
$opencode->getCliUsageLimits();
// [
//     ['provider' => 'opencode-go', 'type' => '5-hour', 'scope' => null, 'percent used' => 20, ...],
//     ['provider' => 'synthetic', 'type' => 'weekly', 'scope' => null, 'percent used' => 21.47, 'regenerates' => true, ...]
// ]

// get manually redeemable codex reset credits
$ai->getCliUsageResetCredits();
// ['available_count' => 1, 'credits' => [['title' => 'Full reset', 'expires_at' => '...']]]

// redeem the next available codex reset credit
$ai->triggerCliUsageReset();
// ['success' => true, 'status' => 'reset', 'windows_reset' => 2]

// get all requests from a local clis
aihelper::getCliApiRequests(
    limit: 100, // null: all
    date_from: '2026-07-01 00:00:00', // null: all
    date_until: '2026-07-31 23:59:59', // null: all
    include_body: false,
    group_by: false // true = collapse per project
);

// delete request logs only
aihelper::purgeCliApiRequestLogs(
    date_from: null, // null: all
    date_until: null // null: all
);
```

aihelper uses the weekly credit balance from the [Synthetic quota response](https://dev.synthetic.new/docs/synthetic/quotas) when available. `regenerates: true` indicates that `resets_at` is the next incremental credit refill. accounts with the legacy request allowance return a `subscription` window with `requests` and `limit_requests`. missing quotas are omitted. failures are logged when logging is configured. if no quota can be returned and an authenticated request failed, the method throws that error.

OpenRouter is pay as you go and does not add quota rows to `getCliUsageLimits()`; Go and Synthetic quotas are unchanged. native OpenRouter request records in `getCliApiRequests()` use `source: opencode`, the full `model: openrouter/<publisher>/<model>`, `native_provider: openrouter` and `native_model_id` (the upstream id). usage and costs are taken from native records; grouping keeps OpenRouter models separate from other providers.

`getCliUsageLimits()` renews expired native Codex, Claude Code and Antigravity OAuth credentials through the installed CLI before querying usage. No prompt is sent, no model response is generated, and no chat session is persisted. The CLI keeps ownership of token rotation and credential storage. A missing or revoked refresh token still requires signing in again; existing cached usage remains available on failure.

### streaming

aihelper streams model output as server-sent events (sse). see [/tests/stream/index.html](tests/stream/index.html) for an example.

```php
$ai = aihelper::create(
    /* ... */
    stream: true
    /* ... */
);

$result = $ai->ask('Wer wurde 2018 Fußball-Weltmeister?');
/* ... */
// echoes stream
/* ... */
// $result = ['response' => 'Frankreich.', 'success' => true, 'costs' => 0.001]
```

assistant text, native reasoning and activities use provider-independent json objects for apis, claude code, codex and opencode. text retains the existing unnamed sse messages and `choices[0].delta.content` field; it is not emitted twice:

```text
data: {"type":"text.delta","id":"text-a1","delta":"I will inspect the files.","phase":"commentary","choices":[{"delta":{"content":"I will inspect the files."}}],"seq":1}

event: reasoning
data: {"type":"reasoning.delta","id":"reasoning-a1","delta":"Checking dependencies...","seq":2}

event: reasoning
data: {"type":"activity.upsert","id":"tool-1","kind":"tool","label":"Read README.md","status":"running","detail":{"path":"README.md"},"captures_content":true,"seq":3}

event: reasoning
data: {"type":"activity.upsert","id":"tool-1","kind":"tool","label":"Read README.md","status":"completed","detail":{"output":"..."},"captures_content":true,"seq":4}

data: {"type":"text.delta","id":"text-a2","delta":"Implemented.","phase":null,"choices":[{"delta":{"content":"Implemented."}}],"seq":5}

data: {"type":"text.phase","id":"text-a2","phase":"final_answer","seq":6}

event: native_input
data: {"type":"native.input","id":"msg_timer","harness":"opencode","source":"automation","session_id":"ses_a","automation_id":"aut_a","automation_name":"Check status","text":"Check the status.","scope":"shared_turn","delivered_at":1790000000000,"native_event_id":"evt_a","seq":7}
```

- for `text.delta` and `reasoning.delta`, append `delta` to the block identified by `id`. render assistant text, including progress messages, visibly in the conversation; only reasoning and activities belong in collapsible details. subsequent tools must not move text into reasoning. read either `delta` or the compatibility field `choices[0].delta.content`, never both.
- for `reasoning.completed` (opencode), upsert a finished block by `id` using `preview`, `truncated` and native `time.start`/`time.end` (Unix milliseconds). do not append it as a live delta or count it against live-stream limits.
- for `native.input`, render a distinct native input with its provenance, not assistant text or a caller-submitted prompt. `id` is the native user message ID, `delivered_at` the native delivery timestamp (Unix milliseconds), and `seq` the observed stream order; delivery and assistant output arrive from separate native streams. `automation_name` is optional. the same input objects without `seq` appear in `native_inputs` in the result; do not display them twice. preserve the actual run success or error and label shared-turn output neutrally.
- text `phase` is `commentary`, `final_answer` or `null` (unknown). codex and the responses api preserve explicit phases. `text.phase` updates metadata on an existing block without appending text. claude code and opencode do not provide this phase; aihelper does not guess it from tool calls, wording or a completed text block. a failed or interrupted run does not turn partial text into a final answer.
- for `activity.upsert`, insert the block once and update it in place. `detail` is its current snapshot: an object, array, string or `null`. activity `kind`: `tool`, `plan`, `task`, `status`, `usage`, `warning`, `error` or `diagnostic` (stderr). `status`: `running`, `completed` or `error`. `captures_content` remains for compatibility with older consumers; new consumers must not use it to reclassify assistant text.
- `id` identifies a display block; `seq` orders events within one `ask()`, not schema versions. scope both to the current response. unchanged snapshots and internal token telemetry are omitted; progress updates and errors remain visible.
- events are flushed immediately. codex app-server streams text deltas without repeating completed items; opencode enables `--thinking` and retains its native completed-block granularity. activity details redact secrets and binary data and mark shortened strings or collections. native reasoning and the complete tool history in `getSessionContent()` are not shortened. display ids and phase updates do not add unsupported fields to the harness conversation history.

this replaces the previous formatted transcript (`kind: transcript`, `boundary`, display text in `delta`); consumers must handle the new event types. session notifications remain unchanged. harnesses send `[DONE]` once, after the complete `ask()` including goal continuations and exit events, not after individual native turns. `[DONE]` marks the end of delivery, not successful execution; errors and the request result remain authoritative.

if streaming stutters on apache2 with php-fpm, disable gzip for the streaming route and configure fastcgi to forward packets without buffering:

**before**

```conf
<VirtualHost ...>
  ...
  <FilesMatch \.php$>
    SetHandler "proxy:unix:/var/run/php/php8.5-fpm.sock|fcgi://localhost/"
  </FilesMatch>
  ...
</VirtualHost>
```

**after**

```conf
<VirtualHost ...>
  ...
  <Proxy "fcgi://localhost-stream/" enablereuse=on flushpackets=on>
  </Proxy>
  <FilesMatch \.php$>
    <If "%{HTTP:Accept} -strmatch '*text/event-stream*'">
      SetHandler "proxy:unix:/var/run/php/php8.5-fpm.sock|fcgi://localhost-stream/"
      SetEnv no-gzip 1
      RequestHeader unset Accept-Encoding
    </If>
    <Else>
      SetHandler "proxy:unix:/var/run/php/php8.5-fpm.sock|fcgi://localhost/"
    </Else>
  </FilesMatch>
  ...
</VirtualHost>
```

### aborting a request

pass an `abort_callback` to stop a request that is already running. it is asked between chunks, so keep it cheap — a file check or a flag, never a database round trip. hand it over on `create()` or later with `setAbortCallback()`, which also accepts `null` to clear it again.

```php
$ai = aihelper::create(
    /* ... */
    abort_callback: fn(): bool => is_file('/tmp/cancel-' . $id)
);

$result = $ai->ask('Wer wurde 2018 Fußball-Weltmeister?');
// $result = ['response' => null, 'success' => false, 'costs' => 0.0, 'aborted' => true]
```

with a chat completion endpoint the http stream is cancelled mid-transfer. a cli harness receives `SIGINT` first so it can close its append-only session file the way ctrl+c would, and is terminated on the local and the remote side only afterwards; the interrupted turn stays in the native thread and is resumed by the next call. check `$result['aborted']` to tell a stop apart from a failure — a stopped request has no answer, but nothing went wrong, and it is never retried. a callback that throws counts as
"keep going", so an unreachable cancel signal cannot kill a healthy request.
