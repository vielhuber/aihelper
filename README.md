[![build status](https://github.com/vielhuber/aihelper/actions/workflows/ci.yml/badge.svg)](https://github.com/vielhuber/aihelper/actions)
[![github tag](https://img.shields.io/github/v/tag/vielhuber/aihelper)](https://github.com/vielhuber/aihelper/tags)
[![code style](https://img.shields.io/badge/code_style-psr--12-ff69b4.svg)](https://www.php-fig.org/psr/psr-12/)
[![license](https://img.shields.io/github/license/vielhuber/aihelper)](https://github.com/vielhuber/aihelper/blob/main/LICENSE.md)
[![last commit](https://img.shields.io/github/last-commit/vielhuber/aihelper)](https://github.com/vielhuber/aihelper/commits)
[![php version support](https://img.shields.io/packagist/php-v/vielhuber/aihelper)](https://packagist.org/packages/vielhuber/aihelper)
[![packagist downloads](https://img.shields.io/packagist/dt/vielhuber/aihelper)](https://packagist.org/packages/vielhuber/aihelper)

# 🤖 aihelper 🤖

aihelper provides one php interface for ai providers and native agents.

## installation

```
composer require vielhuber/aihelper
```

## usage

```php
use vielhuber\aihelper\aihelper;

$ai = aihelper::create(
    harness: null, // null|claudecode|codex|opencode|antigravity|pi|hermes
    provider: 'anthropic', // anthropic|google|openai|xai|deepseek|openrouter|cliproxyapi|elevenlabs|typesafe|nvidia|llamacpp|lmstudio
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

$ai = aihelper::create(harness: null, provider: 'openai', model: 'gpt-image-1', api_key: '**API Key**');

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

$ai = aihelper::create(harness: null, provider: 'openai', model: 'gpt-4o-mini-tts', api_key: '**API Key**');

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

aihelper::create(harness: null, provider: 'openai', model: null, api_key: $apiKey)->fetchModels(); // get resolved model catalog

$ai->ping() // gets health, returns true|false

$ai->getSessionId() // get current session id

$ai->getSessionContent() // gets messages in chat history

// manually populate history
$ai = aihelper::create(harness: null, provider: 'openai', model: 'gpt-5', api_key: $apiKey);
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

set `ARTIFICIAL_ANALYSIS_API_KEY` to include benchmarks. credit [artificial analysis](https://artificialanalysis.ai/) when displaying them.

### typesafe / jev evaluations

use [typesafe](https://docs.typesafe.ai/introduction) with `evaluate()` instead of `ask()`. each question needs a unique key.

```php
use vielhuber\aihelper\aihelper;

$ai = aihelper::create(harness: null, provider: 'typesafe', model: 'jev-latest', api_key: $apiKey);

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

scores start at zero. a `noul` is a probability, not a boolean. optional criteria:

```php
'criteria' => [
    'true' => 'An explicit request to return money.',
    'false' => 'A billing question without a refund request.'
]
```

offline tests:

```sh
./vendor/bin/phpunit --filter test__typesafe_
```

paid live tests (require `TYPESAFE_API_KEY`):

```sh
./vendor/bin/phpunit --filter test__ai_typesafe
```

### cli harnesses

install and authenticate the agent on the execution host.

```
npm i -g @anthropic-ai/claude-code @openai/codex
curl -fsSL https://opencode.ai/v2/install | bash
curl -fsSL https://antigravity.google/cli/install.sh | bash
claude auth login
codex login --device-auth
opencode auth login --standalone
agy
```

[pi](https://github.com/earendil-works/pi/blob/main/packages/coding-agent/docs/sdk.md) requires the npm cli with sdk support. [hermes agent](https://github.com/NousResearch/hermes-agent) uses its python environment.

```php
$antigravity = aihelper::create(harness: 'antigravity', provider: 'google', model: null);
$pi = aihelper::create(harness: 'pi', provider: 'openrouter', model: 'openai/gpt-5');
$hermes = aihelper::create(harness: 'hermes', provider: 'openrouter', model: 'openai/gpt-5');
```

opencode v2 requires node.js. sign in to `opencode-go`, `synthetic` or `openrouter`. for a dedicated openrouter profile:

```sh
XDG_DATA_HOME="$PROFILE/opencode/data" XDG_CONFIG_HOME="$PROFILE/opencode/config" opencode auth login openrouter --standalone
```

```php
$opencode = aihelper::create(
    harness: 'opencode',
    provider: 'openrouter',
    model: 'openai/gpt-6.2-sol',
    effort: 'xhigh',
    cli_auth_home: '/path/to/profile',
    cli_session_home: '/path/to/chat'
);
```

never replay a prompt after uncertain delivery. of the `setInputCallback()` receipts, only `not_accepted` is safe to retry.

### opencode automations

restore the last saved state for the same owner and profile:

```php
$opencode->setOpenCodeAutomationHistoryState($savedHistoryState); // ?array; null for the first read
$result = $opencode->ask($prompt);
```

save `native_automation_history` turns and state together. keep automation replies separate from foreground output.

for offline history, start at zero and save the returned cursor. never advance on `null`:

```php
$history = aihelper::getOpenCodeAutomationTurns(
    cli_session_home: $profile,
    session_id: $nativeSessionId,
    after_sequence: $savedCursor
);
```

remote reads require a verified host, `sqlite3` and `realpath`:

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

for default storage, use the authorized `native_context` directory:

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

timers require a running server. for approved one-shot text prompts only, use a separate linux worker and an unused private profile without tools:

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

### sessions and ssh

agents resume the latest workspace session by default. set `cli_resume_latest: false` to start fresh. to resume a specific session, pass the id returned by `getCliSessionId()` as `cli_session_id`. use `cli_session_home` for state and `cli_auth_home` for shared credentials.

```php
$ai = aihelper::create(
    harness: 'claudecode',
    provider: 'anthropic',
    model: null,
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

// list quotas for the active opencode go and synthetic keys in this profile
$opencode = aihelper::create(harness: 'opencode', provider: 'opencode-go', model: null, cli_auth_home: '/path/to/profile');
$opencode->getCliUsageLimits();
// [
//     ['provider' => 'opencode-go', 'type' => '5-hour', 'scope' => null, 'percent used' => 20, ...],
//     ['provider' => 'synthetic', 'type' => 'weekly', 'scope' => null, 'percent used' => 21.47, 'regenerates' => true, ...]
// ]

// get manually redeemable codex reset credits
$codex = aihelper::create(harness: 'codex', provider: 'openai', model: null);
$codex->getCliUsageResetCredits();
// ['available_count' => 1, 'credits' => [['title' => 'Full reset', 'expires_at' => '...']]]

// redeem the next available codex reset credit
$codex->triggerCliUsageReset();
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

### streaming

set `stream: true` for [server-sent events](tests/stream/index.html).

```php
$ai = aihelper::create(
    harness: null,
    provider: 'openai',
    model: 'gpt-5',
    api_key: $apiKey,
    stream: true
);

$result = $ai->ask('Wer wurde 2018 Fußball-Weltmeister?');
/* ... */
// echoes stream
/* ... */
// $result = ['response' => 'Frankreich.', 'success' => true, 'costs' => 0.001]
```

append deltas by `id`. update activities and completed reasoning in place. keep native input separate from assistant text.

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

if apache buffers the stream, disable gzip and flush fastcgi packets for sse:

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

return `true` from `abort_callback` to stop the request. check `aborted` in the result.

```php
$ai = aihelper::create(
    harness: null,
    provider: 'openai',
    model: 'gpt-5',
    api_key: $apiKey,
    abort_callback: fn(): bool => is_file('/tmp/cancel-' . $id)
);

$result = $ai->ask('Wer wurde 2018 Fußball-Weltmeister?');
// $result = ['response' => null, 'success' => false, 'costs' => 0.0, 'aborted' => true]
```
