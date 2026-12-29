<?php
declare(strict_types=1);
namespace vielhuber\aihelper;

use vielhuber\stringhelper\__;

trait LogSettings
{
    protected ?string $log = null;
    public function enableLog(string $filename): void
    {
        $this->log = $filename;
    }

    public function disableLog(): void
    {
        $this->log = null;
    }
}
trait ModelSelection
{
    public array $models = [];
    public string $model_catalog_status = 'unavailable';
    protected ?string $model = null;
    protected bool $uses_default_model = true;
    protected ?string $effort = null;
    protected ?float $temperature = null;
    protected ?int $timeout = null;
    protected ?string $api_key = null;
    protected ?int $max_tries = null;
    protected ?bool $enable_thinking = null;
}

trait CliConnection
{
    protected ?string $workdir = null;
    protected ?string $ssh_host = null;
    protected ?string $ssh_user = null;
    protected ?int $ssh_port = null;
    protected ?string $ssh_key = null;
    protected ?string $ssh_reverse_tunnel = null;
}

trait CliSession
{
    protected ?string $system_prompt = null;
    protected array $cli_skills = [];
    protected ?string $cli_session_id = null;
    protected bool $cli_resume_latest = true;
    protected bool $cli_native_memory = true;
    protected ?string $cli_session_home = null;
    protected ?string $cli_auth_home = null;
}

trait ToolConfiguration
{
    protected ?array $mcp_servers = null;
    protected ?string $mcp_servers_call_type = null;
    protected array $mcp_servers_tools_map = [];
}

trait RunCallbacks
{
    protected ?\Closure $abort_callback = null;

    protected ?\Closure $input_callback = null;
    protected ?\Closure $steering_receipt_callback = null;

    protected bool $aborted = false;
}

trait StreamBuffers
{
    protected ?bool $stream = null;
    protected mixed $stream_response = null;
    protected ?string $stream_event = null;
    protected ?string $stream_buffer_in = null;
    protected ?string $stream_buffer_data = null;
    protected ?string $stream_current_block_type = null;
    protected int $stream_block_offset = 0;
    protected bool $stream_first_text_sent = false;
    protected bool $stream_text_emitted_since_tool = false;
    protected bool $stream_running = false;
}

trait StreamContent
{
    protected bool $stream_in_think = false;
    protected string $stream_think_tag_buf = '';
    protected string $stream_reasoning_buffer = '';
    protected bool $stream_tool_call_strip_in_block = false;
    protected string $stream_tool_call_strip_tag_buf = '';
    protected ?\Closure $stream_callback = null;
    protected ?string $stream_reasoning_id = null;
    protected ?string $stream_text_id = null;
    protected array $stream_text_blocks = [];
    protected array $stream_text_phases = [];
}

trait TranscriptState
{
    protected array $transcript_states = [];
    protected array $transcript_labels = [];
    protected int $stream_event_sequence = 0;
}

trait SessionHistory
{
    protected ?string $session_id = null;
    protected static array $sessions = [];
    // a session (with its base64 files) is freed with its last instance,
    protected static array $session_instances = [];

    protected ?bool $auto_compact = null;
    protected ?string $auto_compact_summary = null;
    protected ?string $auto_compact_cache = null;
    protected array $auto_compact_removed_messages = [];
}

trait ProviderCaches
{
    protected static array $artificial_analysis_cache = [];
    protected static array $cli_usage_limits_cache = [];
    protected static array $cli_usage_reset_credits_cache = [];
}

abstract class aihelper
{
    use ModelSelection,
        CliConnection,
        CliSession,
        ToolConfiguration,
        RunCallbacks,
        StreamBuffers,
        StreamContent,
        TranscriptState,
        SessionHistory,
        ProviderCaches;
    use LogSettings {
        enableLog as enable_log;
        disableLog as disable_log;
    }
    private const MODEL_CATALOG_TTL = 900;
    private const MODEL_CATALOG_MAX_AGE = 86_400;
    private const API_PROVIDERS = [
        'openai' => ai_openai::class,
        'anthropic' => ai_anthropic::class,
        'google' => ai_google::class,
        'xai' => ai_xai::class,
        'deepseek' => ai_deepseek::class,
        'openrouter' => ai_openrouter::class,
        'llamacpp' => ai_llamacpp::class,
        'lmstudio' => ai_lmstudio::class,
        'nvidia' => ai_nvidia::class,
        'cliproxyapi' => ai_cliproxyapi::class,
        'elevenlabs' => ai_elevenlabs::class,
        'test' => ai_test::class
    ];
    private const HARNESSES = [
        'claudecode' => ai_claudecode::class,
        'codex' => ai_codex::class,
        'opencode' => ai_opencode::class,
        'antigravity' => ai_antigravity::class,
        'pi' => ai_pi::class,
        'hermes' => ai_hermes::class
    ];

    public ?string $harness = null;
    protected ?string $harness_provider = null;
    public ?string $provider = null;
    public ?string $title = null;
    public ?string $name = null;
    public ?string $icon = null;
    protected ?string $url = null;
    public ?bool $supports_mcp_remote = null;
    public ?bool $supports_stream = null;
    public ?bool $is_harness = false;

    public static function create(
        string $provider,
        ?string $model = null,
        ?string $effort = null,
        ?float $temperature = null,
        ?int $timeout = null,
        #[\SensitiveParameter] ?string $api_key = null,
        ?string $log = null,
        ?int $max_tries = null,
        ?array $mcp_servers = null,
        ?string $mcp_servers_call_type = null,
        ?string $session_id = null,
        ?array $history = null,
        ?bool $stream = null,
        ?string $url = null,
        ?bool $enable_thinking = null,
        ?bool $auto_compact = null,
        ?string $cli_workdir = null,
        ?string $cli_ssh_host = null,
        ?string $cli_ssh_user = null,
        ?int $cli_ssh_port = null,
        ?string $cli_ssh_key = null,
        ?string $cli_ssh_reverse_tunnel = null,
        ?string $system_prompt = null,
        ?array $cli_skills = null,
        ?string $cli_session_id = null,
        bool $cli_resume_latest = true,
        bool $cli_native_memory = true,
        ?callable $abort_callback = null,
        ?string $cli_session_home = null,
        ?string $cli_auth_home = null,
        ?string $harness = null
    ): ?self {
        $harnessProvider = null;
        if (!self::selectHarness($harness, $provider, $model, $harnessProvider)) {
            return null;
        }
        if ($provider === 'typesafe') {
            if (($max_tries ?? 3) < 1 || ($timeout ?? 300) < 1) {
                throw new \InvalidArgumentException('max_tries and timeout must be positive.');
            }
            return new ai_typesafe(
                model: $model,
                timeout: $timeout,
                api_key: $api_key,
                log: $log,
                max_tries: $max_tries ?? 3,
                url: $url,
                abort_callback: $abort_callback
            );
        }
        $class = self::HARNESSES[$provider] ?? (self::API_PROVIDERS[$provider] ?? null);
        if ($class === null) {
            return null;
        }
        $native = isset(self::HARNESSES[$provider]);
        return new $class(
            harness_provider: $harnessProvider,
            model: $model,
            effort: $effort,
            temperature: $temperature,
            timeout: $timeout,
            api_key: $api_key,
            log: $log,
            max_tries: $max_tries,
            mcp_servers: $mcp_servers,
            mcp_servers_call_type: $mcp_servers_call_type,
            session_id: $session_id,
            history: $history,
            stream: $stream,
            url: $url,
            enable_thinking: $enable_thinking,
            auto_compact: $auto_compact,
            cli_workdir: $native ? $cli_workdir : null,
            cli_ssh_host: $native ? $cli_ssh_host : null,
            cli_ssh_user: $native ? $cli_ssh_user : null,
            cli_ssh_port: $native ? $cli_ssh_port : null,
            cli_ssh_key: $native ? $cli_ssh_key : null,
            cli_ssh_reverse_tunnel: $native ? $cli_ssh_reverse_tunnel : null,
            cli_session_id: $native ? $cli_session_id : null,
            cli_resume_latest: $native ? $cli_resume_latest : true,
            cli_native_memory: $native ? $cli_native_memory : true,
            cli_session_home: $native ? $cli_session_home : null,
            cli_auth_home: $native ? $cli_auth_home : null,
            system_prompt: $system_prompt,
            cli_skills: $cli_skills,
            abort_callback: $abort_callback
        );
    }

    /**
     * Keep the provider prefix for harnesses with multiple backends.
     */
    private static function selectHarness(
        ?string $harness,
        string &$provider,
        ?string &$model,
        ?string &$harnessProvider
    ): bool {
        if ($harness !== null) {
            $harness = $harness === 'hermes-agent' ? 'hermes' : $harness;
            $fixedProvider = match ($harness) {
                'claudecode' => 'anthropic',
                'codex' => 'openai',
                'antigravity' => 'google',
                default => null
            };
            if (
                !isset(self::HARNESSES[$harness]) ||
                ($fixedProvider !== null && $provider !== $fixedProvider) ||
                ($harness === 'opencode' && !isset(ai_opencode::PROVIDER_KEY_VARIABLES[$provider])) ||
                $provider === '' ||
                preg_match('/[\s\/]/', $provider) ||
                ($model !== null && trim($model) === '')
            ) {
                return false;
            }
            $harnessProvider = $provider;
            if ($fixedProvider === null && $model !== null) {
                $model = $provider . '/' . $model;
            }
            $provider = $harness;
        }
        return true;
    }

    public static function getProviders(): array
    {
        $data = [];
        foreach (
            [
                ai_anthropic::class,
                ai_google::class,
                ai_openai::class,
                ai_xai::class,
                ai_deepseek::class,
                ai_openrouter::class,
                ai_cliproxyapi::class,
                ai_llamacpp::class,
                ai_lmstudio::class,
                ai_nvidia::class,
                ai_elevenlabs::class,
                ai_typesafe::class,
                ...array_values(self::HARNESSES),
                ai_test::class
            ]
            as $providerClass
        ) {
            // Listing a local server must not load a model into GPU memory.
            $providers__value = new $providerClass(model: '');
            $data[] = [
                'harness' => $providers__value->harness,
                'provider' => $providers__value->provider,
                'title' => $providers__value->title,
                'name' => $providers__value->name,
                'icon' => $providers__value->icon,
                'model_catalog_status' => $providers__value->model_catalog_status,
                'models' => $providers__value->models
            ];
        }
        return $data;
    }

    public static function getMcpOnlineStatus(
        ?string $url = null,
        #[\SensitiveParameter] ?string $authorization_token = null,
        ?int $timeout = null
    ): bool {
        try {
            $timeout ??= 30;
            // add trailing slash to avoid 307 redirect
            if (substr($url, -1) !== '/') {
                $url .= '/';
            }

            // use mcp ping endpoint
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, value: true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, value: true);
            curl_setopt($ch, CURLOPT_UNRESTRICTED_AUTH, value: true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, value: 3);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, value: false);
            curl_setopt($ch, CURLOPT_POST, value: true);
            curl_setopt(
                $ch,
                CURLOPT_POSTFIELDS,
                json_encode([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'ping'
                ])
            );
            $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
            if ($authorization_token) {
                $headers[] = 'Authorization: Bearer ' . $authorization_token;
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            return ($httpCode >= 200 && $httpCode < 400) || in_array($httpCode, [401, 403], strict: true);
        } catch (\Exception) {
            return false;
        }
    }

    public static function getMcpMetaInfo(
        ?string $url = null,
        #[\SensitiveParameter] ?string $authorization_token = null
    ): array {
        $data = [
            'name' => null,
            'online' => false,
            'instructions' => null,
            'tools' => []
        ];

        $data['online'] = self::getMcpOnlineStatus($url, $authorization_token);

        if ($data['online'] === false) {
            return $data;
        }

        try {
            self::initializeMcpServer($url, $authorization_token, $data);

            // tools
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, value: true);
            curl_setopt($ch, CURLOPT_POST, value: true);
            curl_setopt(
                $ch,
                CURLOPT_POSTFIELDS,
                json_encode([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'tools/list'
                ])
            );
            $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
            if ($authorization_token) {
                $headers[] = 'Authorization: Bearer ' . $authorization_token;
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, value: 30);
            curl_setopt($ch, CURLOPT_TIMEOUT, value: 30);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, value: true);
            curl_setopt($ch, CURLOPT_UNRESTRICTED_AUTH, value: true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, value: 3);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, value: false);
            $toolsResponse = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($httpCode >= 200 && $httpCode < 300 && $toolsResponse) {
                // parse sse response if needed
                if (str_contains($toolsResponse, 'event: message')) {
                    preg_match('/^data: (.+)$/m', $toolsResponse, $matches);
                    if (isset($matches[1])) {
                        $toolsResponse = trim($matches[1]);
                    }
                }
                $toolsData = json_decode($toolsResponse, associative: true);
                if (isset($toolsData['result']['tools']) && is_array($toolsData['result']['tools'])) {
                    $data['tools'] = $toolsData['result']['tools'];
                }
            }
            return $data;
        } catch (\Exception) {
            return $data;
        }
    }

    /**
     * The server may use SSE for the initialization reply.
     */
    private static function initializeMcpServer(
        ?string $url,
        #[\SensitiveParameter] ?string $authorization_token,
        array &$data
    ): void {
        // name / instructions
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, value: true);
        curl_setopt($ch, CURLOPT_POST, value: true);
        curl_setopt(
            $ch,
            CURLOPT_POSTFIELDS,
            json_encode([
                'jsonrpc' => '2.0',
                'id' => 0,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => date('Y-m-d'),
                    'capabilities' => new \stdClass(),
                    'clientInfo' => [
                        'name' => 'ping',
                        'version' => '1.0.0'
                    ]
                ]
            ])
        );
        $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
        if ($authorization_token) {
            $headers[] = 'Authorization: Bearer ' . $authorization_token;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, value: 30);
        curl_setopt($ch, CURLOPT_TIMEOUT, value: 30);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, value: true);
        curl_setopt($ch, CURLOPT_UNRESTRICTED_AUTH, value: true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, value: 3);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, value: false);
        $initResponse = curl_exec($ch);
        if ($initResponse) {
            // parse sse response if needed
            if (str_contains($initResponse, 'event: message')) {
                preg_match('/^data: (.+)$/m', $initResponse, $matches);
                if (isset($matches[1])) {
                    $initResponse = trim($matches[1]);
                }
            }

            $initData = json_decode($initResponse, associative: true);
            if (isset($initData['result']['serverInfo']['name'])) {
                $data['name'] = $initData['result']['serverInfo']['name'];
            }
            if (isset($initData['result']['instructions'])) {
                $data['instructions'] = $initData['result']['instructions'];
            }
        }
    }

    public static function callMcpTool(
        ?string $name = null,
        ?array $args = [],
        ?string $url = null,
        #[\SensitiveParameter] ?string $authorization_token = null
    ): ?array {
        try {
            // add trailing slash to avoid 307 redirect
            if (substr($url, -1) !== '/') {
                $url .= '/';
            }

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, value: true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, value: 30);
            curl_setopt($ch, CURLOPT_TIMEOUT, value: 300);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, value: true);
            curl_setopt($ch, CURLOPT_UNRESTRICTED_AUTH, value: true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, value: 3);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, value: false);
            curl_setopt($ch, CURLOPT_POST, value: true);
            curl_setopt(
                $ch,
                CURLOPT_POSTFIELDS,
                json_encode([
                    'jsonrpc' => '2.0',
                    'id' => rand(100, max: 999),
                    'method' => 'tools/call',
                    'params' => [
                        'name' => $name,
                        'arguments' => (object) $args
                    ]
                ])
            );
            $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
            if ($authorization_token) {
                $headers[] = 'Authorization: Bearer ' . $authorization_token;
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($httpCode >= 200 && $httpCode < 300 && $response) {
                // parse sse response if needed
                if (str_contains($response, 'event: message')) {
                    preg_match('/^data: (.+)$/m', $response, $matches);
                    if (isset($matches[1])) {
                        $response = trim($matches[1]);
                    }
                }
                return json_decode($response, associative: true);
            }
            return null;
        } catch (\Exception) {
            return null;
        }
    }

    protected function getDefaultModel(): ?string
    {
        foreach ($this->models as $models__value) {
            if ($models__value['default'] === true) {
                return $models__value['name'];
            }
        }
        return null;
    }

    public function __construct(
        ?string $model = null,
        ?string $effort = null,
        ?float $temperature = null,
        ?int $timeout = null,
        #[\SensitiveParameter] ?string $api_key = null,
        ?string $log = null,
        ?int $max_tries = null,
        ?array $mcp_servers = null,
        ?string $mcp_servers_call_type = null,
        ?string $session_id = null,
        ?array $history = null,
        ?bool $stream = null,
        ?string $url = null,
        ?bool $enable_thinking = null,
        ?bool $auto_compact = null,
        ?string $cli_workdir = null,
        ?string $cli_ssh_host = null,
        ?string $cli_ssh_user = null,
        ?int $cli_ssh_port = null,
        ?string $cli_ssh_key = null,
        ?string $cli_ssh_reverse_tunnel = null,
        ?string $system_prompt = null,
        ?array $cli_skills = null,
        ?string $cli_session_id = null,
        bool $cli_resume_latest = true,
        bool $cli_native_memory = true,
        ?callable $abort_callback = null,
        ?string $cli_session_home = null,
        ?string $cli_auth_home = null,
        ?string $harness_provider = null
    ) {
        if ($this->is_harness) {
            $this->harness = $this->name;
            $this->harness_provider = $harness_provider;
            $this->provider = $harness_provider ?? $this->provider;
        }
        $this->workdir = $cli_workdir ?? $this->workdir;
        $this->ssh_host = $cli_ssh_host ?? $this->ssh_host;
        $this->ssh_user = $cli_ssh_user ?? $this->ssh_user;
        $this->ssh_port = $cli_ssh_port ?? $this->ssh_port;
        $this->ssh_reverse_tunnel = $cli_ssh_reverse_tunnel ?? $this->ssh_reverse_tunnel;
        $this->ssh_key = $cli_ssh_key ?? $this->ssh_key;
        $cli_session_id = trim($cli_session_id ?? '');
        $this->cli_session_id = $cli_session_id !== '' ? $cli_session_id : null;
        $this->cli_resume_latest = $cli_resume_latest;
        $this->cli_native_memory = $cli_native_memory;
        $this->setCliStorage($cli_session_home, $cli_auth_home);
        $this->abort_callback = $abort_callback !== null ? \Closure::fromCallable($abort_callback) : null;
        $this->cli_skills = $cli_skills ?? $this->cli_skills;
        $temperature ??= 1.0;
        $this->timeout = $timeout ?? 300;
        $this->log = $log ?? $this->log;
        $this->url = $url ?? $this->url;
        if ($effort !== null && in_array($effort, $this->getEffortValues(), strict: true)) {
            $this->effort = $effort;
        }
        $this->enable_thinking = $enable_thinking ?? $this->enable_thinking;
        $this->api_key = $api_key ?? $this->api_key;
        if (
            $this instanceof ai_sdk_harness &&
            ($api_key !== null || $url !== null) &&
            $harness_provider === null &&
            str_contains((string) $model, '/')
        ) {
            $this->harness_provider = explode('/', $model, limit: 2)[0];
        }
        $this->models = $this->fetchModels();
        $this->uses_default_model = $model === null;
        if ($model === null) {
            $model = $this->getDefaultModel();
        }
        if (method_exists($this, 'loadModel')) {
            $this->loadModel($model);
        }
        $this->max_tries = $max_tries !== null ? $max_tries : 1;
        $this->configureTools($model, $mcp_servers, $mcp_servers_call_type);
        $this->stream = $this->supports_stream && $stream === true;

        $this->model = $model;
        $this->temperature = $temperature;
        $this->initializeSession($session_id, $history, $auto_compact);
        // last: for a non-harness provider this writes into the session, which
        // only exists once the history above has been restored
        if ($system_prompt !== null) {
            $this->setSystemPrompt($system_prompt);
        }
    }

    /**
     * Choose local transport only when the selected model accepts tools.
     */
    private function configureTools(?string $model, ?array $mcp_servers, ?string $mcp_servers_call_type): void
    {
        $supports_tools = true;
        foreach ($this->models as $models__value) {
            if (($models__value['name'] ?? null) !== $model) {
                continue;
            }
            $supports_tools = $models__value['supports_tools'] ?? true;
            break;
        }
        $supports_mcp = $this->supports_mcp_remote || $supports_tools;
        if ($supports_mcp && $mcp_servers !== null && $mcp_servers !== []) {
            $this->mcp_servers = is_array(current($mcp_servers)) ? $mcp_servers : [$mcp_servers];
        }
        if ($supports_mcp && $this->mcp_servers !== null) {
            $local = $mcp_servers_call_type === 'local' && $supports_tools;
            $this->mcp_servers_call_type = !$local && $this->supports_mcp_remote ? 'remote' : 'local';
        }
    }

    /**
     * Restore history before writing a direct provider’s system prompt.
     */
    private function initializeSession(?string $session_id, ?array $history, ?bool $auto_compact): void
    {
        $this->session_id = __::nx($session_id) ? md5(uniqid()) : $session_id;

        if (!array_key_exists($this->session_id, self::$sessions)) {
            self::$sessions[$this->session_id] = [];
        }
        self::$session_instances[$this->session_id] = (self::$session_instances[$this->session_id] ?? 0) + 1;
        if (__::x($history)) {
            self::$sessions[$this->session_id] = $history;
        }
        // auto-compact setup. persistent compact state (running summary +
        // compacted session snapshot as JSON) lives in the system temp dir,
        // keyed by session_id so that subsequent calls with the same
        // session_id reuse the cached state. autoCompactSession() handles
        // both reading the cache (rehydration) and writing it (persistence).
        if ($auto_compact === true) {
            $this->auto_compact = true;
            $cacheDir = sys_get_temp_dir() . '/aihelper-cache';
            // trailing is_dir() handles the parallel-worker race
            if (!is_dir($cacheDir) && !mkdir($cacheDir, permissions: 0o777, recursive: true) && !is_dir($cacheDir)) {
                $this->log('⚠️ auto_compact: failed to create cache dir ' . $cacheDir);
            }
            $this->auto_compact_cache =
                $cacheDir .
                '/' .
                preg_replace('/[^a-zA-Z0-9_\-]/', replacement: '_', subject: $this->session_id) .
                '.txt';
        }
    }

    protected function getCliUsageTool(): ?string
    {
        $model = strtolower((string) $this->model);
        $tool = null;
        $owned_by = null;
        if ($this->name === 'cliproxyapi') {
            foreach ($this->models as $available_model) {
                if (($available_model['name'] ?? null) !== $this->model) {
                    continue;
                }
                $owned_by = strtolower((string) ($available_model['owned_by'] ?? ''));
                break;
            }
        }
        if ($owned_by === 'antigravity') {
            $tool = 'antigravity';
        }
        if (
            $owned_by === 'anthropic' ||
            ($owned_by === null &&
                (str_contains($model, 'claude') || in_array($this->name, ['anthropic', 'claudecode'], strict: true)))
        ) {
            $tool = 'claude';
        }
        if (
            $owned_by === 'openai' ||
            ($owned_by === null &&
                (str_contains($model, 'codex') ||
                    $this->name === 'codex' ||
                    ($this->name === 'cliproxyapi' && str_contains($model, 'gpt'))))
        ) {
            $tool = 'codex';
        }
        if (
            $owned_by === null &&
            ($this->name === 'antigravity' ||
                str_contains($model, 'antigravity') ||
                str_contains($model, 'agy') ||
                ($this->name === 'cliproxyapi' && str_contains($model, 'gemini')))
        ) {
            $tool = 'antigravity';
        }

        return $tool;
    }

    // credentials belong to the machine the cli runs on, not to the caller
    protected function readCliAuthFile(string $path): ?string
    {
        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    /**
     * Let the native CLI renew expired statistics credentials without sending a prompt.
     */
    protected function readCliUsageAuthFile(string $tool, string $path): ?string
    {
        $content = $this->readCliAuthFile($path);
        $auth = $content === null ? null : json_decode($content, associative: true);
        if (!is_array($auth) || $this->name === 'cliproxyapi') {
            return $content;
        }
        $home = $this->cliUsageHome($tool);
        $nativePath = match ($tool) {
            'codex' => $home . '/auth.json',
            'claude' => $home . '/.credentials.json',
            'antigravity' => $this->antigravityAuthFile($home . '/.gemini/antigravity-cli')
        };
        $refreshToken =
            $auth['claudeAiOauth']['refreshToken'] ??
            ($auth['token']['refresh_token'] ?? ($auth['tokens']['refresh_token'] ?? ($auth['refresh_token'] ?? null)));
        if ($path !== $nativePath || !is_string($refreshToken) || $refreshToken === '') {
            return $content;
        }
        $expiresAt = $auth['token']['expiry'] ?? ($auth['expired'] ?? ($auth['expires_at'] ?? null));
        if (is_numeric($auth['claudeAiOauth']['expiresAt'] ?? null)) {
            $expiresAt = (int) floor((float) $auth['claudeAiOauth']['expiresAt'] / 1000);
        }
        if ($tool === 'codex') {
            $parts = explode('.', (string) ($auth['tokens']['access_token'] ?? ($auth['access_token'] ?? '')));
            $claims = json_decode(
                (string) base64_decode(strtr($parts[1] ?? '', ['-' => '+', '_' => '/']), strict: true),
                associative: true
            );
            $expiresAt = $claims['exp'] ?? $expiresAt;
        }
        $expiresAt = is_numeric($expiresAt) ? (int) $expiresAt : strtotime((string) $expiresAt);
        if ($expiresAt === false || $expiresAt > time() + 60) {
            return $content;
        }
        $this->probeCliProfile($tool, $home, $nativePath);
        return $this->readCliAuthFile($path);
    }

    /**
     * Isolate native login refreshes and only expose completed Antigravity responses.
     */
    protected function probeCliProfile(string $tool, string $home, ?string $nativePath): ?string
    {
        if ($nativePath === null) {
            return null;
        }
        $remote = $this instanceof ai_harness && $this->isRemote();
        $antigravity = in_array($tool, ['antigravity', 'antigravity-usage'], strict: true);
        $catalog = in_array($tool, ['codex-models', 'claude-models'], strict: true);
        $lockScript =
            'umask 077; locks="${TMPDIR:-/tmp}/aihelper-refresh-$(id -u)"; ' .
            'mkdir -p "$locks" && [ ! -L "$locks" ] && [ -O "$locks" ] && chmod 700 "$locks" || exit 1; ' .
            'exec 9>"$locks/' .
            hash('sha256', $nativePath) .
            '.lock"; ' .
            'flock -w 20 9 || exit 1; printf "ready\n"; read -r release';
        $lockCommand = $remote ? [...$this->sshCommand(), $lockScript] : ['bash', '-c', $lockScript];
        $lockProcess = proc_open(
            $lockCommand,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $lockPipes
        );
        if (!is_resource($lockProcess)) {
            return null;
        }
        $temporaryHome = ($remote ? '/tmp' : sys_get_temp_dir()) . '/aihelper-usage-' . bin2hex(random_bytes(16));
        $temporaryPath = $temporaryHome . substr($nativePath, strlen($home));
        $store = new HarnessStore(
            $remote
                ? fn(string $command): string => $this->captureRemoteCommand(
                    $command,
                    '',
                    'synchronize usage credentials'
                )
                : null
        );
        $temporaryCreated = false;
        try {
            stream_set_timeout($lockPipes[1], seconds: 25);
            if (trim((string) fgets($lockPipes[1])) !== 'ready') {
                return null;
            }
            $temporaryCreated = true;
            $links = $catalog && !$remote && !is_file($nativePath) ? [] : [$temporaryPath => $nativePath];
            $store->prepare([dirname($temporaryPath)], $links);
            $store->isolateAuthentication();
            $home = $temporaryHome;
            $arguments = $this->profileProbeCommand($tool, $home, $remote, $antigravity, $catalog);
            return $this->readProfileProbe($arguments, $tool, $antigravity, $catalog);
        } finally {
            try {
                $store->persist();
            } finally {
                try {
                    if ($remote && $temporaryCreated) {
                        $this->remoteCommand(
                            'rm -rf ' . escapeshellarg($temporaryHome),
                            '',
                            'remove usage credential store'
                        );
                    }
                    if (!$remote && is_dir($temporaryHome)) {
                        if (is_link($temporaryPath)) {
                            unlink($temporaryPath);
                        }
                        __::rrmdir($temporaryHome);
                    }
                } finally {
                    foreach (array_filter($lockPipes, callback: 'is_resource') as $pipe) {
                        fclose($pipe);
                    }
                    if (proc_get_status($lockProcess)['running']) {
                        proc_terminate($lockProcess);
                    }
                    proc_close($lockProcess);
                }
            }
        }
    }

    /**
     * Use the CLI login environment without starting a persistent agent.
     */
    private function profileProbeCommand(
        string $tool,
        string $home,
        bool $remote,
        bool $antigravity,
        bool $catalog
    ): array {
        $arguments = match ($tool) {
            'codex' => ['env', 'CODEX_HOME=' . $home, 'codex', 'app-server'],
            'codex-models' => ['env', 'CODEX_HOME=' . $home, 'codex', 'debug', 'models'],
            'claude', 'claude-models' => [
                'env',
                'CLAUDE_CONFIG_DIR=' . $home,
                'claude',
                '--print',
                '--input-format',
                'stream-json',
                '--output-format',
                'stream-json',
                '--verbose',
                '--no-session-persistence',
                '--setting-sources',
                '',
                '--settings',
                '{"disableAllHooks":true}',
                '--strict-mcp-config',
                '--mcp-config',
                '{"mcpServers":{}}'
            ],
            'antigravity' => ['env', 'HOME=' . $home, 'agy', 'models'],
            'antigravity-usage' => ['env', 'HOME=' . $home, 'agy', 'usage', '--json']
        };
        if ($remote) {
            $arguments = [
                ...$this->sshCommand(),
                $this->remoteShell(implode(' ', array_map('escapeshellarg', $arguments)))
            ];
        }
        if (!$remote && ($antigravity || $catalog) && $this instanceof ai_harness) {
            $arguments = ['sh', '-c', $this->shellPrelude() . 'exec "$@"', 'sh', ...$arguments];
        }

        return $arguments;
    }

    /**
     * Stop an interactive account probe after the first native reply.
     */
    private function readProfileProbe(array $arguments, string $tool, bool $antigravity, bool $catalog): ?string
    {
        $process = proc_open(
            $arguments,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            sys_get_temp_dir()
        );
        if (!is_resource($process)) {
            return null;
        }
        try {
            stream_set_blocking($pipes[1], enable: false);
            if ($tool === 'codex') {
                fwrite(
                    $pipes[0],
                    json_encode([
                        'id' => 1,
                        'method' => 'initialize',
                        'params' => ['clientInfo' => ['name' => 'aihelper-usage', 'version' => '1.0.0']]
                    ]) . "\n"
                );
            }
            if ($tool === 'claude-models') {
                fwrite(
                    $pipes[0],
                    '{"type":"control_request","request_id":"catalog","request":{"subtype":"initialize","hooks":{}}}' .
                        "\n"
                );
            }
            if ($tool !== 'codex') {
                fclose($pipes[0]);
            }
            $buffer = '';
            $deadline = microtime(true) + 20;
            while (microtime(true) < $deadline) {
                $chunk = fread($pipes[1], length: 65_536);
                if ($tool !== 'claude' && $chunk !== false) {
                    $buffer .= $chunk;
                }
                if ($tool === 'codex') {
                    while (($position = strpos($buffer, needle: "\n")) !== false) {
                        $event = json_decode(substr($buffer, offset: 0, length: $position), associative: true);
                        $buffer = substr($buffer, $position + 1);
                        if (isset($event['error']) || ($event['id'] ?? null) === 2) {
                            break 2;
                        }
                        if (($event['id'] ?? null) === 1) {
                            fwrite(
                                $pipes[0],
                                "{\"method\":\"initialized\"}\n" .
                                    "{\"id\":2,\"method\":\"account/read\",\"params\":{\"refreshToken\":true}}\n"
                            );
                        }
                    }
                }
                $status = proc_get_status($process);
                if (!$status['running']) {
                    if (($antigravity || $catalog) && $status['exitcode'] === 0) {
                        return $buffer . stream_get_contents($pipes[1]);
                    }
                    break;
                }
                usleep(20_000);
            }
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process, signal: 9);
            }
            proc_close($process);
        }
        return null;
    }

    protected static function getCliProxyDirs(): array
    {
        $dirs = [];
        foreach ([dirname(__DIR__, levels: 4), (string) getcwd(), dirname((string) getcwd())] as $root) {
            if (
                $root !== '' &&
                is_dir($root . '/.cliproxyapi') &&
                !in_array($root . '/.cliproxyapi', $dirs, strict: true)
            ) {
                $dirs[] = $root . '/.cliproxyapi';
            }
        }
        return $dirs;
    }

    protected static function getCliProxyAuthDirs(): array
    {
        return array_merge(array_map(static fn(string $dir): string => $dir . '/auth', static::getCliProxyDirs()), [
            '/root/.cli-proxy-api',
            '/host/data/server/cliproxyapi/auth'
        ]);
    }

    protected static function getCliProxyLogDirs(): array
    {
        return array_merge(array_map(static fn(string $dir): string => $dir . '/logs', static::getCliProxyDirs()), [
            '/root/.cli-proxy-api/logs',
            '/host/data/server/cliproxyapi/logs'
        ]);
    }

    protected static function getCliProxyAuthFiles(string $pattern): array
    {
        // a pattern with a directory part is globbed as given, a bare pattern only inside the proxy directories
        $files = preg_match('~[\\\\/]~', $pattern) === 1 ? (glob($pattern) ?: []) : [];
        foreach (static::getCliProxyAuthDirs() as $dir) {
            $files = array_merge($files, glob($dir . '/' . $pattern) ?: []);
        }
        return array_values(array_unique($files));
    }

    /**
     * Resolve the login on the execution host, independently of the session directory.
     */
    private function cliUsageHome(string $tool): string
    {
        if ($this->cli_auth_home !== null) {
            return rtrim($this->cli_auth_home, characters: '/') . '/' . $tool;
        }
        $home = $this instanceof ai_harness ? rtrim($this->userHome(), characters: '/') : '/root';
        return $tool === 'antigravity' ? $home : $home . '/.' . $tool;
    }

    protected function getCliAuthFiles(string $nativePath, string $proxyPattern): array
    {
        if ($this instanceof ai_harness) {
            return [$nativePath];
        }
        $proxyFiles = static::getCliProxyAuthFiles($proxyPattern);
        $files = match (true) {
            $this->name === 'cliproxyapi' => $proxyFiles,
            is_file($nativePath) => [$nativePath],
            default => []
        };

        return $files ?: $proxyFiles;
    }

    /**
     * The CLI selects the unified token by the presence of its empty session marker.
     */
    protected function antigravityAuthFile(string $directory): ?string
    {
        $legacy = $directory . '/antigravity-oauth-token';
        $unified = $directory . '/' . HarnessStore::ANTIGRAVITY_UNIFIED;
        if (!($this instanceof ai_harness) || !$this->isRemote()) {
            $path = is_file($unified . '-session') ? $unified : $legacy;
            return is_file($path) ? $path : null;
        }
        $output = $this->captureRemoteCommand(
            'file=' .
                escapeshellarg($unified) .
                '; [ -f "$file-session" ] || file=' .
                escapeshellarg($legacy) .
                '; if [ -f "$file" ]; then printf %s "$file"; fi',
            '',
            'locate Antigravity credentials'
        );
        return $output === $unified || $output === $legacy ? $output : null;
    }

    protected function getCodexAuthentication(bool $refreshUsage = false): ?array
    {
        $auth_files = $this->getCliAuthFiles($this->cliUsageHome('codex') . '/auth.json', 'codex*.json');
        foreach ($auth_files as $auth_file) {
            $auth_content = $refreshUsage
                ? $this->readCliUsageAuthFile('codex', $auth_file)
                : $this->readCliAuthFile($auth_file);
            if ($auth_content === null) {
                continue;
            }
            $auth = json_decode($auth_content, associative: true);
            if (!is_array($auth) || $this->isCliAuthenticationExpired($auth)) {
                continue;
            }
            $access_token = $auth['tokens']['access_token'] ?? ($auth['access_token'] ?? null);
            $account_id = $auth['tokens']['account_id'] ?? ($auth['account_id'] ?? null);
            if (($access_token ?? '') !== '' && ($account_id ?? '') !== '') {
                return ['access_token' => $access_token, 'account_id' => $account_id];
            }
        }

        return null;
    }

    protected function getCliUsageCacheKey(string $tool): string
    {
        $cliAuthHome = $this->cli_auth_home ?? '';
        if ($this instanceof ai_harness && $this->isRemote()) {
            $cliAuthHome = implode("\0", [$this->ssh_host, $this->ssh_port, $this->ssh_user, $cliAuthHome]);
        }
        return $tool .
            ($this->name === 'cliproxyapi' ? '-cliproxyapi' : '-native') .
            ($cliAuthHome !== '' ? '-' . hash('sha256', $cliAuthHome) : '');
    }

    protected function isCliAuthenticationExpired(array $auth): bool
    {
        $expiresAt = $auth['expired'] ?? ($auth['expires_at'] ?? null);
        if (is_numeric($auth['claudeAiOauth']['expiresAt'] ?? null)) {
            $expiresAt = (int) floor((float) $auth['claudeAiOauth']['expiresAt'] / 1000);
        }
        if ($expiresAt === null || $expiresAt === '') {
            return false;
        }
        if (is_numeric($expiresAt)) {
            return (int) $expiresAt <= time();
        }
        $expiresAtTimestamp = strtotime((string) $expiresAt);
        return $expiresAtTimestamp !== false && $expiresAtTimestamp <= time();
    }

    public function getCliUsageResetCredits(): ?array
    {
        $tool = $this->getCliUsageTool();
        if ($tool !== 'codex') {
            return null;
        }
        $cacheKey = $this->getCliUsageCacheKey($tool);
        if (
            isset(self::$cli_usage_reset_credits_cache[$cacheKey]) &&
            time() - self::$cli_usage_reset_credits_cache[$cacheKey]['time'] < 60
        ) {
            return self::$cli_usage_reset_credits_cache[$cacheKey]['credits'];
        }
        $cache_file =
            sys_get_temp_dir() .
            '/aihelper-cliusage-reset-credits-' .
            $cacheKey .
            '-' .
            (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid()) .
            '.json';
        $cached = is_file($cache_file) ? json_decode((string) file_get_contents($cache_file), associative: true) : null;
        $cached = is_array($cached) ? $cached : null;
        $last_good = $cached !== null && is_array($cached['credits'] ?? null) ? $cached['credits'] : null;
        if ($cached !== null && time() - (int) ($cached['time'] ?? 0) < 60) {
            self::$cli_usage_reset_credits_cache[$cacheKey] = ['time' => time(), 'credits' => $last_good];
            return $last_good;
        }
        $auth = $this->getCodexAuthentication();
        if ($auth === null) {
            return $last_good;
        }
        $response = __::curl(
            url: 'https://chatgpt.com/backend-api/wham/rate-limit-reset-credits',
            method: 'GET',
            headers: [
                'Authorization' => 'Bearer ' . $auth['access_token'],
                'ChatGPT-Account-Id' => $auth['account_id'],
                'User-Agent' => 'codex-cli',
                'Accept' => 'application/json'
            ],
            timeout: 15
        );
        $payload = $response->result ?? null;
        if (!is_object($payload) || !is_numeric($payload->available_count ?? null)) {
            file_put_contents($cache_file, json_encode(['time' => time(), 'credits' => $last_good]));
            self::$cli_usage_reset_credits_cache[$cacheKey] = ['time' => time(), 'credits' => $last_good];
            return $last_good;
        }
        $credits = [];
        foreach ($payload->credits ?? [] as $credit) {
            if (!is_object($credit) || ($credit->status ?? null) !== 'available') {
                continue;
            }
            $credits[] = [
                'title' => isset($credit->title) ? (string) $credit->title : null,
                'expires_at' => isset($credit->expires_at) ? (string) $credit->expires_at : null
            ];
        }

        $result = ['available_count' => max(0, (int) $payload->available_count), 'credits' => $credits];
        file_put_contents($cache_file, json_encode(['time' => time(), 'credits' => $result]));
        self::$cli_usage_reset_credits_cache[$cacheKey] = ['time' => time(), 'credits' => $result];
        return $result;
    }

    public function triggerCliUsageReset(): ?array
    {
        $tool = $this->getCliUsageTool();
        if ($tool !== 'codex') {
            return null;
        }
        $cacheKey = $this->getCliUsageCacheKey($tool);
        $auth = $this->getCodexAuthentication();
        if ($auth === null) {
            return null;
        }
        $uuid = random_bytes(16);
        $uuid[6] = chr((ord($uuid[6]) & 0x0f) | 0x40);
        $uuid[8] = chr((ord($uuid[8]) & 0x3f) | 0x80);
        $redeem_request_id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($uuid), length: 4));
        $data = ['redeem_request_id' => $redeem_request_id];
        $response = __::curl(
            url: 'https://chatgpt.com/backend-api/wham/rate-limit-reset-credits/consume',
            data: $data,
            method: 'POST',
            headers: [
                'Authorization' => 'Bearer ' . $auth['access_token'],
                'ChatGPT-Account-Id' => $auth['account_id'],
                'User-Agent' => 'codex-cli',
                'Accept' => 'application/json'
            ],
            timeout: 15
        );
        $payload = $response->result ?? null;
        if (!is_object($payload) || !is_string($payload->code ?? null)) {
            return null;
        }
        if ($payload->code === 'reset') {
            unset(self::$cli_usage_limits_cache[$cacheKey]);
            unset(self::$cli_usage_reset_credits_cache[$cacheKey]);
            $cache_file =
                sys_get_temp_dir() .
                '/aihelper-cliusage-' .
                $cacheKey .
                '-' .
                (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid()) .
                '.json';
            if (is_file($cache_file)) {
                unlink($cache_file);
            }
            $reset_credits_cache_file =
                sys_get_temp_dir() .
                '/aihelper-cliusage-reset-credits-' .
                $cacheKey .
                '-' .
                (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid()) .
                '.json';
            if (is_file($reset_credits_cache_file)) {
                unlink($reset_credits_cache_file);
            }
        }

        return [
            'success' => $payload->code === 'reset',
            'status' => $payload->code,
            'windows_reset' => is_numeric($payload->windows_reset ?? null) ? (int) $payload->windows_reset : 0
        ];
    }

    /**
     * A resume decision must not use a previous reading when the provider is unavailable.
     */
    public function getCliUsageLimits(bool $fresh = false): ?array
    {
        $tool = $this->getCliUsageTool();
        if ($tool === null) {
            return null;
        }
        if (
            $fresh &&
            $this instanceof ai_claudecode &&
            (trim((string) $this->api_key) !== '' || trim((string) $this->url) !== '')
        ) {
            return null;
        }
        $cacheKey = $this->getCliUsageCacheKey($tool);
        if (
            !$fresh &&
            isset(self::$cli_usage_limits_cache[$cacheKey]) &&
            time() - self::$cli_usage_limits_cache[$cacheKey]['time'] < 60
        ) {
            return self::$cli_usage_limits_cache[$cacheKey]['limits'];
        }
        // these provider endpoints rate-limit (429) when polled too often, and each web request starts
        // with an empty in-memory cache — so persist the last good result to disk. serve it directly
        // while fresh (skipping the endpoint entirely, which is what actually avoids the rate limit),
        // and keep serving it on any fetch failure until a fresh success replaces it.
        $cache_file =
            sys_get_temp_dir() .
            '/aihelper-cliusage-' .
            $cacheKey .
            '-' .
            (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid()) .
            '.json';
        $raw =
            !$fresh && is_file($cache_file)
                ? json_decode((string) file_get_contents($cache_file), associative: true)
                : null;
        $raw = is_array($raw) ? $raw : null;
        $last_good = $raw !== null && ($raw['limits'] ?? []) !== [] ? $raw['limits'] : null;
        // a good result stays fresh for 2 min; a failed attempt only backs off 20 s so the panel
        // can recover quickly when the endpoint is reachable again. once the cache is older than
        // the stale cap, ignore the backoff and refetch on every call — this bounds how long a
        // stuck (429) window can keep stale data on screen.
        $ttl = $last_good !== null ? 120 : 90;
        $last_success = (int) ($raw['last_success'] ?? 0);
        $last_attempt = (int) ($raw['last_attempt'] ?? 0);
        $backoff = 20;
        $stale_cap = 300;
        if ($raw !== null && $last_success > 0) {
            $in_fresh = time() - $last_success < $ttl;
            $backed_off = time() - $last_attempt < $backoff;
            $stale = time() - $last_success >= $stale_cap;
            if ($in_fresh || ($backed_off && !$stale)) {
                self::$cli_usage_limits_cache[$cacheKey] = ['time' => time(), 'limits' => $last_good];
                return $last_good;
            }
        }
        $finish = static function (array $limits) use (
            $fresh,
            $cacheKey,
            $cache_file,
            $last_good,
            $last_success
        ): ?array {
            if ($fresh) {
                return $limits ?: null;
            }
            $success = (bool) $limits;
            $store = $success ? $limits : $last_good;
            file_put_contents(
                $cache_file,
                json_encode([
                    'time' => time(),
                    'last_attempt' => time(),
                    'last_success' => $success ? time() : $last_success,
                    'limits' => $store
                ])
            );
            self::$cli_usage_limits_cache[$cacheKey] = ['time' => time(), 'limits' => $store];
            return $store;
        };
        if ($tool === 'codex') {
            return $this->codexUsageLimits($finish, $fresh);
        }
        if ($tool === 'antigravity') {
            return $this->antigravityUsageLimits($finish, $fresh);
        }

        return $this->claudeUsageLimits($fresh, $finish);
    }

    /**
     * Include separate review and scoped limits alongside the primary window.
     */
    private function codexRateWindows(mixed $payload): array
    {
        $rate_limits = [['rate_limit' => $payload->rate_limit ?? null, 'scope' => null]];
        if (is_object($payload->code_review_rate_limit ?? null)) {
            $rate_limits[] = ['rate_limit' => $payload->code_review_rate_limit, 'scope' => 'Code review'];
        }
        foreach ($payload->additional_rate_limits ?? [] as $additional_rate_limit) {
            if (!is_object($additional_rate_limit) || !is_object($additional_rate_limit->rate_limit ?? null)) {
                continue;
            }
            $rate_limits[] = [
                'rate_limit' => $additional_rate_limit->rate_limit,
                'scope' => trim((string) ($additional_rate_limit->limit_name ?? '')) ?: null
            ];
        }

        return $rate_limits;
    }

    /**
     * Distinguish a missing live limit from a successful empty result.
     */
    private function codexUsageLimits(\Closure $finish, bool $fresh): ?array
    {
        $auth = $this->getCodexAuthentication(refreshUsage: true);
        if ($auth === null) {
            return $finish([]);
        }
        $response = __::curl(
            url: 'https://chatgpt.com/backend-api/wham/usage',
            method: 'GET',
            headers: [
                'Authorization' => 'Bearer ' . $auth['access_token'],
                'ChatGPT-Account-Id' => $auth['account_id'],
                'User-Agent' => 'codex-cli',
                'Accept' => 'application/json'
            ],
            timeout: 15,
            follow_redirects: false,
            ssl_verify: true
        );
        $payload = ($response->status ?? null) === 200 ? $response->result : null;
        if ($fresh && !is_object($payload->rate_limit ?? null)) {
            return null;
        }
        $rate_limits = $this->codexRateWindows($payload);

        $limits = [];
        foreach ($rate_limits as $rate_limit) {
            if (!is_object($rate_limit['rate_limit'])) {
                continue;
            }
            $meter = $rate_limit['rate_limit'];
            $blocked = $fresh && (($meter->allowed ?? true) === false || ($meter->limit_reached ?? false) === true);
            if (
                $fresh &&
                $rate_limit['scope'] === null &&
                !isset($meter->primary_window) &&
                !isset($meter->secondary_window)
            ) {
                return null;
            }
            foreach (
                [
                    ['window' => $rate_limit['rate_limit']->primary_window ?? null, 'fallback_type' => '5-hour'],
                    ['window' => $rate_limit['rate_limit']->secondary_window ?? null, 'fallback_type' => 'weekly']
                ]
                as $window_data
            ) {
                $window = $window_data['window'];
                if (
                    $fresh &&
                    $window !== null &&
                    (!is_numeric($window->used_percent ?? null) ||
                        $window->used_percent < 0 ||
                        !is_numeric($window->reset_at ?? null))
                ) {
                    return null;
                }
                if (!is_object($window) || !is_numeric($window->used_percent ?? null)) {
                    continue;
                }
                $type = $window_data['fallback_type'];
                if (is_numeric($window->limit_window_seconds ?? null)) {
                    $type = match ((int) $window->limit_window_seconds) {
                        5 * 60 * 60 => '5-hour',
                        24 * 60 * 60 => 'daily',
                        7 * 24 * 60 * 60 => 'weekly',
                        30 * 24 * 60 * 60 => 'monthly',
                        default => $type
                    };
                }
                if ($type === null) {
                    continue;
                }
                $limits[] = [
                    'type' => $type,
                    'scope' => $rate_limit['scope'],
                    'percent used' => $fresh
                        ? (float) $window->used_percent
                        : (int) round(max(0, min(100, (float) $window->used_percent))),
                    ...$blocked ? ['blocked' => true] : [],
                    'resets_at' => is_numeric($window->reset_at ?? null)
                        ? date(\DateTimeInterface::ATOM, (int) $window->reset_at)
                        : null
                ];
            }
        }
        return $finish($limits);
    }

    /**
     * Keep the access token paired with its project.
     */
    private function antigravityCredentials(?string $native): array
    {
        $auth_files = $native === null ? static::getCliProxyAuthFiles('antigravity*.json') : [$native];
        $access_token = null;
        $project = null;
        foreach ($auth_files as $auth_file) {
            $auth_content = $this->readCliUsageAuthFile('antigravity', $auth_file);
            if ($auth_content === null) {
                continue;
            }
            $auth = json_decode($auth_content, associative: true);
            if (!is_array($auth)) {
                continue;
            }
            $access_token =
                $auth['token']['access_token'] ?? ($auth['tokens']['access_token'] ?? ($auth['access_token'] ?? null));
            $project = $auth['project_id'] ?? null;
            if (($access_token ?? '') !== '') {
                break;
            }
        }

        return [$access_token, $project];
    }

    /**
     * Report the active model quota without treating other models as substitutes.
     */
    private function antigravityUsageLimits(\Closure $finish, bool $fresh): ?array
    {
        $home = $this->cliUsageHome('antigravity');
        $native = $this->name === 'cliproxyapi' ? null : $this->antigravityAuthFile($home . '/.gemini/antigravity-cli');
        if ($native === null && $this instanceof ai_harness) {
            return $finish([]);
        }
        [$access_token, $project] = $this->antigravityCredentials($native);

        if (($access_token ?? '') === '') {
            return $finish([]);
        }
        $headers = [
            'Authorization' => 'Bearer ' . $access_token,
            'Content-Type' => 'application/json',
            'User-Agent' => 'antigravity/cli/1.0.14 (aidev_client; os_type=linux; arch=amd64)',
            'Accept' => 'application/json'
        ];
        if (($project ?? '') === '') {
            $project_response = __::curl(
                url: 'https://daily-cloudcode-pa.googleapis.com/v1internal:loadCodeAssist',
                data: json_encode(['metadata' => ['ideType' => 'ANTIGRAVITY']]),
                method: 'POST',
                headers: $headers,
                timeout: 15,
                follow_redirects: false,
                ssl_verify: true
            );
            $project =
                ($project_response->status ?? null) === 200
                    ? $project_response->result->cloudaicompanionProject ?? null
                    : null;
        }
        if (($project ?? '') === '') {
            return $finish([]);
        }
        $response = __::curl(
            url: 'https://daily-cloudcode-pa.googleapis.com/v1internal:fetchAvailableModels',
            data: json_encode(['project' => $project]),
            method: 'POST',
            headers: $headers,
            timeout: 15,
            follow_redirects: false,
            ssl_verify: true
        );
        $models = ($response->status ?? null) === 200 ? $response->result->models ?? null : null;
        if (!is_object($models)) {
            return $finish([]);
        }
        if ($fresh && $this instanceof ai_antigravity) {
            $id = (string) $this->model;
            $models = [
                $id =>
                    $models->{$id . '-' . $this->antigravityEffort()} ??
                    ($models->{$id} ?? ($models->{$id . '-tiered'} ?? null))
            ];
        }
        foreach ($models as $modelId => $model) {
            $quota = $model->quotaInfo ?? null;
            if (
                (!$fresh && !str_starts_with($modelId, 'gemini-')) ||
                !is_object($quota) ||
                !is_numeric($quota->remainingFraction ?? null) ||
                $quota->remainingFraction < 0 ||
                $quota->remainingFraction > 1
            ) {
                continue;
            }
            $resets_at = null;
            if (($quota->resetTime ?? null) !== null) {
                try {
                    $resets_at = (new \DateTimeImmutable((string) $quota->resetTime))->format(\DateTimeInterface::ATOM);
                } catch (\Exception) {
                    $resets_at = null;
                }
            }
            if ($fresh && $resets_at === null) {
                return null;
            }
            return $finish([
                [
                    'type' => 'weekly',
                    'scope' => null,
                    'percent used' => $fresh
                        ? 100 - $quota->remainingFraction * 100
                        : (int) round(100 - $quota->remainingFraction * 100),
                    'resets_at' => $resets_at
                ]
            ]);
        }
        return $finish([]);
    }

    /**
     * Deduplicate general and scoped windows before caching.
     */
    private function claudeUsageWindows(
        mixed $payload,
        bool $fresh,
        array $limits,
        \Closure $format_reset,
        \Closure $finish
    ): ?array {
        if (is_object($payload)) {
            // Current responses expose general windows twice and scoped limits only in `limits`.
            $used_limits = [];
            foreach (get_object_vars($payload) as $window_name => $window) {
                if (!preg_match('/^(five_hour|seven_day)(?:_(.+))?$/', $window_name, $window_matches)) {
                    continue;
                }
                if (
                    $fresh &&
                    $window !== null &&
                    !isset($window_matches[2]) &&
                    (!is_numeric($window->utilization ?? null) || $window->utilization < 0)
                ) {
                    return null;
                }
                if (!is_object($window) || !is_numeric($window->utilization ?? null)) {
                    continue;
                }
                $type = $window_matches[1] === 'five_hour' ? '5-hour' : 'weekly';
                $scope = isset($window_matches[2])
                    ? ucwords(str_replace('_', replace: ' ', subject: (string) $window_matches[2]))
                    : null;
                $limits[] = [
                    'type' => $type,
                    'scope' => $scope,
                    'percent used' => $fresh
                        ? (float) $window->utilization
                        : (int) round(max(0, min(100, (float) $window->utilization))),
                    'resets_at' => $format_reset($window->resets_at ?? null)
                ];
                $used_limits[$type . '|' . strtolower((string) $scope)] = true;
            }
            if (is_array($payload->limits ?? null)) {
                foreach ($payload->limits as $limit) {
                    if (!is_object($limit)) {
                        continue;
                    }
                    $group = (string) ($limit->group ?? '');
                    $kind = (string) ($limit->kind ?? '');
                    $type = in_array($group, ['daily', 'weekly', 'monthly'], strict: true) ? $group : null;
                    if ($group === 'session') {
                        $type = '5-hour';
                    }
                    if ($type === null && str_starts_with($kind, 'weekly')) {
                        $type = 'weekly';
                    }
                    if ($type === null) {
                        continue;
                    }
                    $scope = null;
                    if (is_object($limit->scope ?? null)) {
                        if (is_object($limit->scope->model ?? null)) {
                            $scope = trim(
                                (string) ($limit->scope->model->display_name ?? ($limit->scope->model->id ?? ''))
                            );
                        }
                        if (($scope ?? '') === '' && isset($limit->scope->surface)) {
                            $scope = trim((string) $limit->scope->surface);
                        }
                    }
                    $scope = ($scope ?? '') !== '' ? $scope : null;
                    $limit_key = $type . '|' . strtolower((string) $scope);
                    if ($fresh && (!is_numeric($limit->percent ?? null) || $limit->percent < 0)) {
                        return null;
                    }
                    if (isset($used_limits[$limit_key]) || !is_numeric($limit->percent ?? null)) {
                        continue;
                    }
                    $limits[] = [
                        'type' => $type,
                        'scope' => $scope,
                        'percent used' => $fresh
                            ? (float) $limit->percent
                            : (int) round(max(0, min(100, (float) $limit->percent))),
                        'resets_at' => $format_reset($limit->resets_at ?? null)
                    ];
                    $used_limits[$limit_key] = true;
                }
            }
        }
        return $finish($limits);
    }

    /**
     * Only use credentials that have not expired.
     */
    private function claudeUsageLimits(bool $fresh, \Closure $finish): ?array
    {
        $auth_files = $this->getCliAuthFiles($this->cliUsageHome('claude') . '/.credentials.json', 'claude*.json');
        $access_token = null;
        foreach ($auth_files as $auth_file) {
            $auth_content = $this->readCliUsageAuthFile('claude', $auth_file);
            if ($auth_content === null) {
                continue;
            }
            $auth = json_decode($auth_content, associative: true);
            if (!is_array($auth) || $this->isCliAuthenticationExpired($auth)) {
                continue;
            }
            $access_token = $auth['claudeAiOauth']['accessToken'] ?? ($auth['access_token'] ?? null);
            if (($access_token ?? '') !== '') {
                break;
            }
        }
        // an expired token is just another failed attempt — the cli refreshes it on its next run,
        // so keep serving the last good result instead of dropping the panel to "no data"
        if (($access_token ?? '') === '') {
            return $finish([]);
        }
        $format_reset = static function ($value): ?string {
            if (($value ?? null) === null) {
                return null;
            }
            try {
                return (new \DateTimeImmutable((string) $value))->format(\DateTimeInterface::ATOM);
            } catch (\Exception) {
                return null;
            }
        };
        // one attempt only — the endpoint rate-limits (429) and immediate retries just make it worse;
        // resilience now comes from the persisted cache ($finish serves the last good result on failure)
        $limits = [];
        $response = __::curl(
            url: 'https://api.anthropic.com/api/oauth/usage',
            method: 'GET',
            headers: [
                'Authorization' => 'Bearer ' . $access_token,
                'User-Agent' => 'claude-cli',
                'Accept' => 'application/json'
            ],
            timeout: 15,
            follow_redirects: false,
            ssl_verify: true
        );
        $payload = ($response->status ?? null) === 200 ? $response->result : null;
        return $this->claudeUsageWindows($payload, $fresh, $limits, $format_reset, $finish);
    }

    protected static function getOpenCodeDatabasePath(?string $cliHome = null): ?string
    {
        if ($cliHome !== null) {
            $path = rtrim($cliHome, characters: '/') . '/opencode/data/opencode/opencode.db';
            return is_file($path) ? (realpath($path) ?: $path) : null;
        }
        $dataHome = trim((string) getenv('XDG_DATA_HOME'));
        $home = trim((string) getenv('HOME'));
        $candidates = [];
        if ($dataHome !== '') {
            $candidates[] = rtrim($dataHome, characters: '/') . '/opencode/opencode.db';
        }
        if ($home !== '') {
            $candidates[] = rtrim($home, characters: '/') . '/.local/share/opencode/opencode.db';
        }
        $candidates[] = '/root/.local/share/opencode/opencode.db';

        foreach (array_unique($candidates) as $candidate) {
            if (!is_file($candidate)) {
                continue;
            }
            return realpath($candidate) ?: $candidate;
        }
        return null;
    }

    /**
     * Read completed, exclusively automatic replies from one isolated native session without starting OpenCode.
     */
    public static function getOpenCodeAutomationTurns(
        ?string $cli_session_home,
        string $session_id,
        int $after_sequence = 0,
        ?string $cli_workdir = null,
        ?string $cli_ssh_host = null,
        ?string $cli_ssh_user = null,
        ?int $cli_ssh_port = null,
        ?string $cli_ssh_key = null,
        ?string $cli_ssh_known_hosts = null,
        ?string $profile_data_directory = null
    ): ?array {
        if (
            ($cli_session_home === null && $profile_data_directory === null) ||
            ($cli_session_home !== null && trim($cli_session_home) === '') ||
            trim($session_id) === '' ||
            $after_sequence < 0
        ) {
            throw new \InvalidArgumentException('An explicit session profile and a non-negative cursor are required.');
        }
        if (
            $cli_ssh_host === null &&
            ($cli_ssh_user !== null || $cli_ssh_port !== null || $cli_ssh_key !== null || $cli_ssh_known_hosts !== null)
        ) {
            throw new \InvalidArgumentException('Remote history requires an explicit SSH host.');
        }
        $profileDataDirectory =
            $cli_session_home === null ? null : rtrim($cli_session_home, characters: '/') . '/opencode/data/opencode';
        if ($profile_data_directory !== null) {
            if (
                !str_starts_with($profile_data_directory, '/') ||
                basename($profile_data_directory) !== 'opencode' ||
                ($profileDataDirectory !== null && $profile_data_directory !== $profileDataDirectory) ||
                !str_starts_with((string) $cli_workdir, '/') ||
                $cli_workdir !== (rtrim($cli_workdir, characters: '/') ?: '/')
            ) {
                return null;
            }
            $profileDataDirectory = $profile_data_directory;
        }
        $database = $profileDataDirectory . '/opencode.db';
        if ($cli_ssh_host !== null) {
            if (
                !str_starts_with($profileDataDirectory, '/') ||
                ($cli_session_home !== null && rtrim($cli_session_home, characters: '/') === '') ||
                !str_starts_with((string) $cli_workdir, '/') ||
                trim($cli_ssh_host) === '' ||
                ($cli_ssh_port !== null && ($cli_ssh_port < 1 || $cli_ssh_port > 65_535))
            ) {
                throw new \InvalidArgumentException(
                    'Remote history requires an explicit absolute profile and native working directory.'
                );
            }
        }
        if ($cli_ssh_host === null) {
            if (
                !self::validateLocalHistory(
                    $profile_data_directory,
                    $cli_session_home,
                    $profileDataDirectory,
                    $database,
                    $cli_workdir
                )
            ) {
                return null;
            }
        }
        try {
            $query = self::openCodeHistoryQuery($session_id, $after_sequence, $cli_workdir, registry: true);
            if ($cli_ssh_host !== null) {
                $snapshot = self::remoteAutomationSnapshot(
                    $query,
                    $cli_ssh_host,
                    $cli_ssh_user,
                    $cli_ssh_port,
                    $cli_ssh_key,
                    $cli_ssh_known_hosts,
                    $profileDataDirectory,
                    $database,
                    $cli_workdir
                );
            }
            if ($cli_ssh_host === null) {
                $snapshot = self::localAutomationSnapshot(
                    $database,
                    $query,
                    $session_id,
                    $after_sequence,
                    $cli_workdir
                );
            }
            return self::projectAutomationHistory($snapshot, $session_id, $after_sequence);
        } catch (\PDOException | \JsonException) {
            return null;
        }
    }

    /**
     * Read the registry and history from one SQLite snapshot.
     */
    private static function localAutomationSnapshot(
        string $database,
        string $query,
        string $session_id,
        int $after_sequence,
        ?string $cli_workdir
    ): array|false {
        $connection = new \PDO(
            'sqlite:file:' . str_replace('%2F', replace: '/', subject: rawurlencode($database)) . '?mode=ro',
            options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $connection->beginTransaction();
        try {
            $snapshot = $connection->query($query)->fetch(\PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            // Older native schemas can expose message history without an automation registry.
            $snapshot = $connection
                ->query(self::openCodeHistoryQuery($session_id, $after_sequence, $cli_workdir, registry: false))
                ->fetch(\PDO::FETCH_ASSOC);
        }
        $connection->commit();
        return $snapshot;
    }

    /**
     * Require the remote host to confirm the exact data and workspace paths.
     */
    private static function remoteAutomationSnapshot(
        string $query,
        string $cli_ssh_host,
        ?string $cli_ssh_user,
        ?int $cli_ssh_port,
        ?string $cli_ssh_key,
        ?string $cli_ssh_known_hosts,
        string $profileDataDirectory,
        string $database,
        ?string $cli_workdir
    ): ?array {
        $command = [
            'ssh',
            '-T',
            '-o',
            'BatchMode=yes',
            '-o',
            'StrictHostKeyChecking=yes',
            '-o',
            'ControlMaster=no',
            '-o',
            'ControlPath=none',
            '-o',
            'ClearAllForwardings=yes',
            '-o',
            'ForwardAgent=no',
            '-o',
            'ForwardX11=no',
            '-o',
            'PermitLocalCommand=no',
            '-o',
            'ConnectTimeout=10',
            '-o',
            'UpdateHostKeys=no',
            '-o',
            'VerifyHostKeyDNS=no',
            '-o',
            'ServerAliveInterval=5',
            '-o',
            'ServerAliveCountMax=2'
        ];
        if ($cli_ssh_known_hosts !== null) {
            $command[] = '-o';
            $command[] = 'UserKnownHostsFile=' . $cli_ssh_known_hosts;
            $command[] = '-o';
            $command[] = 'GlobalKnownHostsFile=/dev/null';
        }
        if ($cli_ssh_key !== null) {
            $command[] = '-o';
            $command[] = 'IdentitiesOnly=yes';
            $command[] = '-i';
            $command[] = $cli_ssh_key;
        }
        if ($cli_ssh_port !== null) {
            $command[] = '-p';
            $command[] = (string) $cli_ssh_port;
        }
        $command[] = '--';
        $command[] = $cli_ssh_user !== null ? $cli_ssh_user . '@' . $cli_ssh_host : $cli_ssh_host;
        $command[] =
            'data_directory=' .
            escapeshellarg($profileDataDirectory) .
            '; database=' .
            escapeshellarg($database) .
            '; directory=' .
            escapeshellarg(rtrim($cli_workdir, characters: '/') ?: '/') .
            '; [ -d "$data_directory" ] && [ -f "$database" ] && [ -d "$directory" ]' .
            ' && [ "$(realpath -- "$data_directory")" = "$data_directory" ]' .
            ' && [ "$(realpath -- "$database")" = "$database" ]' .
            ' && [ "$(realpath -- "$directory")" = "$directory" ]' .
            ' && exec sqlite3 -batch -bail -readonly -init /dev/null -json "$database" ' .
            escapeshellarg($query);
        $output = [];
        $status = 1;
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $status);
        if ($status !== 0) {
            return null;
        }
        return json_decode(implode(PHP_EOL, $output), associative: true, flags: JSON_THROW_ON_ERROR)[0] ?? null;
    }

    /**
     * Commit only exclusive replies at a confirmed message boundary.
     */
    private static function automationBoundary(
        int &$cursor,
        array &$turns,
        array &$inputs,
        array &$assistantMessages,
        bool &$exclusive,
        mixed &$lastAssistant,
        array &$responseParts,
        string $session_id,
        array $session
    ): \Closure {
        return static function (array $boundary, ?string $outcome) use (
            &$cursor,
            &$turns,
            &$inputs,
            &$assistantMessages,
            &$exclusive,
            &$lastAssistant,
            &$responseParts,
            $session_id,
            $session
        ): void {
            $cursor = (int) $boundary['seq'];
            if ($exclusive && $inputs !== []) {
                $response = implode(PHP_EOL . PHP_EOL, $responseParts);
                $turns[] = [
                    'type' => 'native.automation_turn',
                    'harness' => 'opencode',
                    'source' => 'automation',
                    'id' => $inputs[0]['id'],
                    'session_id' => $session_id,
                    'parent_session_id' => $session['parent_id'],
                    'scope' => 'independent_reply',
                    'inputs' => $inputs,
                    'assistant_message_ids' => $assistantMessages,
                    'response' => $response,
                    'completion_id' => $boundary['id'],
                    'completed_at' => (int) ($boundary['completed_at'] ?? $boundary['time_created']),
                    'execution_outcome' => $outcome,
                    'status' => $outcome ?? 'reply_completed',
                    'error' =>
                        $boundary['error_type'] === null && $boundary['error_message'] === null
                            ? null
                            : [
                                'type' => $boundary['error_type'],
                                'message' => $boundary['error_message']
                            ],
                    'sequence' => $cursor
                ];
            }
            $inputs = [];
            $assistantMessages = [];
            $responseParts = [];
            $exclusive = true;
            $lastAssistant = null;
        };
    }

    /**
     * Keep the cursor at the last confirmed native boundary.
     */
    private static function projectAutomationHistory(mixed $snapshot, string $session_id, int $after_sequence): ?array
    {
        if (!is_array($snapshot) || (int) ($snapshot['boundary_valid'] ?? 0) !== 1) {
            return null;
        }
        $session = ['parent_id' => $snapshot['parent_id']];
        $childSessions = json_decode($snapshot['child_sessions'], associative: true, flags: JSON_THROW_ON_ERROR);
        $automationTargets =
            $snapshot['automation_targets'] === null
                ? null
                : json_decode($snapshot['automation_targets'], associative: true, flags: JSON_THROW_ON_ERROR);
        $messages = json_decode($snapshot['messages'], associative: true, flags: JSON_THROW_ON_ERROR);
        $cursor = $after_sequence;
        $turns = [];
        $inputs = [];
        $assistantMessages = [];
        $exclusive = true;
        $lastAssistant = null;
        $responseParts = [];
        $settle = self::automationBoundary(
            $cursor,
            $turns,
            $inputs,
            $assistantMessages,
            $exclusive,
            $lastAssistant,
            $responseParts,
            $session_id,
            $session
        );

        foreach ($messages as $message) {
            if ($message['type'] === 'user') {
                // A later input can follow a completed reply before the execution itself becomes idle.
                if (
                    ($lastAssistant['finish'] ?? null) === 'stop' &&
                    $lastAssistant['completed_at'] > 0 &&
                    $lastAssistant['completed_at'] < $message['time_created']
                ) {
                    $settle($lastAssistant, outcome: null);
                }
                $lastAssistant = null;
                if (!is_string($message['automation_id']) || $message['automation_id'] === '') {
                    $exclusive = false;
                    continue;
                }
                $inputs[] = [
                    'id' => $message['id'],
                    'sequence' => (int) $message['seq'],
                    'automation_id' => $message['automation_id'],
                    'automation_name' => $message['automation_name'],
                    'automation_run' => $message['automation_run'],
                    'due_at' => $message['due_at'],
                    'delivered_at' => (int) $message['time_created'],
                    'text' => $message['prompt']
                ];
                continue;
            }
            if (in_array($message['type'], ['synthetic', 'shell'], strict: true)) {
                $exclusive = false;
                $lastAssistant = null;
            }
            if ($message['type'] === 'assistant') {
                if ($inputs === []) {
                    $exclusive = false;
                }
                $assistantMessages[] = $message['id'];
                foreach ($message['response_parts'] as $text) {
                    if (is_string($text) && $text !== '') {
                        $responseParts[] = $text;
                    }
                }
                $lastAssistant = $message;
            }
            if (
                $message['type'] === 'idle' &&
                in_array($message['outcome'], ['succeeded', 'failed', 'interrupted'], strict: true)
            ) {
                $settle($message, $message['outcome']);
            }
        }
        return [
            'session_id' => $session_id,
            'parent_session_id' => $session['parent_id'],
            'child_session_ids' => $childSessions,
            'automation_targets' => $automationTargets,
            'cursor' => $cursor,
            'turns' => $turns
        ];
    }

    /**
     * Require canonical local history paths.
     */
    private static function validateLocalHistory(
        ?string $profile_data_directory,
        ?string $cli_session_home,
        string $profileDataDirectory,
        string &$database,
        ?string &$cli_workdir
    ): bool {
        if ($profile_data_directory === null) {
            $database = self::getOpenCodeDatabasePath($cli_session_home);
            if ($database === null) {
                return false;
            }
        }
        if (
            $profile_data_directory !== null &&
            (!is_dir($profileDataDirectory) ||
                realpath($profileDataDirectory) !== $profileDataDirectory ||
                !is_file($database) ||
                realpath($database) !== $database)
        ) {
            return false;
        }
        if ($cli_workdir !== null) {
            $canonicalWorkdir = realpath($cli_workdir);
            if (
                $canonicalWorkdir === false ||
                ($profile_data_directory !== null && $canonicalWorkdir !== $cli_workdir)
            ) {
                return false;
            }
            $cli_workdir = $canonicalWorkdir;
        }
        return true;
    }

    /**
     * Read an atomic, session-scoped native history snapshot on either host.
     */
    private static function openCodeHistoryQuery(
        string $sessionId,
        int $sequence,
        ?string $directory,
        bool $registry
    ): string {
        $session = "CAST(X'" . bin2hex($sessionId) . "' AS TEXT)";
        $location =
            $directory === null
                ? ''
                : " AND directory = CAST(X'" . bin2hex(rtrim($directory, characters: '/') ?: '/') . "' AS TEXT)";
        $childLocation = $directory === null ? '' : ' AND child.directory = selected.directory';
        $targetLocation =
            $directory === null
                ? ''
                : ' AND target.directory = selected.directory AND automation.directory = selected.directory';
        $targets = !$registry
            ? 'NULL'
            : <<<SQL
            (SELECT json_group_array(json_object(
                'automation_id', automation_id, 'target_session_id', target_session_id,
                'status', status, 'run_count', run_count
            )) FROM (
                SELECT automation.id AS automation_id, target.id AS target_session_id,
                    automation.status, automation.run_count
                FROM automation
                JOIN session_v2 AS target ON target.id = json_extract(automation.action, '$.to.session')
                    AND target.project_id = automation.project_id
                WHERE automation.session_id = selected.id AND automation.project_id = selected.project_id
                    AND target.id <> automation.session_id
                    AND json_extract(automation.action, '$.type') = 'prompt'{$targetLocation}
                ORDER BY automation.time_created, automation.id
            ))
            SQL;
        return <<<SQL
        WITH selected AS (
            SELECT id, parent_id, project_id, directory FROM session_v2 WHERE id = {$session}{$location}
        )
        SELECT parent_id,
            (SELECT json_group_array(id) FROM (
                SELECT child.id FROM session_v2 AS child
                WHERE child.parent_id = selected.id AND child.project_id = selected.project_id{$childLocation}
                ORDER BY child.id
            )) AS child_sessions,
            {$targets} AS automation_targets,
            ({$sequence} = 0 OR EXISTS (
                SELECT 1 FROM session_message AS boundary WHERE boundary.session_id = selected.id
                    AND boundary.seq = {$sequence}
                    AND ((type = 'idle' AND json_extract(data, '$.outcome') IN ('succeeded', 'failed', 'interrupted'))
                        OR (type = 'assistant' AND json_extract(data, '$.finish') = 'stop'
                            AND json_extract(data, '$.time.completed') > 0
                            AND EXISTS (
                                SELECT 1 FROM session_message AS following
                                WHERE following.session_id = boundary.session_id AND following.type = 'user'
                                    AND following.seq = (
                                        SELECT MIN(seq) FROM session_message
                                        WHERE session_id = boundary.session_id AND seq > boundary.seq
                                            AND type IN ('user', 'synthetic', 'shell', 'assistant', 'idle')
                                    )
                                    AND following.time_created > json_extract(boundary.data, '$.time.completed')
                            )))
            )) AS boundary_valid,
            (SELECT json_group_array(json_object(
                'id', id, 'seq', seq, 'type', type, 'time_created', time_created,
                'automation_id', automation_id, 'automation_name', automation_name,
                'automation_run', automation_run, 'due_at', due_at, 'prompt', prompt,
                'finish', finish, 'completed_at', completed_at, 'outcome', outcome,
                'error_type', error_type, 'error_message', error_message,
                'response_parts', json(response_parts)
            )) FROM (
                SELECT message.id, message.seq, message.type, message.time_created,
                    json_extract(message.data, '$.metadata.automation.id') AS automation_id,
                    json_extract(message.data, '$.metadata.automation.name') AS automation_name,
                    json_extract(message.data, '$.metadata.automation.run') AS automation_run,
                    json_extract(message.data, '$.metadata.automation.dueAt') AS due_at,
                    CASE WHEN message.type = 'user' AND json_type(message.data, '$.metadata.automation.id') = 'text'
                        THEN json_extract(message.data, '$.text') END AS prompt,
                    json_extract(message.data, '$.finish') AS finish,
                    json_extract(message.data, '$.time.completed') AS completed_at,
                    json_extract(message.data, '$.outcome') AS outcome,
                    json_extract(message.data, '$.error.type') AS error_type,
                    json_extract(message.data, '$.error.message') AS error_message,
                    (SELECT json_group_array(text) FROM (
                        SELECT json_extract(part.data, '$.text') AS text FROM session_part AS part
                        WHERE part.session_id = message.session_id AND part.message_id = message.id
                            AND message.type = 'assistant' AND part.type = 'text'
                        ORDER BY part.ordinal
                    )) AS response_parts
                FROM session_message AS message
                WHERE message.session_id = selected.id AND message.seq > {$sequence}
                ORDER BY message.seq
            )) AS messages
        FROM selected
        SQL;
    }

    /**
     * Own a fresh, local, tool-free profile until its explicitly approved one-shot prompt automations settle.
     *
     * @param array<int, array{name: string, prompt: string, at: string}> $automations
     */
    public static function runOpenCodePromptAutomations(
        string $cli_session_home,
        string $model,
        #[\SensitiveParameter] string $api_key,
        array $automations,
        int $timeout,
        ?string $inference_endpoint = null,
        ?callable $on_event = null
    ): array {
        if (PHP_OS_FAMILY !== 'Linux') {
            throw new \RuntimeException('Independent OpenCode prompt runtimes are only supported on Linux.');
        }
        $payload =
            json_encode(
                [
                    'profile' => $cli_session_home,
                    'model' => $model,
                    'apiKey' => $api_key,
                    'automations' => $automations,
                    'timeout' => $timeout,
                    'inferenceEndpoint' => $inference_endpoint
                ],
                JSON_THROW_ON_ERROR
            ) . "\n";
        $process = proc_open(
            ['node', __DIR__ . '/harness/opencode.mjs', '--aihelper-prompt-runtime', 'opencode'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']],
            $pipes,
            env_vars: ['PATH' => '/usr/local/bin:/usr/bin:/bin']
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start the dedicated OpenCode prompt runtime.');
        }
        $result = null;
        try {
            if (fwrite($pipes[0], $payload) !== strlen($payload)) {
                throw new \RuntimeException('Could not configure the dedicated OpenCode prompt runtime.');
            }
            while (($line = fgets($pipes[1])) !== false) {
                $event = json_decode($line, associative: true, flags: JSON_THROW_ON_ERROR);
                if (($event['type'] ?? null) === 'native.prompt_runtime' && ($event['state'] ?? null) === 'finished') {
                    $result = $event;
                }
                if ($on_event !== null) {
                    $on_event($event);
                }
            }
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $exit = proc_close($process);
        }
        if ($result === null || ($exit !== 0 && $result['status'] === 'completed')) {
            throw new \RuntimeException('The dedicated OpenCode prompt runtime ended without a verified result.');
        }
        return $result;
    }

    /**
     * Normalize stored v2 messages for both usage reporting and request history.
     */
    protected static function openCodeMessageTable(bool $v2): string
    {
        if (!$v2) {
            return 'message';
        }
        return "(SELECT id, session_id, time_created, seq,
            json_set(data, '$.role', type,
                '$.providerID', json_extract(data, '$.model.providerID'),
                '$.modelID', json_extract(data, '$.model.id'),
                '$.tokens.total',
                    coalesce(json_extract(data, '$.tokens.input'), 0) +
                    coalesce(json_extract(data, '$.tokens.output'), 0) +
                    coalesce(json_extract(data, '$.tokens.reasoning'), 0) +
                    coalesce(json_extract(data, '$.tokens.cache.read'), 0) +
                    coalesce(json_extract(data, '$.tokens.cache.write'), 0)) AS data
            FROM session_message)";
    }

    protected function parseCliUsageLimits(string $tool, string $output): array
    {
        $output =
            preg_replace('/\x1B(?:[@-Z\\\\-_]|\[[0-?]*[ -\/]*[@-~])/', replacement: '', subject: $output) ?? $output;
        $output =
            preg_replace(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
                replacement: '',
                subject: str_replace("\r", replace: "\n", subject: $output)
            ) ?? $output;
        $lines = [];
        foreach (explode("\n", $output) as $line) {
            $line = trim(preg_replace('/\s+/', replacement: ' ', subject: $line) ?? $line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        $parsePercent = static function (string $text): int|float|null {
            if (!preg_match('/(\d+(?:\.\d+)?)%\s*(used|left)\b/i', $text, $matches)) {
                return null;
            }
            $percent = (float) $matches[1];
            if (strtolower($matches[2]) === 'left') {
                $percent = 100 - $percent;
            }
            $percent = max(0, min(100, $percent));
            return (float) (int) $percent === $percent ? (int) $percent : $percent;
        };
        $parseReset = $this->usageResetParser();

        $limits = [];
        $usedTypes = [];
        foreach ($lines as $lineKey => $line) {
            $type = null;
            if ($tool === 'codex' && preg_match('/\b5h\s+limit\b/i', $line)) {
                $type = '5-hour';
            }
            if ($tool === 'claude' && preg_match('/\bcurrent\s+session\b/i', $line)) {
                $type = '5-hour';
            }
            if (preg_match($tool === 'codex' ? '/\bweekly\s+limit\b/i' : '/\bcurrent\s+week\b/i', $line)) {
                $type = 'weekly';
            }
            if (preg_match($tool === 'codex' ? '/\bmonthly\s+limit\b/i' : '/\bcurrent\s+month\b/i', $line)) {
                $type = 'monthly';
            }
            if ($type === null || isset($usedTypes[$type])) {
                continue;
            }

            $block = [$line];
            if ($tool === 'claude') {
                $block = [];
                for ($i = $lineKey; $i < count($lines); $i++) {
                    if ($i > $lineKey && preg_match('/\bcurrent\s+(session|week|month)\b/i', $lines[$i])) {
                        break;
                    }
                    $block[] = $lines[$i];
                }
            }
            $text = implode("\n", $block);
            $percent = $parsePercent(str_replace("\n", replace: ' ', subject: $text));
            if ($percent === null) {
                continue;
            }
            $limits[] = [
                'type' => $type,
                'scope' => null,
                'percent used' => $percent,
                'resets_at' => $parseReset($text)
            ];
            $usedTypes[$type] = true;
        }
        return $limits;
    }

    /**
     * Use the CLI timezone when a reset is expressed in local time.
     */
    private function usageResetParser(): \Closure
    {
        return static function (string $text): ?string {
            $value = null;
            if (preg_match('/\((?:re)?sets?\s+([^)]+)\)/i', $text, $matches)) {
                $value = $matches[1];
            }
            if ($value === null) {
                foreach (explode("\n", $text) as $line) {
                    if (preg_match('/^(?:re)?sets?\s+(.+)$/i', trim($line), $matches)) {
                        $value = $matches[1];
                        break;
                    }
                }
            }
            if ($value === null) {
                return null;
            }

            $value = trim(preg_replace('/\s+/', replacement: ' ', subject: $value) ?? $value);
            $timezone = new \DateTimeZone(date_default_timezone_get());
            if (preg_match('/\(([^)]+)\)/', $value, $matches)) {
                try {
                    $timezone = new \DateTimeZone($matches[1]);
                } catch (\Exception) {
                    $timezone = new \DateTimeZone(date_default_timezone_get());
                }
                $value = trim(str_replace($matches[0], replace: '', subject: $value));
            }
            $now = new \DateTimeImmutable('now', $timezone);
            $dateValue = null;
            $timeOnly = false;
            if (preg_match('/^(\d{1,2}:\d{2}\s*(?:am|pm)?)$/i', $value, $matches)) {
                $dateValue = $now->format('Y-m-d') . ' ' . $matches[1];
                $timeOnly = true;
            }
            if ($dateValue === null && preg_match('/^(\d{1,2}:\d{2}\s*(?:am|pm)?)\s+on\s+(.+)$/i', $value, $matches)) {
                $dateValue = $matches[2] . ' ' . $now->format('Y') . ' ' . $matches[1];
            }
            if ($dateValue === null && preg_match('/^(.+?),?\s+(\d{1,2}:\d{2}\s*(?:am|pm)?)$/i', $value, $matches)) {
                $dateValue = $matches[1] . ' ' . $now->format('Y') . ' ' . $matches[2];
            }
            if ($dateValue === null) {
                return null;
            }

            try {
                $date = new \DateTimeImmutable($dateValue, $timezone);
            } catch (\Exception) {
                return null;
            }
            if ($timeOnly && $date <= $now) {
                $date = $date->modify('+1 day');
            }
            if (!$timeOnly && $date < $now) {
                $date = $date->modify('+1 year');
            }
            return $date->format(\DateTimeInterface::ATOM);
        };
    }

    protected const CLI_HARNESS_ROOT = '/host/data/harness';

    /**
     * Log rotation may remove a file between discovery and the filesystem call.
     */
    private static function withLogFile(string $file, \Closure $operation): mixed
    {
        if (!is_file($file)) {
            return false;
        }
        set_error_handler(static function (int $severity, string $message) use ($file): bool {
            clearstatcache(true, $file);
            return !is_file($file);
        }, E_WARNING);
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
    public static function getCliApiRequests(
        ?int $limit = null,
        ?string $date_from = null,
        ?string $date_until = null,
        bool $include_body = false,
        bool $group_by = false
    ): array {
        [$log_files, $log_times] = self::proxyLogFiles();

        $date_from_time = $date_from !== null ? strtotime($date_from) : false;
        $date_until_time = $date_until !== null ? strtotime($date_until) : false;
        $source_limit = $group_by ? null : $limit;

        $project_from_cwd = self::requestProjectResolver();

        $requests = self::proxyRequests(
            $log_files,
            $limit,
            $log_times,
            $date_until_time,
            $date_from_time,
            $include_body
        );

        // additionally read the local claude code and codex session logs (calls that hit the
        // providers directly, bypassing the proxy), normalized into the same shape with a source tag
        $make_local = self::localRequestFactory($include_body, $project_from_cwd);

        // bound the work: without an explicit start date, only scan recently touched sessions
        $min_mtime = $date_from_time !== false ? $date_from_time : time() - 45 * 86_400;
        $in_range = self::requestTimeRange($date_from_time, $date_until_time);

        $session_homes = array_merge(
            glob(static::CLI_HARNESS_ROOT . '/chats/*', GLOB_ONLYDIR) ?: [],
            glob(static::CLI_HARNESS_ROOT . '/system/*/*', GLOB_ONLYDIR) ?: [],
            glob(static::CLI_HARNESS_ROOT . '/profiles/*', GLOB_ONLYDIR) ?: []
        );
        $session_homes = array_unique(array_filter(array_map('realpath', $session_homes)));
        self::appendClaudeRequests($session_homes, $min_mtime, $in_range, $make_local, $requests);
        self::appendCodexRequests($session_homes, $min_mtime, $in_range, $make_local, $requests);
        self::appendPiRequests($session_homes, $min_mtime, $in_range, $make_local, $requests);
        self::appendHermesRequests($session_homes, $in_range, $make_local, $requests);
        self::appendOpenCodeRequests(
            $session_homes,
            $date_from_time,
            $date_until_time,
            $min_mtime,
            $source_limit,
            $make_local,
            $requests
        );

        // antigravity keeps every conversation in its own sqlite file whose rows are protobuf blobs;
        // one row per model call (step type 15), usage and creation time live in the step metadata

        self::appendAntigravityRequests($session_homes, $min_mtime, $in_range, $make_local, $requests);

        return self::groupCliRequests($requests, $group_by, $limit);
    }

    /**
     * Sort once using the modification times observed before rotation.
     */
    private static function proxyLogFiles(): array
    {
        $log_files = [];
        foreach (static::getCliProxyLogDirs() as $dir) {
            $log_files = array_merge($log_files, glob($dir . '/*.log') ?: []);
        }
        // the proxy rotates logs away while they are being scanned, so a globbed file can already be
        // gone when it is stat'ed or read — stat each one once here and drop whatever vanished, which
        // also spares the loop below a second stat per file
        $log_times = [];
        foreach (array_unique($log_files) as $log_file) {
            $log_time = self::withLogFile($log_file, static fn() => filemtime($log_file));
            if ($log_time !== false) {
                $log_times[$log_file] = $log_time;
            }
        }
        $log_files = array_keys($log_times);
        usort($log_files, static fn($a, $b) => $log_times[$b] <=> $log_times[$a]);
        return [$log_files, $log_times];
    }

    /**
     * Retain the original header names.
     */
    private static function parseProxyHeaders(array $lines): array
    {
        $pairs = [];
        foreach ($lines as $line) {
            if (preg_match('/^([A-Za-z0-9\-_ ]+?):\s?(.*)$/', $line, $matches)) {
                $pairs[$matches[1]] = $matches[2];
            }
        }
        return $pairs;
    }

    /**
     * Separate proxy metadata and headers from the response body.
     */
    private static function parseProxyBlock(array $lines): array
    {
        $meta_lines = [];
        $header_lines = [];
        $body_lines = [];
        $state = 'meta';
        $has_markers = false;
        foreach ($lines as $line) {
            if (trim($line) === 'Headers:') {
                $state = 'headers';
                $has_markers = true;
                continue;
            }
            if (trim($line) === 'Body:') {
                $state = 'body';
                $has_markers = true;
                continue;
            }
            if ($state === 'meta') {
                $meta_lines[] = $line;
            }
            if ($state === 'headers') {
                $header_lines[] = $line;
            }
            if ($state === 'body') {
                $body_lines[] = $line;
            }
        }
        if (!$has_markers) {
            // final RESPONSE section: status/header pairs until first blank line, body afterwards
            $header_lines = [];
            $body_lines = [];
            $in_body = false;
            foreach ($meta_lines as $line) {
                if (!$in_body && trim($line) === '' && $header_lines !== []) {
                    $in_body = true;
                    continue;
                }
                if ($in_body) {
                    $body_lines[] = $line;
                    continue;
                }
                if (trim($line) !== '') {
                    $header_lines[] = $line;
                }
            }
            $meta_lines = $header_lines;
        }
        $meta = self::parseProxyHeaders($meta_lines);
        $headers = $has_markers ? self::parseProxyHeaders($header_lines) : $meta;
        unset($headers['Status'], $headers['Timestamp']);
        return [
            'time' => $meta['Timestamp'] ?? null,
            'status' => is_numeric($meta['Status'] ?? null) ? (int) $meta['Status'] : null,
            'meta' => $meta,
            'headers' => $headers,
            'body' => trim(implode("\n", $body_lines))
        ];
    }

    /**
     * Normalize time zones before comparing requests.
     */
    private static function parseRequestTime(?string $value): ?float
    {
        if (($value ?? '') === '') {
            return null;
        }
        try {
            return (float) (new \DateTimeImmutable($value))->format('U.u');
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Keep incremental and cumulative usage fields distinct.
     */
    private static function mergeUsage(array $target, array $fragment): array
    {
        foreach ($fragment as $usage_key => $usage_value) {
            if (is_array($usage_value)) {
                $usage_value = self::mergeUsage(
                    is_array($target[$usage_key] ?? null) ? $target[$usage_key] : [],
                    $usage_value
                );
            }
            if (is_numeric($usage_value) && is_numeric($target[$usage_key] ?? null)) {
                $usage_value = max($target[$usage_key], $usage_value);
            }
            $target[$usage_key] = $usage_value;
        }
        return $target;
    }

    /**
     * Use the most recent user content as the grouping key.
     */
    private static function requestPromptKey(mixed $body): string
    {
        if (!is_array($body)) {
            return '';
        }
        $text = '';
        foreach (array_reverse($body['messages'] ?? []) as $message) {
            if (($message['role'] ?? '') !== 'user') {
                continue;
            }
            $content = $message['content'] ?? '';
            $part_text = '';
            if (is_string($content)) {
                $part_text = $content;
            }

            if (is_array($content)) {
                foreach ($content as $part) {
                    if (is_string($part)) {
                        $part_text .= ' ' . $part;
                    }
                    if (is_array($part) && ($part['type'] ?? '') === 'text') {
                        $part_text .= ' ' . ($part['text'] ?? '');
                    }
                }
            }

            $part_text = trim(preg_replace('/\s+/', replacement: ' ', subject: $part_text) ?? $part_text);
            if ($part_text !== '') {
                $text = $part_text;
                break;
            }
        }
        return mb_strtolower(mb_substr($text, start: 0, length: 64));
    }

    /**
     * Reuse the nearest repository root across sessions.
     */
    private static function requestProjectResolver(): \Closure
    {
        // derive the project from the working directory: walk up to the nearest ancestor that carries
        // a vcs/package marker (that is the real project root, so /var/www/foo/src → "foo"). for cwds
        // that no longer exist on disk or have no marker, fall back to the first segment beneath a
        // known web root, then to the directory name. cached per cwd (the filesystem walk stats disk).
        $project_root_cache = [];
        return static function (?string $cwd) use (&$project_root_cache): ?string {
            if (($cwd ?? '') === '') {
                return null;
            }
            $cwd = rtrim(str_replace('\\', replace: '/', subject: $cwd), characters: '/');
            if (array_key_exists($cwd, $project_root_cache)) {
                return $project_root_cache[$cwd];
            }
            // .git marks the real repo root; composer.json/package.json also live in subdirs (themes,
            // frontend build dirs) so they are only a fallback when no .git exists anywhere up the tree
            $git = null;
            $package = null;
            $dir = $cwd;
            for ($depth = 0; $depth < 12 && $dir !== '' && $dir !== '/' && $dir !== '.'; $depth++) {
                if (file_exists($dir . '/.git')) {
                    $git = $dir;
                    break;
                }
                if (
                    $package === null &&
                    (file_exists($dir . '/composer.json') || file_exists($dir . '/package.json'))
                ) {
                    $package = $dir;
                }
                $dir = dirname($dir);
            }
            $result = ($git ?? $package) !== null ? basename($git ?? $package) : null;
            if ($result === null) {
                foreach (['/var/www/html', '/var/www', '/srv/www', '/usr/share/nginx/html'] as $base) {
                    if (!str_starts_with($cwd . '/', $base . '/')) {
                        continue;
                    }
                    $rest = ltrim(substr($cwd, strlen($base)), characters: '/');
                    $result = $rest !== '' ? explode('/', $rest)[0] : basename($cwd);
                    break;
                }
            }
            $result ??= basename($cwd);
            $project_root_cache[$cwd] = $result;
            return $result;
        };
    }

    /**
     * Sum nested usage counters without dropping nonnumeric fields.
     */
    private static function sumUsage(array $target, array $fragment): array
    {
        foreach ($fragment as $usage_key => $usage_value) {
            $target[$usage_key] = match (true) {
                is_array($usage_value) => self::sumUsage(
                    is_array($target[$usage_key] ?? null) ? $target[$usage_key] : [],
                    $usage_value
                ),
                is_numeric($usage_value) => (is_numeric($target[$usage_key] ?? null) ? $target[$usage_key] : 0) +
                    $usage_value,
                default => $usage_value
            };
        }
        return $target;
    }

    /**
     * Preserve upstream attempts separately from the downstream reply.
     */
    private static function proxyRequestSections(array $sections): array
    {
        $api_requests = [];
        $api_responses = [];
        $response = null;
        $other = [];
        foreach ($sections as $name => $lines) {
            if (in_array($name, ['REQUEST INFO', 'HEADERS', 'REQUEST BODY'], strict: true)) {
                continue;
            }
            if (preg_match('/^API REQUEST\s*\d*$/', $name)) {
                $block = self::parseProxyBlock($lines);
                $auth = [];
                foreach (explode(', ', $block['meta']['Auth'] ?? '') as $auth_pair) {
                    if (str_contains($auth_pair, '=')) {
                        [$auth_key, $auth_value] = explode('=', $auth_pair, limit: 2);
                        $auth[$auth_key] = $auth_value;
                    }
                }
                $api_requests[] = [
                    'time' => $block['time'],
                    'url' => $block['meta']['Upstream URL'] ?? null,
                    'method' => $block['meta']['HTTP Method'] ?? null,
                    'auth' => $auth,
                    'headers' => $block['headers'],
                    'body' => $block['body']
                ];
                continue;
            }
            if (preg_match('/^API RESPONSE\s*\d*$/', $name)) {
                $api_responses[] = self::parseProxyBlock($lines);
                continue;
            }
            if ($name === 'RESPONSE') {
                $response = self::parseProxyBlock($lines);
                continue;
            }
            $other[$name] = trim(implode("\n", $lines));
        }

        return [$api_requests, $api_responses, $response, $other];
    }

    /**
     * Retain partial usage even when a request has no final response.
     */
    private static function proxyRequestMetrics(array $api_responses, ?array $response, array $info): array
    {
        $usage = null;
        $usage_bodies = array_merge(array_map(static fn($api_response) => $api_response['body'], $api_responses), [
            $response['body'] ?? ''
        ]);
        foreach ($usage_bodies as $usage_body) {
            $usageMatches = [];
            if (!preg_match_all('/"usage"\s*:\s*(\{(?:[^{}]|(?1))*\})/', $usage_body, $usageMatches)) {
                continue;
            }
            $usageJsonMatches = $usageMatches[1] ?? [];
            if (!is_array($usageJsonMatches)) {
                continue;
            }
            foreach ($usageJsonMatches as $usage_json) {
                $fragment = json_decode($usage_json, associative: true);
                if (is_array($fragment)) {
                    $usage = self::mergeUsage($usage ?? [], $fragment);
                }
            }
        }

        $duration_in_ms = null;
        $started_at = self::parseRequestTime($info['Timestamp'] ?? null);
        $ended_at = self::parseRequestTime($api_responses !== [] ? end($api_responses)['time'] : null);
        if ($started_at !== null && $ended_at !== null) {
            $duration_in_ms = (int) round(($ended_at - $started_at) * 1000);
        }

        return [$usage, $duration_in_ms];
    }

    /**
     * Preserve repeated section headers to distinguish upstream retries.
     */
    private static function splitProxyLog(string $log_raw): array
    {
        $sections = [];
        $current = null;
        foreach (explode("\n", str_replace("\r\n", replace: "\n", subject: $log_raw)) as $line) {
            if (preg_match('/^=== (.+?) ===$/', trim($line), $matches)) {
                $current = $matches[1];
                $sections[$current] = [];
                continue;
            }
            if ($current !== null) {
                $sections[$current][] = $line;
            }
        }

        return $sections;
    }

    /**
     * Read rotated logs newest first, stopping at the lower time bound.
     */
    private static function proxyRequests(
        array $log_files,
        ?int $limit,
        array $log_times,
        int|false $date_until_time,
        int|false $date_from_time,
        bool $include_body
    ): array {
        $requests = [];
        foreach ($log_files as $log_file) {
            if ($limit !== null && count($requests) >= $limit) {
                break;
            }
            $file_time = $log_times[$log_file];
            if ($date_until_time !== false && $file_time > $date_until_time) {
                continue;
            }
            if ($date_from_time !== false && $file_time < $date_from_time) {
                break;
            }

            $log_raw = self::withLogFile($log_file, static fn() => file_get_contents($log_file));
            if ($log_raw === false) {
                continue;
            }

            $sections = self::splitProxyLog($log_raw);

            $info = self::parseProxyHeaders($sections['REQUEST INFO'] ?? []);
            $headers = self::parseProxyHeaders($sections['HEADERS'] ?? []);
            $request_body_raw = trim(implode("\n", $sections['REQUEST BODY'] ?? []));
            $request_body = json_decode($request_body_raw, associative: true) ?? $request_body_raw;

            $api_key = null;
            if (preg_match('/^Bearer\s+(.+)$/i', $headers['Authorization'] ?? '', $matches)) {
                $api_key = $matches[1];
            }
            $api_key ??= $headers['X-Api-Key'] ?? null;
            $forwarded_for = array_map('trim', explode(',', $headers['X-Forwarded-For'] ?? ''));

            [$api_requests, $api_responses, $response, $other] = self::proxyRequestSections($sections);

            [$usage, $duration_in_ms] = self::proxyRequestMetrics($api_responses, $response, $info);

            $result = [
                'file' => $log_file,
                'error' => str_starts_with(basename($log_file), 'error-'),
                'time' => $info['Timestamp'] ?? null,
                'url' => $info['URL'] ?? null,
                'method' => $info['Method'] ?? null,
                'info' => $info,
                'headers' => $headers,
                'ip' => $headers['Cf-Connecting-Ip'] ?? ($forwarded_for[0] ?? null) ?: null,
                'host' => $headers['X-Forwarded-Host'] ?? ($headers['Host'] ?? null),
                'user_agent' => $headers['User-Agent'] ?? null,
                'api_key' => $api_key,
                'model' => is_array($request_body) ? $request_body['model'] ?? null : null,
                'stream' => is_array($request_body) ? $request_body['stream'] ?? null : null,
                'request_body' => $request_body,
                'api_requests' => $api_requests,
                'api_responses' => $api_responses,
                'response' => [
                    'status' => $response['status'] ?? null,
                    'headers' => $response['headers'] ?? [],
                    'body' => $response['body'] ?? ''
                ],
                'other' => $other,
                'usage' => $usage,
                'duration_in_ms' => $duration_in_ms,
                'source' => 'proxy',
                'project' =>
                    ($referer = trim((string) ($headers['Referer'] ?? ($headers['Referrer'] ?? '')))) !== ''
                        ? basename($referer)
                        : null,
                'group_key' =>
                    'proxy|' .
                    (is_array($request_body) ? $request_body['model'] ?? '' : '') .
                    '|' .
                    self::requestPromptKey($request_body),
                'calls' => 1
            ];
            $result = self::filterProxyBody($result, $include_body);

            $requests[] = $result;
        }

        return $requests;
    }

    /**
     * Drop raw metadata even when the caller requests bodies.
     */
    private static function filterProxyBody(array $result, bool $include_body): array
    {
        if (!$include_body) {
            unset($result['request_body'], $result['response']['body']);
            foreach (array_keys($result['api_requests']) as $api_request_key) {
                unset($result['api_requests'][$api_request_key]['body']);
            }
            foreach ($result['api_responses'] as $api_response_key => $api_response) {
                unset($result['api_responses'][$api_response_key]['body']);
            }
        }
        foreach ($result['api_responses'] as $api_response_key => $api_response) {
            unset($result['api_responses'][$api_response_key]['meta']);
        }
        return $result;
    }

    /**
     * Use the same response shape for local and proxied requests.
     */
    private static function localRequestFactory(bool $include_body, \Closure $project_from_cwd): \Closure
    {
        return static function (
            string $file,
            string $time,
            ?string $model,
            array $usage,
            string $source,
            $user_prompt,
            ?string $cwd
        ) use ($include_body, $project_from_cwd): array {
            $body = $user_prompt !== null ? ['messages' => [['role' => 'user', 'content' => $user_prompt]]] : null;
            $project = $project_from_cwd($cwd);
            // group by the prompt when known; otherwise fall back to the session (file) so
            // unattributable tool-loop/subagent calls stay traceable per conversation, not one blob
            $prompt = self::requestPromptKey($body);
            $suffix = $prompt !== '' ? $prompt : 'session:' . basename($file);
            $result = [
                'file' => $file,
                'error' => false,
                'time' => $time,
                'url' => null,
                'method' => null,
                'info' => [],
                'headers' => [],
                'ip' => null,
                'host' => null,
                'user_agent' => $source,
                'api_key' => null,
                'model' => $model,
                'stream' => null,
                'request_body' => $body,
                'api_requests' => [],
                'api_responses' => [],
                'response' => ['status' => null, 'headers' => [], 'body' => ''],
                'other' => [],
                'usage' => $usage,
                'duration_in_ms' => null,
                'source' => $source,
                'project' => $project,
                'group_key' => $source . '|' . ($model ?? '') . '|' . $suffix,
                'calls' => 1
            ];
            if (!$include_body) {
                unset($result['request_body'], $result['response']['body']);
            }
            return $result;
        };
    }

    /**
     * Stream large session files instead of loading the complete history.
     */
    private static function readSessionLines(string $file): \Generator
    {
        $handle = fopen($file, mode: 'rb');
        if ($handle === false) {
            return;
        }
        try {
            while (($line = fgets($handle)) !== false) {
                yield rtrim($line, characters: "\r\n");
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Treat both requested time boundaries as inclusive.
     */
    private static function requestTimeRange(int|false $date_from_time, int|false $date_until_time): \Closure
    {
        return static function (?float $time_value) use ($date_from_time, $date_until_time): bool {
            if ($time_value === null) {
                return false;
            }
            if ($date_from_time !== false && $time_value < $date_from_time) {
                return false;
            }
            if ($date_until_time !== false && $time_value > $date_until_time) {
                return false;
            }
            return true;
        };
    }

    /**
     * Attribute assistant usage to the latest user entry in each session.
     */
    private static function appendClaudeRequests(
        array $session_homes,
        int $min_mtime,
        \Closure $in_range,
        \Closure $make_local,
        array &$requests
    ): void {
        $claude_files = [];
        $claude_dirs = array_merge(
            ['/root/.claude/projects', '/host/data/claude/projects'],
            array_map(static fn(string $home): string => $home . '/claude/projects', $session_homes)
        );
        foreach (array_unique(array_filter(array_map('realpath', $claude_dirs))) as $claude_dir) {
            $claude_files = array_merge($claude_files, glob($claude_dir . '/*/*.jsonl') ?: []);
        }
        foreach ($claude_files as $session_file) {
            if ((filemtime($session_file) ?: 0) < $min_mtime) {
                continue;
            }
            $last_user = null;
            $cwd = null;
            foreach (self::readSessionLines($session_file) as $line) {
                if ($line === '' || $line[0] !== '{') {
                    continue;
                }
                $entry = json_decode($line, associative: true);
                if (!is_array($entry)) {
                    continue;
                }
                if (($entry['cwd'] ?? '') !== '') {
                    $cwd = (string) $entry['cwd'];
                }
                $type = $entry['type'] ?? '';
                if ($type === 'user') {
                    // role "user" also covers tool_result entries, which aren't real prompts;
                    // only keep genuine human input so the turn stays attributed to its prompt
                    $content = $entry['message']['content'] ?? null;
                    if (is_string($content) && trim($content) !== '') {
                        $last_user = $content;
                    }

                    if (is_array($content)) {
                        foreach ($content as $part) {
                            if (
                                (is_string($part) && trim($part) !== '') ||
                                (is_array($part) && ($part['type'] ?? '') === 'text')
                            ) {
                                $last_user = $content;
                                break;
                            }
                        }
                    }

                    continue;
                }
                if ($type !== 'assistant' || !is_array($entry['message']['usage'] ?? null)) {
                    continue;
                }
                // claude code injects synthetic assistant messages (e.g. "you've hit your session
                // limit") with a "<synthetic>" model and zero tokens — not real api calls, skip them
                if (($entry['message']['model'] ?? '') === '<synthetic>') {
                    continue;
                }
                $time = (string) ($entry['timestamp'] ?? '');
                if (!$in_range(self::parseRequestTime($time))) {
                    continue;
                }
                $entry_usage = $entry['message']['usage'];
                $requests[] = $make_local(
                    $session_file,
                    $time,
                    $entry['message']['model'] ?? null,
                    [
                        'input_tokens' => (int) ($entry_usage['input_tokens'] ?? 0),
                        'output_tokens' => (int) ($entry_usage['output_tokens'] ?? 0),
                        'cache_read_input_tokens' => (int) ($entry_usage['cache_read_input_tokens'] ?? 0),
                        'cache_creation_input_tokens' => (int) ($entry_usage['cache_creation_input_tokens'] ?? 0)
                    ],
                    source: 'claude-code',
                    user_prompt: $last_user,
                    cwd: $cwd
                );
            }
        }
    }

    /**
     * Use turn deltas rather than cumulative session totals.
     */
    private static function appendCodexRequests(
        array $session_homes,
        int $min_mtime,
        \Closure $in_range,
        \Closure $make_local,
        array &$requests
    ): void {
        $codex_files = [];
        $codex_dirs = array_merge(
            ['/root/.codex/sessions', '/host/data/codex/sessions'],
            array_map(static fn(string $home): string => $home . '/codex/sessions', $session_homes)
        );
        foreach (array_unique(array_filter(array_map('realpath', $codex_dirs))) as $codex_dir) {
            $codex_files = array_merge($codex_files, glob($codex_dir . '/*/*/*/rollout-*.jsonl') ?: []);
        }
        foreach ($codex_files as $session_file) {
            if ((filemtime($session_file) ?: 0) < $min_mtime) {
                continue;
            }
            // one row per token_count event (= one API request). summing every request's
            // last_token_usage matches the session's cumulative total_token_usage exactly,
            // so no tokens are lost (a per-turn collapse would drop the intermediate requests).
            $model = null;
            $last_user = null;
            $cwd = null;
            foreach (self::readSessionLines($session_file) as $line) {
                if ($line === '' || $line[0] !== '{') {
                    continue;
                }
                $entry = json_decode($line, associative: true);
                if (!is_array($entry)) {
                    continue;
                }
                $payload = $entry['payload'] ?? [];
                if (($payload['cwd'] ?? '') !== '') {
                    $cwd = (string) $payload['cwd'];
                }
                if (($entry['type'] ?? '') === 'turn_context' && isset($payload['model'])) {
                    $model = (string) $payload['model'];
                }
                $payload_type = $payload['type'] ?? '';
                if ($payload_type === 'user_message' && is_string($payload['message'] ?? null)) {
                    $last_user = $payload['message'];
                }
                if ($payload_type !== 'token_count' || !is_array($payload['info']['last_token_usage'] ?? null)) {
                    continue;
                }
                $time = (string) ($entry['timestamp'] ?? '');
                if (!$in_range(self::parseRequestTime($time))) {
                    continue;
                }
                $last = $payload['info']['last_token_usage'];
                $requests[] = $make_local(
                    $session_file,
                    $time,
                    $model,
                    [
                        'input_tokens' => (int) ($last['input_tokens'] ?? 0),
                        'output_tokens' => (int) ($last['output_tokens'] ?? 0),
                        'cache_read_input_tokens' => (int) ($last['cached_input_tokens'] ?? 0)
                    ],
                    source: 'codex',
                    user_prompt: $last_user,
                    cwd: $cwd
                );
            }
        }
    }

    /**
     * Keep the native provider prefix even for nested model names.
     */
    private static function appendPiRequests(
        array $session_homes,
        int $min_mtime,
        \Closure $in_range,
        \Closure $make_local,
        array &$requests
    ): void {
        $piDirectories = array_merge(
            [(getenv('PI_CODING_AGENT_DIR') ?: (getenv('HOME') ?: '/root') . '/.pi/agent') . '/sessions'],
            array_map(static fn(string $home): string => $home . '/pi/sessions', $session_homes)
        );
        foreach (array_unique(array_filter(array_map('realpath', $piDirectories))) as $directory) {
            foreach (glob($directory . '/*/*.jsonl') ?: [] as $file) {
                if ((filemtime($file) ?: 0) < $min_mtime) {
                    continue;
                }
                $session = null;
                $cwd = null;
                $prompt = null;
                foreach (self::readSessionLines($file) as $line) {
                    $entry = json_decode($line, associative: true);
                    if (($entry['type'] ?? null) === 'session') {
                        $session = $entry['id'] ?? null;
                        $cwd = $entry['cwd'] ?? null;
                        continue;
                    }
                    $message = $entry['message'] ?? [];
                    if (($message['role'] ?? null) === 'user') {
                        $prompt = $message['content'] ?? null;
                        continue;
                    }
                    if (
                        ($message['role'] ?? null) !== 'assistant' ||
                        !isset($message['usage'], $message['provider'], $message['model'], $entry['timestamp']) ||
                        !$in_range(self::parseRequestTime($entry['timestamp']))
                    ) {
                        continue;
                    }
                    $usage = $message['usage'];
                    $request = $make_local(
                        $file,
                        $entry['timestamp'],
                        $message['provider'] . '/' . $message['model'],
                        [
                            'input_tokens' => $usage['input'] ?? 0,
                            'output_tokens' => $usage['output'] ?? 0,
                            'cache_read_input_tokens' => $usage['cacheRead'] ?? 0,
                            'cache_creation_input_tokens' => $usage['cacheWrite'] ?? 0,
                            'costs' => $usage['cost']['total'] ?? null
                        ],
                        source: 'pi',
                        user_prompt: $prompt,
                        cwd: $cwd
                    );
                    $request['error'] = ($message['stopReason'] ?? null) === 'error';
                    $request['session_id'] = $session;
                    $request['native_provider'] = $message['provider'];
                    $request['native_model_id'] = $message['model'];
                    $requests[] = $request;
                }
            }
        }
    }

    /**
     * Avoid attributing a session total to a partial date range.
     */
    private static function appendHermesRequests(
        array $session_homes,
        \Closure $in_range,
        \Closure $make_local,
        array &$requests
    ): void {
        // Hermes records totals per session, route and task, not individual inference timestamps.
        $hermesDatabases = array_merge(
            [(getenv('HERMES_HOME') ?: (getenv('HOME') ?: '/root') . '/.hermes') . '/state.db'],
            array_map(static fn(string $home): string => $home . '/hermes/state.db', $session_homes)
        );
        foreach (array_unique(array_filter(array_map('realpath', $hermesDatabases))) as $database) {
            try {
                $connection = new \PDO('sqlite:' . $database);
                $connection->exec('PRAGMA query_only = ON');
                $rows = $connection->query(
                    'SELECT u.*, s.cwd FROM session_model_usage u JOIN sessions s ON s.id = u.session_id
             WHERE u.api_call_count > 0 ORDER BY u.last_seen DESC'
                );
                foreach ($rows as $row) {
                    if (!$in_range((float) $row['last_seen']) || !$in_range((float) $row['first_seen'])) {
                        continue;
                    }
                    $request = $make_local(
                        $database,
                        date(\DateTimeInterface::ATOM, (int) $row['last_seen']),
                        ltrim($row['billing_provider'] . '/' . $row['model'], characters: '/'),
                        [
                            'input_tokens' => (int) $row['input_tokens'],
                            'output_tokens' => (int) $row['output_tokens'],
                            'cache_read_input_tokens' => (int) $row['cache_read_tokens'],
                            'cache_creation_input_tokens' => (int) $row['cache_write_tokens'],
                            'reasoning_tokens' => (int) $row['reasoning_tokens'],
                            'costs' => $row['actual_cost_usd'] ?? $row['estimated_cost_usd']
                        ],
                        source: 'hermes',
                        user_prompt: null,
                        cwd: $row['cwd']
                    );
                    $request['file'] = null;
                    $request['session_id'] = $row['session_id'];
                    $request['native_provider'] = $row['billing_provider'];
                    $request['native_model_id'] = $row['model'];
                    $request['calls'] = (int) $row['api_call_count'];
                    $request['group_key'] .= '|' . $row['session_id'];
                    $request['usage_scope'] = 'session_model';
                    $requests[] = $request;
                }
            } catch (\PDOException) {
                continue;
            }
        }
    }

    /**
     * Account for the two native message schemas.
     */
    private static function openCodeUsageQuery(
        \PDO $connection,
        int|false $date_from_time,
        int|false $date_until_time,
        int $min_mtime,
        ?int $source_limit
    ): \PDOStatement {
        $v2 = $connection->query("SELECT 1 FROM sqlite_master WHERE name = 'session_message'")->fetchColumn() !== false;
        $messages = self::openCodeMessageTable($v2);
        $sessions = $v2 ? 'session_v2' : 'session';
        $userPart = $v2
            ? "SELECT u.data FROM session_message u
                       WHERE u.session_id = m.session_id AND u.seq < m.seq AND u.type = 'user'
                       ORDER BY u.seq DESC LIMIT 1"
            : "SELECT p.data FROM part p
                       WHERE p.message_id = json_extract(m.data, '$.parentID')
                         AND json_extract(p.data, '$.type') = 'text'
                       ORDER BY p.time_created ASC LIMIT 1";
        $where = [
            "json_extract(m.data, '$.role') = 'assistant'",
            "json_extract(m.data, '$.providerID') IN ('opencode-go', 'synthetic', 'openrouter')"
        ];
        $parameters = [];
        if ($date_from_time !== false) {
            $where[] = 'm.time_created >= :time_from';
            $parameters['time_from'] = (int) floor($date_from_time * 1000);
        }
        if ($date_until_time !== false) {
            $where[] = 'm.time_created <= :time_until';
            $parameters['time_until'] = (int) floor($date_until_time * 1000);
        }
        if ($date_from_time === false) {
            $where[] = 'm.time_created >= :recent_time';
            $parameters['recent_time'] = (int) floor($min_mtime * 1000);
        }
        $row_limit = $source_limit !== null ? ' LIMIT ' . max(0, $source_limit) : '';
        $row_order = $source_limit !== null ? 'DESC' : 'ASC';
        $statement = $connection->prepare(
            "SELECT m.id, m.session_id, m.time_created, m.data, s.directory,
                        ({$userPart}) AS user_part
                     FROM {$messages} m
                     INNER JOIN {$sessions} s ON s.id = m.session_id
                     WHERE " .
                implode(' AND ', $where) .
                '
                     ORDER BY m.time_created ' .
                $row_order .
                $row_limit
        );
        $statement->execute($parameters);

        return $statement;
    }

    /**
     * Read only assistant usage from the selected databases.
     */
    private static function appendOpenCodeRequests(
        array $session_homes,
        int|false $date_from_time,
        int|false $date_until_time,
        int $min_mtime,
        ?int $source_limit,
        \Closure $make_local,
        array &$requests
    ): void {
        $opencode_databases = array_merge(
            [self::getOpenCodeDatabasePath()],
            array_map(static fn(string $home): string => $home . '/opencode/data/opencode/opencode.db', $session_homes)
        );
        $opencode_databases = array_unique(
            array_filter(
                array_map(
                    static fn(?string $path): string|false => $path !== null ? realpath($path) : false,
                    $opencode_databases
                )
            )
        );
        foreach ($opencode_databases as $opencode_database) {
            try {
                $connection = new \PDO(
                    'sqlite:' . $opencode_database,
                    options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
                );
                $statement = self::openCodeUsageQuery(
                    $connection,
                    $date_from_time,
                    $date_until_time,
                    $min_mtime,
                    $source_limit
                );

                foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $entry) {
                    $data = json_decode((string) ($entry['data'] ?? ''), associative: true);
                    if (!is_array($data)) {
                        continue;
                    }
                    $user_part = json_decode((string) ($entry['user_part'] ?? ''), associative: true);
                    $tokens = is_array($data['tokens'] ?? null) ? $data['tokens'] : [];
                    $cache = is_array($tokens['cache'] ?? null) ? $tokens['cache'] : [];
                    $request = $make_local(
                        $opencode_database,
                        date(\DateTimeInterface::ATOM, (int) floor((float) $entry['time_created'] / 1000)),
                        in_array($data['providerID'] ?? null, ['synthetic', 'openrouter'], strict: true) &&
                        isset($data['modelID'])
                            ? $data['providerID'] . '/' . $data['modelID']
                            : $data['modelID'] ?? null,
                        [
                            'input_tokens' => (int) ($tokens['input'] ?? 0),
                            'output_tokens' => (int) ($tokens['output'] ?? 0),
                            'cache_read_input_tokens' => (int) ($cache['read'] ?? 0),
                            'cache_creation_input_tokens' => (int) ($cache['write'] ?? 0),
                            'costs' => (float) ($data['cost'] ?? 0)
                        ],
                        source: 'opencode',
                        user_prompt: is_array($user_part) ? $user_part['text'] ?? null : null,
                        cwd: isset($entry['directory']) ? (string) $entry['directory'] : null
                    );
                    if ($data['providerID'] === 'openrouter') {
                        $request['native_provider'] = $data['providerID'];
                        $request['native_model_id'] = $data['modelID'] ?? null;
                        $request['usage']['reasoning_tokens'] = (int) ($tokens['reasoning'] ?? 0);
                        $request['usage']['total_tokens'] = isset($tokens['total']) ? (int) $tokens['total'] : null;
                        $request['usage']['costs'] = is_numeric($data['cost'] ?? null) ? (float) $data['cost'] : null;
                    }
                    $request['file'] = null;
                    $request['session_id'] = (string) ($entry['session_id'] ?? '');
                    $started_at = (int) ($data['time']['created'] ?? 0);
                    $completed_at = (int) ($data['time']['completed'] ?? 0);
                    $request['duration_in_ms'] = $completed_at > $started_at ? $completed_at - $started_at : null;
                    $requests[] = $request;
                }
            } catch (\PDOException) {
                continue;
            }
        }
    }

    /**
     * Decode only the wire types used by the local conversation store.
     */
    private static function readProtobufFields(string $data): ?array
    {
        $fields = [];
        $offset = 0;
        $length = strlen($data);
        $varint = static function () use ($data, $length, &$offset): ?int {
            $value = 0;
            for ($shift = 0; $offset < $length && $shift < 64; $shift += 7) {
                $byte = ord($data[$offset++]);
                $value |= ($byte & 0x7f) << $shift;
                if ($byte < 0x80) {
                    return $value;
                }
            }
            return null;
        };
        while ($offset < $length) {
            $key = $varint();
            if ($key === null || $key >> 3 === 0) {
                return null;
            }
            $value = match ($key & 7) {
                0 => $varint(),
                1 => $offset + 8 <= $length ? substr($data, ($offset += 8) - 8, length: 8) : null,
                2 => ($size = $varint()) !== null && $offset + $size <= $length
                    ? substr($data, ($offset += $size) - $size, $size)
                    : null,
                5 => $offset + 4 <= $length ? substr($data, ($offset += 4) - 4, length: 4) : null,
                default => null
            };
            if ($value === null) {
                return null;
            }
            $fields[$key >> 3][] = $value;
        }
        return $fields;
    }

    /**
     * Deduplicate shared directories by their canonical paths.
     */
    private static function antigravityDatabases(array $session_homes): array
    {
        $home = rtrim((string) getenv('HOME'), characters: '/');
        $antigravity_homes = array_merge(
            [$home . '/.gemini', '/root/.gemini'],
            glob($home . '/.gemini/aihelper/*/.gemini', GLOB_ONLYDIR) ?: [],
            glob('/root/.gemini/aihelper/*/.gemini', GLOB_ONLYDIR) ?: [],
            array_map(static fn(string $session_home): string => $session_home . '/antigravity/.gemini', $session_homes)
        );
        $antigravity_databases = [];
        foreach (array_unique(array_filter(array_map('realpath', $antigravity_homes))) as $antigravity_home) {
            foreach (glob($antigravity_home . '/antigravity-cli/conversations/*.db') ?: [] as $database) {
                $antigravity_databases[$database] = $antigravity_home . '/antigravity-cli/conversation_summaries.db';
            }
        }

        return $antigravity_databases;
    }

    /**
     * Match conversation steps to their generation metadata.
     */
    private static function appendAntigravityRequests(
        array $session_homes,
        int $min_mtime,
        \Closure $in_range,
        \Closure $make_local,
        array &$requests
    ): void {
        $antigravity_databases = self::antigravityDatabases($session_homes);

        foreach ($antigravity_databases as $antigravity_database => $summaries_database) {
            if ((filemtime($antigravity_database) ?: 0) < $min_mtime) {
                continue;
            }
            try {
                $connection = new \PDO(
                    'sqlite:' . $antigravity_database,
                    options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
                );
                $conversation_id = basename($antigravity_database, suffix: '.db');
                $model_names = self::antigravityModelNames($connection);

                $cwd = null;
                if (is_file($summaries_database)) {
                    $summaries = new \PDO(
                        'sqlite:' . $summaries_database,
                        options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
                    );
                    $statement = $summaries->prepare(
                        'SELECT workspace_uris FROM conversation_summaries WHERE conversation_id = :id'
                    );
                    $statement->execute(['id' => $conversation_id]);
                    $workspace = json_decode((string) $statement->fetchColumn(), associative: true)[0] ?? null;
                    $cwd = is_string($workspace)
                        ? rawurldecode((string) preg_replace('#^file://#', replacement: '', subject: $workspace))
                        : null;
                    $statement = null;
                    $summaries = null;
                }
                $last_user = null;
                $steps = $connection->query('SELECT step_type, metadata, step_payload FROM steps ORDER BY idx');
                foreach ($steps as $step) {
                    // step type 14 is the user input, its text sits in field 19.2 of the payload
                    if ((int) $step['step_type'] === 14) {
                        $payload = self::readProtobufFields((string) $step['step_payload']);
                        $input = $payload !== null ? self::readProtobufFields((string) ($payload[19][0] ?? '')) : null;
                        if (is_string($input[2][0] ?? null) && trim($input[2][0]) !== '') {
                            $last_user = $input[2][0];
                        }
                        continue;
                    }
                    if ((int) $step['step_type'] !== 15) {
                        continue;
                    }
                    $metadata = self::readProtobufFields((string) $step['metadata']);
                    $created = $metadata !== null ? self::readProtobufFields((string) ($metadata[1][0] ?? '')) : null;
                    $usage = $metadata !== null ? self::readProtobufFields((string) ($metadata[9][0] ?? '')) : null;
                    if (!is_int($created[1][0] ?? null) || $usage === null || !$in_range((float) $created[1][0])) {
                        continue;
                    }
                    $model = is_int($usage[1][0] ?? null) ? $model_names[$usage[1][0]] ?? null : null;
                    $request = $make_local(
                        $antigravity_database,
                        date(\DateTimeInterface::ATOM, $created[1][0]),
                        $model ?? (array_values($model_names)[0] ?? null),
                        [
                            'input_tokens' => (int) ($usage[2][0] ?? 0),
                            'output_tokens' => (int) ($usage[3][0] ?? 0),
                            'cache_read_input_tokens' => (int) ($usage[5][0] ?? 0),
                            'thinking_tokens' => (int) ($usage[9][0] ?? 0)
                        ],
                        source: 'antigravity',
                        user_prompt: $last_user,
                        cwd: $cwd
                    );
                    $request['session_id'] = $conversation_id;
                    // the readable transcript instead of the binary database, where the cli keeps one
                    $transcript =
                        dirname($antigravity_database, levels: 2) .
                        '/brain/' .
                        $conversation_id .
                        '/.system_generated/logs/transcript.jsonl';
                    if (is_file($transcript)) {
                        $request['file'] = $transcript;
                    }
                    $requests[] = $request;
                }
                $connection = null;
            } catch (\PDOException) {
                continue;
            }
        }
    }

    /**
     * Resolve step IDs using the generation metadata in the same conversation.
     */
    private static function antigravityModelNames(\PDO $connection): array
    {
        // the steps only carry an enum of the model, its name is recorded with the generation
        $model_names = [];
        foreach ($connection->query('SELECT data FROM gen_metadata')->fetchAll(\PDO::FETCH_COLUMN) as $blob) {
            $generation = self::readProtobufFields((string) $blob);
            $call = $generation !== null ? self::readProtobufFields((string) ($generation[1][0] ?? '')) : null;
            $call_usage = $call !== null ? self::readProtobufFields((string) ($call[4][0] ?? '')) : null;
            if (is_string($call[19][0] ?? null) && is_int($call_usage[1][0] ?? null)) {
                $model_names[$call_usage[1][0]] = $call[19][0];
            }
        }
        return $model_names;
    }

    /**
     * Apply the final limit only after grouping and sorting across all sources.
     */
    private static function groupCliRequests(array $requests, bool $group_by, ?int $limit): array
    {
        // group_by=true: collapse calls into one row, summing tokens and counting the calls (no
        // tokens lost). always group by project — the working directory (cwd) for local calls
        // (claude-code/codex, always known), the Referer for proxy calls (cliproxyapi); proxy
        // calls without a Referer have no project and fall back to the (short) prompt.
        if ($group_by) {
            $grouped = [];
            foreach ($requests as $row) {
                $perModel =
                    ($row['native_provider'] ?? null) === 'openrouter' ||
                    in_array($row['source'] ?? null, ['pi', 'hermes'], strict: true);
                $key = $row['group_key'] ?? '';
                if (($row['project'] ?? '') !== '') {
                    $key = ($row['source'] ?? 'proxy') . '|project:' . $row['project'];
                    if ($perModel) {
                        $key .= '|model:' . $row['model'];
                    }
                }

                if (!isset($grouped[$key])) {
                    $grouped[$key] = $row;
                    continue;
                }
                $unknownCost =
                    $perModel && (!isset($grouped[$key]['usage']['costs']) || !isset($row['usage']['costs']));
                $grouped[$key]['usage'] = self::sumUsage(
                    is_array($grouped[$key]['usage'] ?? null) ? $grouped[$key]['usage'] : [],
                    is_array($row['usage'] ?? null) ? $row['usage'] : []
                );
                if ($unknownCost) {
                    $grouped[$key]['usage']['costs'] = null;
                }
                $grouped[$key]['calls'] = ($grouped[$key]['calls'] ?? 1) + ($row['calls'] ?? 1);
                if (
                    (self::parseRequestTime($row['time'] ?? null) ?? 0) >
                    (self::parseRequestTime($grouped[$key]['time'] ?? null) ?? 0)
                ) {
                    $grouped[$key]['time'] = $row['time'];
                }
                // the kept (first) row can be a tail-truncated call with no model/prompt — fill those
                // from a later row in the group so the collapsed row still shows a real model and prompt
                if (($grouped[$key]['model'] ?? '') === '' && ($row['model'] ?? '') !== '') {
                    $grouped[$key]['model'] = $row['model'];
                }
                if (!($grouped[$key]['request_body'] ?? false) && ($row['request_body'] ?? false)) {
                    $grouped[$key]['request_body'] = $row['request_body'];
                }
            }
            $requests = array_values($grouped);
        }

        // merge newest-first across all sources and re-apply the limit
        usort(
            $requests,
            static fn($a, $b) => (self::parseRequestTime($b['time'] ?? null) ?? 0) <=>
                (self::parseRequestTime($a['time'] ?? null) ?? 0)
        );
        if ($limit !== null) {
            $requests = array_slice($requests, offset: 0, length: $limit);
        }

        return $requests;
    }

    public static function purgeCliApiRequestLogs(?string $date_from = null, ?string $date_until = null): array
    {
        $date_from_time = $date_from !== null ? strtotime($date_from) : false;
        $date_until_time = $date_until !== null ? strtotime($date_until) : false;
        $deleted = [];
        $bytes = 0;
        foreach (static::getCliProxyLogDirs() as $dir) {
            foreach (glob($dir . '/*.log') ?: [] as $file) {
                // the request timestamp sits in the file head, above the body
                $timestamp = null;
                $handle = self::withLogFile($file, static fn() => fopen($file, mode: 'r'));
                if ($handle !== false) {
                    while (($line = fgets($handle)) !== false) {
                        if (str_starts_with($line, '=== REQUEST BODY ===')) {
                            break;
                        }
                        if (str_starts_with($line, 'Timestamp:')) {
                            $timestamp = strtotime(trim(substr($line, offset: 10))) ?: null;
                            break;
                        }
                    }
                    fclose($handle);
                }
                $timestamp ??= filemtime($file) ?: 0;
                if ($date_from_time !== false && $timestamp < $date_from_time) {
                    continue;
                }
                if ($date_until_time !== false && $timestamp > $date_until_time) {
                    continue;
                }
                $size = filesize($file) ?: 0;
                if (!self::withLogFile($file, static fn() => unlink($file))) {
                    continue;
                }
                $deleted[] = $file;
                $bytes += $size;
            }
        }
        return ['count' => count($deleted), 'bytes' => $bytes, 'files' => $deleted];
    }

    protected function fetchModelsDevApi(): ?object
    {
        static $api = null,
            $expires = 0;
        if (time() < $expires) {
            return $api;
        }
        $cache_file = sys_get_temp_dir() . '/aihelper-modelsdev.json';
        $ttl_seconds = 86_400;
        $fetch_timeout = 10;
        if (is_file($cache_file) && time() - filemtime($cache_file) < $ttl_seconds) {
            $cached = json_decode((string) file_get_contents($cache_file));
            if (is_object($cached)) {
                $expires = filemtime($cache_file) + $ttl_seconds;
                return $api = $cached;
            }
        }
        $response = __::curl(url: 'https://models.dev/api.json', method: 'GET', timeout: $fetch_timeout);
        $fresh = $response->result ?? null;
        if (($response->status ?? null) === 200 && is_object($fresh) && isset($fresh->openai->models)) {
            $expires = time() + $ttl_seconds;
            // atomic write so a concurrent reader never sees a half-written file
            $tmp = $cache_file . '.' . getmypid() . '.tmp';
            if (file_put_contents($tmp, json_encode($fresh)) !== false) {
                rename($tmp, $cache_file);
            }
            return $api = $fresh;
        }
        $expires = time() + 60;
        // network failed: serve a stale cache if one exists rather than nothing
        if (is_file($cache_file)) {
            $cached = json_decode((string) file_get_contents($cache_file));
            if (is_object($cached)) {
                return $api = $cached;
            }
        }
        return null;
    }

    public function fetchModelsFromModelsDev(): array
    {
        $provider = $this->name;
        return $provider === null ? [] : $this->fetchModelsDevProvider($provider);
    }

    /**
     * Map metadata for an upstream provider even when it is used through a harness.
     */
    protected function fetchModelsDevProvider(string $provider): array
    {
        if ($provider === 'openrouter' && !($this instanceof ai_sdk_harness)) {
            return [];
        }

        $result = $this->fetchModelsDevApi();
        if (!is_object($result) || !__::x($result->{$provider}->models ?? null)) {
            return [];
        }

        $models = [];
        $default_candidates = [];
        $required_input_modalities = [];
        if (in_array($provider, ['anthropic', 'google', 'openai', 'openrouter'], strict: true)) {
            $required_input_modalities = ['image', 'pdf'];
        }
        if ($provider === 'xai') {
            $required_input_modalities = ['image'];
        }
        foreach (array_values((array) $result->{$provider}->models) as $model) {
            if (!__::x($model->id ?? null)) {
                continue;
            }

            $family = (string) ($model->family ?? '');
            $searchable_name = strtolower($model->id . ' ' . ($model->name ?? '') . ' ' . $family);
            if (
                str_contains($searchable_name, 'embedding') ||
                str_contains($searchable_name, 'embed') ||
                str_contains($searchable_name, 'moderation') ||
                str_contains($searchable_name, 'rerank') ||
                str_contains($searchable_name, 'safety') ||
                str_contains($searchable_name, 'guard') ||
                $family === 'bge'
            ) {
                continue;
            }

            $input_modalities = array_values((array) ($model->modalities->input ?? []));
            $output_modalities = array_values((array) ($model->modalities->output ?? []));
            [$efforts, $supports_reasoning_control, $effort_budget_min, $effort_budget_max] = $this->catalogReasoning(
                $model
            );
            $cost = $model->cost ?? null;
            $model_date = (string) ($model->release_date ?? ($model->last_updated ?? ''));
            $model_key = count($models);
            $models[] = [
                'name' => $model->id,
                'context_length' => (int) ($model->limit->context ?? 128_000),
                'max_output_tokens' => (int) ($model->limit->output ?? 16_384),
                'costs' => [
                    'input' => is_numeric($cost->input ?? null) ? (float) $cost->input / 1_000_000 : null,
                    'input_cached' => is_numeric($cost->cache_read ?? null)
                        ? (float) $cost->cache_read / 1_000_000
                        : null,
                    'output' => is_numeric($cost->output ?? null) ? (float) $cost->output / 1_000_000 : null,
                    ...is_numeric($cost->cache_write ?? null)
                        ? ['input_cache_write' => (float) $cost->cache_write / 1_000_000]
                        : []
                ],
                'supports_temperature' => (bool) ($model->temperature ?? true),
                'supports_tools' => (bool) ($model->tool_call ?? true),
                'supports_text_to_image' => in_array('image', $output_modalities, strict: true),
                'supports_text_to_audio' => in_array('audio', $output_modalities, strict: true),
                'supports_image_to_text' => in_array('image', $input_modalities, strict: true),
                'supports_audio_to_text' =>
                    $provider !== 'openrouter' && in_array('audio', $input_modalities, strict: true),
                'supports_effort' => (bool) ($model->reasoning ?? false) && $supports_reasoning_control,
                'efforts' => $efforts,
                'effort_budget_min' => $effort_budget_min,
                'effort_budget_max' => $effort_budget_max,
                'open_weights' => (bool) ($model->open_weights ?? false),
                'default' => false,
                'test' => false
            ];
            $this->collectCatalogCandidate(
                $model,
                $input_modalities,
                $output_modalities,
                $required_input_modalities,
                $model_key,
                $model_date,
                $cost,
                $default_candidates
            );
        }

        return $this->selectCatalogDefault($models, $default_candidates);
    }

    /**
     * Only advertise effort control when the provider exposes a matching option.
     */
    private function catalogReasoning(object $model): array
    {
        $efforts = [];
        $supports_reasoning_control = false;
        $effort_budget_min = null;
        $effort_budget_max = null;
        foreach ((array) ($model->reasoning_options ?? []) as $reasoning_option) {
            if (in_array($reasoning_option->type ?? null, ['budget_tokens', 'toggle'], strict: true)) {
                $supports_reasoning_control = true;
            }
            if (($reasoning_option->type ?? null) === 'budget_tokens') {
                if (isset($reasoning_option->min) && is_numeric($reasoning_option->min)) {
                    $effort_budget_min = (int) $reasoning_option->min;
                }
                if (isset($reasoning_option->max) && is_numeric($reasoning_option->max)) {
                    $effort_budget_max = (int) $reasoning_option->max;
                }
            }
            if (($reasoning_option->type ?? null) !== 'effort' || !is_array($reasoning_option->values ?? null)) {
                continue;
            }
            $efforts = array_values(
                array_filter(
                    (array) $reasoning_option->values,
                    fn($value) => is_string($value) && in_array($value, $this->getEffortValues(), strict: true)
                )
            );
            $supports_reasoning_control = true;
        }
        if ($efforts === [] && $supports_reasoning_control) {
            $efforts = $this->getEffortValues();
        }

        return [$efforts, $supports_reasoning_control, $effort_budget_min, $effort_budget_max];
    }

    /**
     * Prefer an inexpensive default among the most recent eligible models.
     */
    private function selectCatalogDefault(array $models, array $default_candidates): array
    {
        if ($models === []) {
            return [];
        }

        if ($default_candidates === []) {
            $default_candidates[] = ['key' => 0, 'date' => '', 'price' => \PHP_FLOAT_MAX];
        }
        usort($default_candidates, static fn($a, $b) => strcmp($b['date'], $a['date']));

        $default_candidates = array_slice($default_candidates, offset: 0, length: 10);
        $priced_default_candidates = array_values(
            array_filter(
                $default_candidates,
                static fn($candidate) => $candidate['price'] > 0 && $candidate['price'] < \PHP_FLOAT_MAX
            )
        );
        if ($priced_default_candidates !== []) {
            $default_candidates = $priced_default_candidates;
        }
        usort($default_candidates, static fn($a, $b) => $a['price'] <=> $b['price']);

        $models[$default_candidates[0]['key']]['default'] = true;
        $models[$default_candidates[0]['key']]['test'] = true;

        return $models;
    }

    /**
     * Exclude aliases and models missing a required modality.
     */
    private function collectCatalogCandidate(
        object $model,
        array $input_modalities,
        array $output_modalities,
        array $required_input_modalities,
        int $model_key,
        string $model_date,
        mixed $cost,
        array &$default_candidates
    ): void {
        $matches_required_input_modalities = true;
        foreach ($required_input_modalities as $required_input_modality) {
            if (in_array($required_input_modality, $input_modalities, strict: true)) {
                continue;
            }
            $matches_required_input_modalities = false;
            break;
        }
        if (
            $matches_required_input_modalities &&
            !str_starts_with($model->id, '~') &&
            in_array('text', $input_modalities, strict: true) &&
            in_array('text', $output_modalities, strict: true) &&
            (bool) ($model->tool_call ?? true)
        ) {
            $default_candidates[] = [
                'key' => $model_key,
                'date' => $model_date,
                'price' =>
                    isset($cost->input) || isset($cost->output)
                        ? ((float) ($cost->input ?? 0)) + ((float) ($cost->output ?? 0))
                        : \PHP_FLOAT_MAX
            ];
        }
    }

    /**
     * Keep empty responses invalid unless the transport verifies a silent completion.
     */
    protected function acceptsEmptyResponse(): bool
    {
        return false;
    }

    /**
     * Whether another attempt can safely submit the same user turn.
     */
    protected function retriesWholeRequest(): bool
    {
        return true;
    }

    public function ask(?string $prompt = null, mixed $files = null): array
    {
        $this->stream_event_sequence = 0;
        $this->stream_reasoning_id = null;
        $this->stream_text_id = null;
        $this->stream_text_blocks = [];
        $this->stream_text_phases = [];
        $this->transcript_states = [];
        $this->transcript_labels = [];
        $this->autoCompactSession();
        $this->stubOversizedFileBlocks();
        $this->stream_text_emitted_since_tool = false;
        $this->aborted = false;
        $return = ['response' => null, 'success' => false, 'costs' => 0.0];
        $max_tries = $this->max_tries;
        $extra_mcp_startup_retries = max(0, 2 - $this->max_tries);
        $extra_transient_retries = max(0, 3 - $this->max_tries);
        $extra_availability_retries = max(0, 9 - $this->max_tries);
        $mcp_startup_retry = false;
        $transient_retry = false;
        $availability_retry = false;
        $attempt = 0;
        while ($return['success'] === false && $max_tries > 0 && $this->aborted === false) {
            $return = $this->requestAttempt(
                $attempt,
                $transient_retry,
                $availability_retry,
                $max_tries,
                $mcp_startup_retry,
                $return,
                $prompt,
                $files
            );
            if (!$this->retriesWholeRequest()) {
                break;
            }
            $retryResponse = $this->classifyRetry($return, $transient_retry, $mcp_startup_retry, $availability_retry);
            if ($mcp_startup_retry) {
                if ($extra_mcp_startup_retries > 0) {
                    $extra_mcp_startup_retries--;
                    $max_tries++;
                }
            }
            if (!$mcp_startup_retry && $availability_retry) {
                $maximum_availability_tries =
                    str_contains($retryResponse, 'auth_unavailable') ||
                    str_contains($retryResponse, 'no auth available')
                        ? 3
                        : 9;
                if ($attempt + 1 < $maximum_availability_tries && $extra_availability_retries > 0) {
                    $extra_availability_retries--;
                    $max_tries++;
                }
            }
            if (!$mcp_startup_retry && !$availability_retry && $transient_retry && $extra_transient_retries > 0) {
                $extra_transient_retries--;
                $max_tries++;
            }

            $this->log($return, 'return');
            $attempt++;
            $max_tries--;
        }
        $this->log(
            sprintf(
                'success=%s call_type=%s map_count=%d',
                var_export($return['success'] ?? null, return: true),
                $this->mcp_servers_call_type ?? 'null',
                count($this->mcp_servers_tools_map ?? [])
            ),
            'pre-tool-loop'
        );
        if (
            $return['success'] === true &&
            $this->mcp_servers_call_type === 'local' &&
            $this->mcp_servers_tools_map !== []
        ) {
            $return = $this->runLocalToolLoop($return);
        }
        // a stopped request has no answer, but nothing went wrong either
        $return['aborted'] = $this->aborted;
        if ($this->is_harness === true && $this->stream === true) {
            echo "data: [DONE]\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
        return $return;
    }

    /**
     * Keep a retry from adding the prompt to the session twice.
     */
    private function requestAttempt(
        int $attempt,
        bool &$transient_retry,
        bool &$availability_retry,
        int $max_tries,
        bool &$mcp_startup_retry,
        array $return,
        ?string $prompt,
        mixed $files
    ): array {
        if ($attempt > 0) {
            $backoff_s = $this->retryBackoffSeconds($attempt, $transient_retry, $availability_retry);
            $this->log('⚠️ tries left: ' . $max_tries . ' — backoff ' . $backoff_s . 's');
            if ($backoff_s > 0) {
                sleep($backoff_s);
            }
        }
        $mcp_startup_retry = false;
        $transient_retry = false;
        $availability_retry = false;
        try {
            $return = $this->askThis(
                prompt: $prompt,
                files: $files,
                add_prompt_to_session: $attempt === 0,
                prev_output_text: null,
                prev_costs: $return['costs']
            );
        } catch (\RuntimeException $e) {
            if (!$this->retriesWholeRequest()) {
                throw $e;
            }
            switch (true) {
                case str_starts_with($e->getMessage(), 'whitespace runaway'):
                    $this->log('⚠️ caught whitespace runaway — converting to retry: ' . $e->getMessage());
                    $return = [
                        'response' => 'whitespace runaway detected, retrying',
                        'success' => false,
                        'costs' => $return['costs'] ?? 0.0
                    ];
                    break;
                case $this->isTransientRequestError($e->getMessage()):
                    $this->log('⚠️ transient request error — retrying: ' . $e->getMessage());
                    $return = [
                        'response' => $e->getMessage(),
                        'success' => false,
                        'costs' => $return['costs'] ?? 0.0
                    ];
                    $transient_retry = true;
                    break;
                default:
                    throw $e;
            }
        }
        if (
            ($return['success'] ?? false) === true &&
            (($return['response'] ?? null) === null ||
                (is_string($return['response']) && trim($return['response']) === '')) &&
            ($this->mcp_servers_call_type !== 'local' || $this->mcp_servers_tools_map === []) &&
            (($return['response'] ?? null) !== '' || !$this->acceptsEmptyResponse())
        ) {
            $return['response'] = 'No response from provider.';
            $return['success'] = false;
        }

        return $return;
    }

    /**
     * Keep startup retries distinct from temporary provider failures.
     */
    private function classifyRetry(
        array $return,
        bool &$transient_retry,
        bool &$mcp_startup_retry,
        bool &$availability_retry
    ): string {
        $retryResponse = '';
        if ($return['success'] === false && $this->isTransientRequestError($return['response'] ?? '')) {
            $transient_retry = true;
            $retryResponse = is_string($return['response'] ?? null)
                ? strtolower($return['response'])
                : strtolower(
                    json_encode($return['response'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''
                );
            $mcp_startup_retry = $this->isHarnessMcpStartupError($retryResponse);
            $availability_retry =
                $mcp_startup_retry ||
                str_contains($retryResponse, 'auth_unavailable') ||
                str_contains($retryResponse, 'no auth available') ||
                str_contains($retryResponse, 'connection refused') ||
                str_contains($retryResponse, 'no response from provider') ||
                str_contains($retryResponse, 'too many concurrent requests') ||
                str_contains($retryResponse, 'temporarily unavailable') ||
                str_contains($retryResponse, 'overloaded') ||
                str_contains($retryResponse, 'upstream connect error') ||
                str_contains($retryResponse, 'connection termination') ||
                str_contains($retryResponse, 'http/request failed: error sending request') ||
                str_contains($retryResponse, 'http 520') ||
                str_contains($retryResponse, 'error code: 520') ||
                str_contains($retryResponse, '(http 0)');
        }

        return $retryResponse;
    }

    protected function isTransientRequestError(mixed $message): bool
    {
        if (!is_string($message)) {
            $message = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: serialize($message);
        }
        $message = strtolower($message);
        if ($this->isHarnessMcpStartupError($message)) {
            return !$this->stream_text_emitted_since_tool;
        }
        if (
            str_contains($message, 'unexpected status 404 not found') &&
            str_contains($message, 'chatgpt.com/backend-api/codex/responses')
        ) {
            return !$this->stream_text_emitted_since_tool;
        }
        if (preg_match('/\b(?:http\s*)?(?:408|500|502|503|504|520)\b/', $message) === 1) {
            return true;
        }
        foreach (
            [
                'connection reset',
                'upstream connect error',
                'connection termination',
                'unexpected eof',
                'empty_stream',
                'upstream stream closed before first payload',
                'protocol_error',
                'internal_error; received from peer',
                'stream disconnected before completion',
                'stream closed before response.completed',
                'operation timed out',
                'request timed out',
                'i/o timeout',
                'connection timeout',
                'http/request failed: error sending request',
                'network is unreachable',
                'connection refused',
                'no response from provider',
                'too many concurrent requests',
                '(http 0)',
                'server misbehaving',
                'temporary failure in name resolution',
                'could not resolve host',
                'no such host',
                'name or service not known',
                'codex app server did not answer initialize',
                'codex app server did not answer thread/',
                'codex app server did not answer turn/start',
                'codex app server did not open a thread',
                'codex app server did not start a turn'
            ]
            as $needle
        ) {
            if (str_contains($message, $needle)) {
                return !$this->stream_text_emitted_since_tool;
            }
        }
        if (preg_match('/(?:^|:\s*)eof$/', trim($message)) === 1) {
            return !$this->stream_text_emitted_since_tool;
        }
        foreach (['auth_unavailable', 'no auth available', 'temporarily unavailable', 'overloaded'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }
        return false;
    }

    protected function isHarnessMcpStartupError(string $message): bool
    {
        if ($this->is_harness !== true) {
            return false;
        }
        $message = strtolower($message);
        return str_contains($message, 'required mcp servers failed to initialize') ||
            str_contains($message, 'handshaking with mcp server failed') ||
            str_contains($message, 'empty sse stream, when process initialize response');
    }

    protected function retryBackoffSeconds(int $attempt, bool $transient, bool $availabilityFailure = false): int
    {
        if ($availabilityFailure) {
            return min(60, 5 * (int) pow(2, $attempt - 1));
        }
        return $transient ? min(4, (int) pow(2, $attempt - 1)) : 15 * (int) pow(2, $attempt - 1);
    }

    /**
     * Keep structured evaluation separate from stateful chat and text generation.
     *
     * @param list<array<string, mixed>> $questions
     */
    public function evaluate(string|array|object $state, array $questions): array
    {
        throw new \BadMethodCallException(
            sprintf(
                'Provider "%s" does not support evaluate() (state type: %s, questions: %d).',
                $this->name,
                get_debug_type($state),
                count($questions)
            )
        );
    }

    public function image(
        ?string $prompt = null,
        int $n = 1,
        ?string $aspect_ratio = null,
        mixed $input_file = null,
        ?string $output_file = null
    ): array {
        $supports = false;
        foreach ($this->models as $models__value) {
            if (($models__value['name'] ?? null) === $this->model) {
                $supports = ($models__value['supports_text_to_image'] ?? false) === true;
                break;
            }
        }
        if (!$supports) {
            throw new \BadMethodCallException('Model "' . $this->model . '" does not support image generation.');
        }
        return $this->imageThis(
            prompt: $prompt,
            n: $n,
            aspect_ratio: $aspect_ratio,
            input_file: $input_file,
            output_file: $output_file
        );
    }

    public function audio(
        ?string $prompt = null,
        ?string $voice = null,
        ?float $speed = null,
        ?string $output_file = null
    ): array {
        $supports = false;
        foreach ($this->models as $models__value) {
            if (($models__value['name'] ?? null) === $this->model) {
                $supports = ($models__value['supports_text_to_audio'] ?? false) === true;
                break;
            }
        }
        if (!$supports) {
            throw new \BadMethodCallException('Model "' . $this->model . '" does not support audio generation.');
        }
        return $this->audioThis(prompt: $prompt, voice: $voice, speed: $speed, output_file: $output_file);
    }

    /**
     * SSRF guard for caller-supplied http(s) URLs: only allow public IPs.
     * Reject when DNS resolves to private/reserved/loopback/link-local ranges
     * (FILTER_FLAG_NO_PRIV_RANGE | NO_RES_RANGE), or when the host cannot be
     * resolved at all.
     */
    protected static function isPublicHttpUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return false;
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Fetch a URL's body via curl with a fixed timeout and no redirects.
     * Returns null on any failure (HTTP >= 400, transport error, empty body).
     * Used in place of file_get_contents() to avoid the @-suppression and to
     * keep redirects from defeating the SSRF guard.
     */
    protected static function fetchUrlBinary(string $url, int $timeout): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout
        ]);
        $bin = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (!is_string($bin) || $bin === '' || $http >= 400) {
            return null;
        }
        return $bin;
    }

    protected function imageThis(
        ?string $prompt = null,
        int $n = 1,
        ?string $aspect_ratio = null,
        mixed $input_file = null,
        ?string $output_file = null
    ): array {
        if (
            $n > 1 &&
            (($this->name === 'google' &&
                str_starts_with((string) $this->model, 'gemini-') &&
                str_contains((string) $this->model, '-image')) ||
                ($this->name === 'cliproxyapi' && str_starts_with((string) $this->model, 'gpt-image')))
        ) {
            return $this->generateImageVariants($prompt, $n, $aspect_ratio, $input_file, $output_file);
        }
        $is_edit = $input_file !== null;
        $body = null;
        $endpoint = null;
        $headers = [];
        $tmp_input = null;
        if ($this->name === 'google') {
            $gemini =
                str_starts_with((string) $this->model, 'gemini-') && str_contains((string) $this->model, '-image');
            $error = $gemini
                ? $this->prepareGeminiImage($prompt, $aspect_ratio, $input_file, $is_edit, $headers, $body, $endpoint)
                : $this->prepareImagenImage($prompt, $aspect_ratio, $is_edit, $n, $headers, $body, $endpoint);
            if ($error !== null) {
                return $error;
            }
        }
        if ($this->name !== 'google') {
            // OpenAI / xAI / DALL-E shape. Edits: OpenAI uses multipart
            // `/images/edits`, xAI uses the same path but expects JSON with
            // image:{url,type}.
            $endpoint = $this->url . '/images/' . ($is_edit ? 'edits' : 'generations');
            $payload = ['model' => $this->model, 'prompt' => (string) $prompt, 'n' => $n];
            $this->applyImageDimensions($aspect_ratio, $payload);
            // dall-e-2/3 require explicit response_format to get base64;
            // gpt-image-* returns it by default and rejects the param.
            if (str_starts_with((string) $this->model, 'dall-e')) {
                $payload['response_format'] = 'b64_json';
            }
            $headers = ['Authorization: Bearer ' . $this->api_key];
            switch (true) {
                case $is_edit && $this->name === 'xai':
                    if (($error = $this->prepareXaiEdit($input_file, $payload, $headers, $body)) !== null) {
                        return $error;
                    }
                    break;
                case $is_edit:
                    if (($error = $this->prepareMultipartEdit($input_file, $payload, $tmp_input, $body)) !== null) {
                        return $error;
                    }
                    break;
                default:
                    $headers[] = 'Content-Type: application/json';
                    $body = json_encode($payload);
                    break;
            }
        }
        [$raw, $err, $http] = $this->submitImageRequest($endpoint, $headers, $body, $tmp_input);
        if ($raw === false || $http >= 400) {
            $msg =
                'image HTTP ' .
                $http .
                ' err=' .
                ($err ?: '') .
                ' body=' .
                substr((string) $raw, offset: 0, length: 500);
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        $data = json_decode((string) $raw, associative: true);
        $b64s = [];
        if (($error = $this->decodeImageResults($data, $b64s)) !== null) {
            return $error;
        }
        $response = $n === 1 ? $b64s[0] : $b64s;

        if ($output_file !== null) {
            if (($error = $this->writeImageFiles($output_file, $b64s, $n, $response)) !== null) {
                return $error;
            }
        }

        $cost_per = 0.0;
        foreach ($this->models as $m) {
            if (($m['name'] ?? null) === $this->model) {
                $cost_per = (float) ($m['costs']['image'] ?? ($m['costs']['input'] ?? 0) ?: 0);
                break;
            }
        }
        return ['response' => $response, 'success' => true, 'costs' => $cost_per * count($b64s)];
    }

    /**
     * Preserve the requested filename for a single image and number batch outputs.
     */
    private function writeImageFiles(string $output_file, array $b64s, int $n, mixed &$response): ?array
    {
        $info = pathinfo($output_file);
        $dir = $info['dirname'] ?? '.';
        $base = $info['filename'] ?? 'out';
        $ext = isset($info['extension']) ? '.' . $info['extension'] : '';
        $paths = [];
        foreach ($b64s as $i => $b64) {
            $path = $n === 1 ? $output_file : $dir . '/' . $base . '-' . ($i + 1) . $ext;
            $bytes = base64_decode($b64, strict: true);
            if ($bytes === false || file_put_contents($path, $bytes) === false) {
                $msg = 'image: failed to write output_file ' . $path;
                $this->log('⛔ ' . $msg);
                return ['response' => $msg, 'success' => false, 'costs' => 0.0];
            }
            $paths[] = $path;
        }
        $response = $n === 1 ? $paths[0] : $paths;
        return null;
    }

    /**
     * Retain the costs incurred up to and including the first failed variant.
     */
    private function combineImageResults(array $results): array
    {
        ksort($results);
        $responses = [];
        $costs = 0.0;
        foreach ($results as $result) {
            $costs += (float) ($result['costs'] ?? 0.0);
            if (($result['success'] ?? false) !== true) {
                return ['response' => $result['response'] ?? null, 'success' => false, 'costs' => $costs];
            }
            $responses[] = $result['response'];
        }
        return ['response' => $responses, 'success' => true, 'costs' => $costs];
    }

    /**
     * Generate separate requests for models that only return one image per request.
     */
    private function generateImageVariants(
        ?string $prompt,
        int $n,
        ?string $aspect_ratio,
        mixed $input_file,
        ?string $output_file
    ): array {
        $results = [];
        $outputInfo = $output_file !== null ? pathinfo($output_file) : null;
        $processes = [];
        for ($imageIndex = 1; $imageIndex <= $n; $imageIndex++) {
            $currentOutputFile = null;
            if ($outputInfo !== null) {
                $outputDirectory = $outputInfo['dirname'] ?? '.';
                $outputBase = $outputInfo['filename'] ?? 'out';
                $outputExtension = isset($outputInfo['extension']) ? '.' . $outputInfo['extension'] : '';
                $currentOutputFile = $outputDirectory . '/' . $outputBase . '-' . $imageIndex . $outputExtension;
            }
            $currentPrompt =
                $prompt .
                "\n\nGenerate variant " .
                $imageIndex .
                ' of ' .
                $n .
                '. Use a materially different composition while preserving the requested subject and style.';
            if (function_exists('pcntl_fork') && function_exists('pcntl_waitpid')) {
                $resultFile = tempnam(sys_get_temp_dir(), prefix: 'aihelper-image-');
                if ($resultFile === false) {
                    return ['response' => 'Could not create image result file.', 'success' => false, 'costs' => 0.0];
                }
                $processId = pcntl_fork();
                if ($processId === -1) {
                    unlink($resultFile);
                    foreach ($processes as $process) {
                        pcntl_waitpid($process['process_id'], $status);
                        unlink($process['result_file']);
                    }
                    return [
                        'response' => 'Could not start parallel image generation.',
                        'success' => false,
                        'costs' => 0.0
                    ];
                }
                if ($processId === 0) {
                    try {
                        $result = $this->imageThis(
                            prompt: $currentPrompt,
                            n: 1,
                            aspect_ratio: $aspect_ratio,
                            input_file: $input_file,
                            output_file: $currentOutputFile
                        );
                    } catch (\Throwable $exception) {
                        $result = ['response' => $exception->getMessage(), 'success' => false, 'costs' => 0.0];
                    }
                    file_put_contents($resultFile, serialize($result), LOCK_EX);
                    exit(0);
                }
                $processes[$imageIndex] = [
                    'process_id' => $processId,
                    'result_file' => $resultFile
                ];
                continue;
            }
            $results[$imageIndex] = $this->imageThis(
                prompt: $currentPrompt,
                n: 1,
                aspect_ratio: $aspect_ratio,
                input_file: $input_file,
                output_file: $currentOutputFile
            );
        }
        $status = 0;
        foreach ($processes as $imageIndex => $process) {
            pcntl_waitpid($process['process_id'], $status);
            $serializedResult = file_get_contents($process['result_file']);
            unlink($process['result_file']);
            $result = is_string($serializedResult)
                ? unserialize($serializedResult, ['allowed_classes' => false])
                : false;
            $results[$imageIndex] = is_array($result)
                ? $result
                : ['response' => 'Parallel image generation returned no result.', 'success' => false, 'costs' => 0.0];
        }
        return $this->combineImageResults($results);
    }

    /**
     * Map the requested proportions to the closest supported ratio.
     */
    private function geminiAspectRatio(?string $aspect_ratio): string
    {
        $aspect_payload = '1:1';
        if (
            $aspect_ratio !== null &&
            $aspect_ratio !== '' &&
            preg_match('/^(\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)$/', $aspect_ratio, $aspect_ratio__match) === 1 &&
            (float) $aspect_ratio__match[1] > 0 &&
            (float) $aspect_ratio__match[2] > 0
        ) {
            $aspect_ratio__target = (float) $aspect_ratio__match[1] / (float) $aspect_ratio__match[2];
            $aspect_ratio__candidates = [
                '1:1' => 1.0,
                '2:3' => 2 / 3,
                '3:2' => 3 / 2,
                '3:4' => 3 / 4,
                '4:3' => 4 / 3,
                '4:5' => 4 / 5,
                '5:4' => 5 / 4,
                '9:16' => 9 / 16,
                '16:9' => 16 / 9,
                '21:9' => 21 / 9
            ];
            $aspect_ratio__best_delta = \PHP_FLOAT_MAX;
            foreach ($aspect_ratio__candidates as $label => $val) {
                $d = abs(log($aspect_ratio__target / $val));
                if ($d < $aspect_ratio__best_delta) {
                    $aspect_ratio__best_delta = $d;
                    $aspect_payload = $label;
                }
            }
        }

        return $aspect_payload;
    }

    /**
     * Map ratios to the provider’s supported pixel sizes or labels.
     */
    private function applyImageDimensions(?string $aspect_ratio, array &$payload): void
    {
        // Universal `aspect_ratio` ("16:9", "1:1", …) is translated per-provider:
        // xAI accepts it natively as `aspect_ratio` (discrete enum); OpenAI
        // only knows `size` and needs the ratio mapped to one of its pixel enums.
        if (
            $aspect_ratio !== null &&
            $aspect_ratio !== '' &&
            preg_match('/^(\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)$/', $aspect_ratio, $aspect_ratio__match) === 1 &&
            (float) $aspect_ratio__match[1] > 0 &&
            (float) $aspect_ratio__match[2] > 0
        ) {
            $aspect_ratio__target = (float) $aspect_ratio__match[1] / (float) $aspect_ratio__match[2];
            switch (true) {
                case $this->name === 'xai':
                    $aspect_ratio__candidates = [
                        '1:1' => 1.0,
                        '16:9' => 16 / 9,
                        '9:16' => 9 / 16,
                        '4:3' => 4 / 3,
                        '3:4' => 3 / 4,
                        '3:2' => 3 / 2,
                        '2:3' => 2 / 3,
                        '2:1' => 2.0,
                        '1:2' => 0.5,
                        '19.5:9' => 19.5 / 9,
                        '9:19.5' => 9 / 19.5,
                        '20:9' => 20 / 9,
                        '9:20' => 9 / 20
                    ];
                    $aspect_ratio__payload_key = 'aspect_ratio';
                    $aspect_ratio__fallback = '1:1';
                    break;
                case str_starts_with((string) $this->model, 'dall-e-2'):
                    $aspect_ratio__candidates = ['256x256' => 1.0, '512x512' => 1.0, '1024x1024' => 1.0];
                    $aspect_ratio__payload_key = 'size';
                    $aspect_ratio__fallback = '1024x1024';
                    break;
                case str_starts_with((string) $this->model, 'dall-e-3'):
                    $aspect_ratio__candidates = [
                        '1024x1024' => 1.0,
                        '1792x1024' => 1792 / 1024,
                        '1024x1792' => 1024 / 1792
                    ];
                    $aspect_ratio__payload_key = 'size';
                    $aspect_ratio__fallback = '1024x1024';
                    break;
                default:
                    // gpt-image-1 and successors — three supported pixel sizes
                    $aspect_ratio__candidates = [
                        '1024x1024' => 1.0,
                        '1536x1024' => 1536 / 1024,
                        '1024x1536' => 1024 / 1536
                    ];
                    $aspect_ratio__payload_key = 'size';
                    $aspect_ratio__fallback = '1024x1024';
                    break;
            }
            $aspect_ratio__best = $aspect_ratio__fallback;
            $aspect_ratio__best_delta = \PHP_FLOAT_MAX;
            foreach ($aspect_ratio__candidates as $label => $val) {
                $d = abs(log($aspect_ratio__target / $val));
                if ($d < $aspect_ratio__best_delta) {
                    $aspect_ratio__best_delta = $d;
                    $aspect_ratio__best = $label;
                }
            }
            $payload[$aspect_ratio__payload_key] = $aspect_ratio__best;
            return;
        }

        if ($aspect_ratio === 'auto' && $this->name === 'xai') {
            $payload['aspect_ratio'] = 'auto';
        }
    }

    /**
     * Send edits as JSON rather than multipart data.
     */
    private function prepareXaiEdit(mixed $input_file, array $payload, array &$headers, mixed &$body): ?array
    {
        // xAI edit schema: JSON body with image:{url, type}.
        $img_url = null;
        $type = 'base64';
        switch (true) {
            case is_string($input_file) && is_file($input_file):
                $mime = mime_content_type($input_file);
                if ($mime === false) {
                    $mime = 'image/png';
                }
                $bin = file_get_contents($input_file);
                if ($bin === false) {
                    $this->log('⛔ image: failed to read input_file ' . $input_file);
                    return ['response' => null, 'success' => false, 'costs' => 0.0];
                }
                $img_url = 'data:' . $mime . ';base64,' . base64_encode($bin);
                break;
            case is_string($input_file) &&
                (str_starts_with($input_file, 'http://') || str_starts_with($input_file, 'https://')):
                if (!self::isPublicHttpUrl($input_file)) {
                    $this->log('⛔ image: refused private/reserved url ' . $input_file);
                    return ['response' => null, 'success' => false, 'costs' => 0.0];
                }
                $img_url = $input_file;
                $type = 'image_url';
                break;
            case is_string($input_file) && str_contains($input_file, ';base64,'):
                $img_url = $input_file;
                break;
            case is_string($input_file):
                $img_url = 'data:image/png;base64,' . $input_file;
                break;
        }
        if ($img_url === null) {
            $this->log('⛔ image: invalid input_file for xai edit');
            return ['response' => null, 'success' => false, 'costs' => 0.0];
        }
        $payload['image'] = ['url' => $img_url, 'type' => $type];
        $headers[] = 'Content-Type: application/json';
        $body = json_encode($payload);
        return null;
    }

    /**
     * Retain any temporary upload until all attempts finish.
     */
    private function prepareMultipartEdit(mixed $input_file, array $payload, ?string &$tmp_input, mixed &$body): ?array
    {
        // OpenAI multipart edit
        $curl_file = null;
        switch (true) {
            case $input_file instanceof \CURLFile:
                $curl_file = $input_file;
                break;
            case is_string($input_file) && is_file($input_file):
                $input_mime = mime_content_type($input_file);
                $curl_file = new \CURLFile(
                    $input_file,
                    is_string($input_mime) && str_starts_with($input_mime, 'image/') ? $input_mime : 'image/png',
                    basename($input_file)
                );
                break;
            default:
                $tmp_input = tempnam(sys_get_temp_dir(), prefix: 'aih_');
                $remote =
                    is_string($input_file) &&
                    (str_starts_with($input_file, 'http://') || str_starts_with($input_file, 'https://'));
                if ($remote) {
                    if (!self::isPublicHttpUrl($input_file)) {
                        unlink($tmp_input);
                        $this->log('⛔ image: refused private/reserved url ' . $input_file);
                        return ['response' => null, 'success' => false, 'costs' => 0.0];
                    }
                    $bin = self::fetchUrlBinary($input_file, $this->timeout ?? 30);
                    if ($bin === null) {
                        unlink($tmp_input);
                        $this->log('⛔ image: failed to fetch input_file url ' . $input_file);
                        return ['response' => null, 'success' => false, 'costs' => 0.0];
                    }
                    if (file_put_contents($tmp_input, $bin) === false) {
                        unlink($tmp_input);
                        $this->log('⛔ image: failed to write fetched input to tempfile');
                        return ['response' => null, 'success' => false, 'costs' => 0.0];
                    }
                }
                if (!$remote) {
                    $b64 =
                        is_string($input_file) && str_contains($input_file, ';base64,')
                            ? explode(';base64,', $input_file, limit: 2)[1]
                            : (string) $input_file;
                    $decoded = base64_decode($b64, strict: true);
                    if ($decoded === false) {
                        unlink($tmp_input);
                        $this->log('⛔ image: invalid base64 input_file');
                        return ['response' => null, 'success' => false, 'costs' => 0.0];
                    }
                    if (file_put_contents($tmp_input, $decoded) === false) {
                        unlink($tmp_input);
                        $this->log('⛔ image: failed to write decoded input to tempfile');
                        return ['response' => null, 'success' => false, 'costs' => 0.0];
                    }
                }

                $curl_file = new \CURLFile($tmp_input);
                break;
        }
        $payload['image'] = $curl_file;
        // multipart — pass the array directly so curl picks Content-Type
        $body = $payload;
        return null;
    }

    /**
     * Use inline input data for image edits.
     */
    private function prepareGeminiImage(
        ?string $prompt,
        ?string $aspect_ratio,
        mixed $input_file,
        bool $is_edit,
        array &$headers,
        mixed &$body,
        ?string &$endpoint
    ): ?array {
        $aspect_payload = $this->geminiAspectRatio($aspect_ratio);

        $parts = [];
        if ($is_edit) {
            $input_binary = null;
            $input_mime = 'image/png';
            switch (true) {
                case is_string($input_file) && is_file($input_file):
                    $input_binary = file_get_contents($input_file);
                    $detected_mime = mime_content_type($input_file);
                    if (is_string($detected_mime) && $detected_mime !== '') {
                        $input_mime = $detected_mime;
                    }
                    break;
                case is_string($input_file) &&
                    (str_starts_with($input_file, 'http://') || str_starts_with($input_file, 'https://')):
                    if (!self::isPublicHttpUrl($input_file)) {
                        $this->log('⛔ image: refused private/reserved url ' . $input_file);
                        return ['response' => null, 'success' => false, 'costs' => 0.0];
                    }
                    $input_binary = self::fetchUrlBinary($input_file, $this->timeout ?? 30);
                    break;
                case is_string($input_file) && str_contains($input_file, ';base64,'):
                    $input_binary = base64_decode(explode(';base64,', $input_file, limit: 2)[1], strict: true);
                    if (preg_match('/^data:([^;]+);base64,/', $input_file, $input_mime_match) === 1) {
                        $input_mime = $input_mime_match[1];
                    }
                    break;
                case is_string($input_file):
                    $input_binary = base64_decode($input_file, strict: true);
                    break;
            }
            if (!is_string($input_binary) || $input_binary === '') {
                $this->log('⛔ image: invalid input_file for google gemini image');
                return ['response' => null, 'success' => false, 'costs' => 0.0];
            }
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $input_mime,
                    'data' => base64_encode($input_binary)
                ]
            ];
        }
        $parts[] = ['text' => (string) $prompt];
        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts
                ]
            ],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
                'imageConfig' => [
                    'aspectRatio' => $aspect_payload
                ]
            ]
        ];
        $endpoint = $this->url . '/models/' . $this->model . ':generateContent?key=' . $this->api_key;
        $headers = ['Content-Type: application/json'];
        $body = json_encode($payload);
        return null;
    }

    /**
     * Use the prediction endpoint only for generation.
     */
    private function prepareImagenImage(
        ?string $prompt,
        ?string $aspect_ratio,
        bool $is_edit,
        int $n,
        array &$headers,
        mixed &$body,
        ?string &$endpoint
    ): ?array {
        // Google Imagen via the `:predict` endpoint. Different URL pattern,
        // different auth (query-param `?key=`), different body shape, and
        // no edit support — `imagen-capability` would be a separate model.
        if ($is_edit) {
            $this->log('⛔ image: Imagen :predict does not support edit/input_file');
            return [
                'response' => 'Imagen generate does not support image-to-image edit',
                'success' => false,
                'costs' => 0.0
            ];
        }
        $aspect_payload = '1:1';
        if (
            $aspect_ratio !== null &&
            $aspect_ratio !== '' &&
            preg_match('/^(\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)$/', $aspect_ratio, $aspect_ratio__match) === 1 &&
            (float) $aspect_ratio__match[1] > 0 &&
            (float) $aspect_ratio__match[2] > 0
        ) {
            $aspect_ratio__target = (float) $aspect_ratio__match[1] / (float) $aspect_ratio__match[2];
            $aspect_ratio__candidates = [
                '1:1' => 1.0,
                '16:9' => 16 / 9,
                '9:16' => 9 / 16,
                '4:3' => 4 / 3,
                '3:4' => 3 / 4
            ];
            $aspect_ratio__best_delta = \PHP_FLOAT_MAX;
            foreach ($aspect_ratio__candidates as $label => $val) {
                $d = abs(log($aspect_ratio__target / $val));
                if ($d < $aspect_ratio__best_delta) {
                    $aspect_ratio__best_delta = $d;
                    $aspect_payload = $label;
                }
            }
        }
        $payload = [
            'instances' => [['prompt' => (string) $prompt]],
            'parameters' => [
                'sampleCount' => $n,
                'aspectRatio' => $aspect_payload,
                'personGeneration' => 'ALLOW_ADULT'
            ]
        ];
        $endpoint = $this->url . '/models/' . $this->model . ':predict?key=' . $this->api_key;
        $headers = ['Content-Type: application/json'];
        $body = json_encode($payload);
        return null;
    }

    /**
     * Retry empty payloads before removing the temporary upload.
     */
    private function submitImageRequest(string $endpoint, array $headers, mixed $body, ?string $tmp_input): array
    {
        $max_tries = max(1, $this->max_tries ?? 1);
        $raw = false;
        $err = '';
        $http = 0;
        for ($attempt = 1; $attempt <= $max_tries; $attempt++) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_TIMEOUT => $this->timeout ?? 300
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            // a 200 with an empty image payload
            $empty_image = false;
            if ($raw !== false && $http >= 200 && $http < 300) {
                $peek = json_decode((string) $raw, associative: true);
                $empty_image =
                    $this->name === 'google'
                        ? !is_array($peek) ||
                            (($peek['predictions'] ?? []) === [] && ($peek['candidates'] ?? []) === [])
                        : !is_array($peek) || ($peek['data'] ?? []) === [];
            }
            // retry transient failures (network error, 429, 5xx, empty 200 response)
            $is_transient = $raw === false || $http === 429 || $http >= 500 || $empty_image;
            if (!$is_transient || $attempt >= $max_tries) {
                break;
            }
            $this->log(
                '⚠️ image transient ' .
                    ($empty_image ? 'empty-response' : 'HTTP ' . $http) .
                    ' (' .
                    ($err ?: 'no curl error') .
                    ') — retry ' .
                    $attempt .
                    '/' .
                    ($max_tries - 1)
            );
            sleep($attempt * 3);
        }
        if ($tmp_input !== null && is_file($tmp_input)) {
            unlink($tmp_input);
        }

        return [$raw, $err, $http];
    }

    /**
     * Keep all images in request order and reject incomplete downloads.
     */
    private function decodeImageResults(mixed $data, mixed &$b64s): ?array
    {
        if ($this->name === 'google') {
            $is_gemini_image_model =
                str_starts_with((string) $this->model, 'gemini-') && str_contains((string) $this->model, '-image');
            $items = [];
            if ($is_gemini_image_model) {
                foreach ($data['candidates'] ?? [] as $candidate) {
                    foreach ($candidate['content']['parts'] ?? [] as $part) {
                        $inline_data = $part['inlineData'] ?? ($part['inline_data'] ?? null);
                        if ($inline_data['data'] ?? false) {
                            $items[] = ['bytesBase64Encoded' => (string) $inline_data['data']];
                        }
                    }
                }
            }
            if (!$is_gemini_image_model) {
                // Imagen response shape: predictions[].bytesBase64Encoded
                $items = is_array($data) ? $data['predictions'] ?? [] : [];
            }

            if (!is_array($items) || count($items) === 0) {
                $msg =
                    'image: provider returned no image (empty response) — usually a transient provider overload (already retried), possibly a content/safety rejection';
                $this->log('⛔ ' . $msg);
                return ['response' => $msg, 'success' => false, 'costs' => 0.0];
            }
            $b64s = [];
            foreach ($items as $it) {
                if ($it['bytesBase64Encoded'] ?? false) {
                    $b64s[] = (string) $it['bytesBase64Encoded'];
                }
            }
            if ($b64s === []) {
                $msg =
                    'image: provider returned no image data — usually a transient provider overload (already retried), possibly a content/safety rejection';
                $this->log('⛔ ' . $msg);
                return ['response' => $msg, 'success' => false, 'costs' => 0.0];
            }
            return null;
        }

        // OpenAI/xAI shape: data[].b64_json or data[].url (download + encode)
        $items = is_array($data) ? $data['data'] ?? [] : [];
        if (!is_array($items) || count($items) === 0) {
            $msg =
                'image: provider returned no image (empty response) — usually a transient provider overload (already retried), possibly a content/safety rejection';
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        $download_timeout = $this->timeout ?? 30;
        $download_failed = false;
        $b64s = array_map(static function ($it) use ($download_timeout, &$download_failed) {
            if ($it['b64_json'] ?? false) {
                return (string) $it['b64_json'];
            }
            if ($it['url'] ?? false) {
                $bin = self::fetchUrlBinary((string) $it['url'], $download_timeout);
                if ($bin === null) {
                    $download_failed = true;
                    return '';
                }
                return base64_encode($bin);
            }
            return '';
        }, $items);
        if ($download_failed || in_array('', $b64s, strict: true)) {
            $msg = 'image: failed to download one or more result urls';
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        return null;
    }

    protected function audioThis(
        ?string $prompt = null,
        ?string $voice = null,
        ?float $speed = null,
        ?string $output_file = null
    ): array {
        $endpoint = $this->url . '/audio/speech';
        $payload = ['model' => $this->model, 'input' => (string) $prompt, 'voice' => $voice ?? 'alloy'];
        if ($speed !== null) {
            $payload['speed'] = $speed;
        }
        if ($output_file !== null) {
            $ext = strtolower(pathinfo($output_file, PATHINFO_EXTENSION));
            if (in_array($ext, ['mp3', 'wav', 'opus', 'flac', 'aac', 'pcm'], strict: true)) {
                $payload['response_format'] = $ext;
            }
        }
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->api_key, 'Content-Type: application/json'],
            CURLOPT_TIMEOUT => $this->timeout ?? 300
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false || $http >= 400) {
            $msg =
                'audio HTTP ' .
                $http .
                ' err=' .
                ($err ?: '') .
                ' body=' .
                substr((string) $raw, offset: 0, length: 500);
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        if ((string) $raw === '') {
            $msg = 'audio: provider returned no audio (empty response)';
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        $costs = 0.0;
        foreach ($this->models as $m) {
            if (($m['name'] ?? null) === $this->model) {
                // costs.audio is the $/character rate. Authoritative for the
                // legacy character-billed tts-1 / tts-1-hd models. For the
                // token-billed gpt-4o-mini-tts this is an approximation only
                // (~1.3× off, since OpenAI bills text+audio tokens separately
                // at ~$0.015/min of audio).
                $costs = (float) ($m['costs']['audio'] ?? 0 ?: 0) * mb_strlen((string) $prompt);
                break;
            }
        }
        if ($output_file !== null) {
            if (file_put_contents($output_file, $raw) === false) {
                $msg = 'audio: failed to write output_file ' . $output_file;
                $this->log('⛔ ' . $msg);
                return ['response' => $msg, 'success' => false, 'costs' => 0.0];
            }
            return ['response' => $output_file, 'success' => true, 'costs' => $costs];
        }
        return ['response' => base64_encode((string) $raw), 'success' => true, 'costs' => $costs];
    }

    /**
     * Auto-compact the current session if it is about to exceed the model's
     * context window. Opt-in via the $auto_compact constructor flag. Safe to
     * call on any provider — works on the provider-agnostic self::$sessions
     * array and uses bringPromptInFormat() to produce the summary message in
     * the host provider's native shape.
     *
     * Strategy (Running Summary):
     *   - keep first $keep_head messages verbatim (prepended system prompts /
     *     skills)
     *   - keep last $keep_tail messages verbatim (recent turns)
     *   - replace everything in between with one summary message that extends
     *     the previous running summary
     *
     * Summary is produced by a nested, stripped-down aihelper instance on the
     * same provider/model (no tools, no streaming, no nested compact,
     * temperature 0 for determinism). The final summary text is persisted to
     * sys_get_temp_dir() + "/aihelper-cache/<session_id>.txt" so subsequent
     * aihelper instances with the same session_id pick up where we left off.
     *
     * Everything lives in this one function by design — the transcript
     * builder, token estimator and nested summarizer are small enough to be
     * inlined and benefit from keeping the whole compaction flow in a single
     * readable place.
     */
    /**
     * Strip inline base64 image data URIs from a session payload before token
     * estimation. Walks the structure recursively and replaces any
     * `data:image/...;base64,…` URL with a tiny placeholder, while counting
     * the strip-outs in `&$count`. Used by autoCompactSession() so the
     * char-based token heuristic does not blow up on image-bearing turns.
     */
    private static function stripInlineImagesForTokenCount(mixed $node, int &$count): mixed
    {
        if (is_string($node)) {
            if (str_starts_with($node, 'data:image/') && str_contains($node, ';base64,')) {
                $count++;
                return 'data:image/*;base64,STRIPPED';
            }
            return $node;
        }
        if (is_array($node)) {
            $out = [];
            foreach ($node as $k => $v) {
                $out[$k] = self::stripInlineImagesForTokenCount($v, $count);
            }
            return $out;
        }
        if (is_object($node)) {
            $out = clone $node;
            foreach (get_object_vars($out) as $k => $v) {
                $out->$k = self::stripInlineImagesForTokenCount($v, $count);
            }
            return $out;
        }
        return $node;
    }

    /**
     * Replace processed oversized tool and image payloads across all known
     * provider shapes with a small text stub. The currently unanswered tool
     * result is excluded by autoCompactSession(), so the next model call still
     * receives its complete input.
     *
     * Recognises:
     *  - OpenAI: ["type" => "image_url", "image_url" => ["url" => "data:..."]]
     *  - Anthropic: ["type" => "image", "source" => ["type" => "base64", "data" => "..."]]
     *  - Google: ["inline_data" => ["mime_type" => "image/...", "data" => "..."]]
     *  - bare data URIs anywhere in the tree (fallback)
     */
    private static function replaceOversizedContextPayloadsWithStubs(mixed $node, int &$count): mixed
    {
        $stub_text =
            '[Großer Tool- oder Bildinhalt aus früherem Turn während Kontext-Kompression entfernt — Inhalt in Zusammenfassung erhalten]';

        if (is_array($node)) {
            // detect known image-container shapes and swap the whole block out
            $is_openai_image = isset($node['type']) && $node['type'] === 'image_url' && isset($node['image_url']);
            $is_anthropic_image = isset($node['type']) && $node['type'] === 'image' && isset($node['source']);
            $is_mcp_image =
                isset($node['type']) && $node['type'] === 'image' && isset($node['data']) && is_string($node['data']);
            $is_google_image = isset($node['inline_data']) && is_array($node['inline_data']);
            if ($is_openai_image || $is_anthropic_image || $is_mcp_image) {
                $count++;
                return ['type' => 'text', 'text' => $stub_text];
            }
            if ($is_google_image) {
                $count++;
                return ['text' => $stub_text];
            }
            if (
                ($node['role'] ?? null) === 'tool' &&
                isset($node['content']) &&
                is_string($node['content']) &&
                mb_strlen($node['content']) > 60_000
            ) {
                $count++;
                $node['content'] = self::compactOversizedContextText($node['content'], $stub_text);
            }
            if (
                ($node['type'] ?? null) === 'tool_result' &&
                isset($node['content']) &&
                is_string($node['content']) &&
                mb_strlen($node['content']) > 60_000
            ) {
                $count++;
                $node['content'] = self::compactOversizedContextText($node['content'], $stub_text);
            }
            if (
                ($node['type'] ?? null) === 'function_call_output' &&
                isset($node['output']) &&
                is_string($node['output']) &&
                mb_strlen($node['output']) > 60_000
            ) {
                $count++;
                $node['output'] = self::compactOversizedContextText($node['output'], $stub_text);
            }
            if (
                isset($node['functionResponse']['response']['result']) &&
                is_string($node['functionResponse']['response']['result']) &&
                mb_strlen($node['functionResponse']['response']['result']) > 60_000
            ) {
                $count++;
                $node['functionResponse']['response']['result'] = self::compactOversizedContextText(
                    $node['functionResponse']['response']['result'],
                    $stub_text
                );
            }
            $out = [];
            foreach ($node as $k => $v) {
                $out[$k] = self::replaceOversizedContextPayloadsWithStubs($v, $count);
            }
            return $out;
        }
        if (is_object($node)) {
            $arr = (array) $node;
            $is_openai_image = ($arr['type'] ?? null) === 'image_url' && isset($arr['image_url']);
            $is_anthropic_image = ($arr['type'] ?? null) === 'image' && isset($arr['source']);
            $is_mcp_image = ($arr['type'] ?? null) === 'image' && isset($arr['data']) && is_string($arr['data']);
            $is_google_image = isset($arr['inline_data']);
            if ($is_openai_image || $is_anthropic_image || $is_mcp_image) {
                $count++;
                return (object) ['type' => 'text', 'text' => $stub_text];
            }
            if ($is_google_image) {
                $count++;
                return (object) ['text' => $stub_text];
            }
            $out = clone $node;
            foreach (get_object_vars($out) as $k => $v) {
                $out->$k = self::replaceOversizedContextPayloadsWithStubs($v, $count);
            }
            return $out;
        }
        if (is_string($node) && str_starts_with($node, 'data:image/') && str_contains($node, ';base64,')) {
            $count++;
            return $stub_text;
        }
        return $node;
    }

    /**
     * Keep bounded evidence from a processed result while removing most of its payload.
     */
    private static function compactOversizedContextText(string $value, string $stubText): string
    {
        return $stubText .
            ' (' .
            mb_strlen($value) .
            " Zeichen)\n\n[Anfang des entfernten Inhalts]\n" .
            mb_substr($value, start: 0, length: 6000) .
            "\n\n[Ende des entfernten Inhalts]\n" .
            mb_substr($value, -2000);
    }

    public function autoCompactSession(): void
    {
        // ---- tunables (inlined by design — callers only flip auto_compact) -
        $threshold = 0.65; // trigger when tokens exceed this fraction of ctx —
        // earlier than 0.7 to leave headroom for the
        // summarizer call itself (system + transcript prompt)
        // and the next assistant turn that follows compaction
        $keep_head = 10; // first N messages (prepended prompts + early tool-use
        // demonstrations) stay verbatim — important so the
        // model retains a clear example of the structured
        // tool_calls format and does not regress to emitting
        // tool_calls as plain-text JSON after compaction
        $keep_tail = 6; // last N messages stay verbatim (recent exchange).
        // sized to fit at least two complete tool roundtrips
        // (user → assistant.tool_calls → tool → assistant.text)
        // so a recent tool result never gets summarised away
        // before the assistant answered on top of it
        $charactersPerUnit = 3; // char→token estimator — tool-heavy sessions are
        // dominated by JSON (args, results) where 1 token
        // ≈ 3 chars; the prior 4 underestimated usage and
        // delayed compaction past safe headroom

        // ---- guards --------------------------------------------------------
        if ($this->auto_compact !== true) {
            return;
        }
        if (!($this->session_id ?? false) || !isset(self::$sessions[$this->session_id])) {
            return;
        }
        $session = self::$sessions[$this->session_id];
        if (!is_array($session)) {
            return;
        }

        $session = $this->restoreCompactSession($session);

        if (count($session) < $keep_head + $keep_tail + 1) {
            return; // nothing to compact yet
        }

        // ---- threshold check ----------------------------------------------
        // base64 image payloads make the JSON length a *terrible* token proxy:
        // a 370 KB png is ~500 KB base64 → char-heuristic claims ~167k tokens,
        // while the provider actually bills 5–15k tokens for the same image.
        // strip the inline data URIs before measuring, then add a fixed cost
        // per image so the heuristic still reflects their presence without
        // overshooting by 10–30×.
        $image_token_cost = 1500; // conservative upper bound for high-detail
        $images_in_session = 0;
        $session_for_count = self::stripInlineImagesForTokenCount($session, $images_in_session);
        $session_json = json_encode($session_for_count);
        $current_tokens = is_string($session_json) ? (int) ceil(strlen($session_json) / $charactersPerUnit) : 0;
        $current_tokens += $images_in_session * $image_token_cost;
        $context_length = $this->getContextLengthForModel();
        $threshold_tokens = (int) ($context_length * $threshold);
        if ($current_tokens <= $threshold_tokens) {
            return; // still within budget
        }

        $this->log(
            '🗜️ auto_compact: ' .
                $current_tokens .
                ' > ' .
                $threshold_tokens .
                ' tokens (ctx ' .
                $context_length .
                '), compacting ' .
                (count($session) - $keep_head - $keep_tail) .
                ' middle messages'
        );

        [$head_end, $tail_start] = $this->compactBoundaries($session, $keep_head, $keep_tail);

        if ($tail_start <= $head_end) {
            $this->log('⚠️ auto_compact: no safe boundary outside an active tool batch');
            return;
        }

        $head = array_slice($session, offset: 0, length: $head_end);
        $middle = array_slice($session, $head_end, $tail_start - $head_end);
        $tail = array_slice($session, $tail_start);
        $this->auto_compact_removed_messages = array_merge($this->auto_compact_removed_messages, $middle);

        [$transcript, $preserved_paths] = $this->compactTranscript($middle);

        $new_summary = $this->summarizeTranscript($transcript);

        $new_summary = $this->completeSummary($new_summary, $transcript, $preserved_paths);
        if ($new_summary === null) {
            $this->log('⚠️ auto_compact: summarizer returned empty, keeping the original session');
            return;
        }
        $this->applyCompaction($head, $tail, $new_summary);
    }

    /**
     * Match the snapshot anchor before replacing an earlier prefix.
     */
    private function restoreCompactSession(array $session): array
    {
        // ---- rehydrate from disk snapshot (if present) --------------------
        // a previous process compacted this session and wrote a JSON snapshot
        // (head + summary + tail). on a fresh process the caller passes the
        // *full* history again — we replace its already-compacted prefix with
        // the snapshot, keeping only the messages added after the snapshot
        // anchor. this avoids re-running a (slow, expensive) compact on every
        // worker pickup. only runs once per process — auto_compact_summary !==
        // null after rehydration acts as the run-once flag.
        if (
            $this->auto_compact_summary === null &&
            $this->auto_compact_cache !== null &&
            is_file($this->auto_compact_cache) &&
            is_readable($this->auto_compact_cache)
        ) {
            $cache_raw = file_get_contents($this->auto_compact_cache);
            if (is_string($cache_raw) && $cache_raw !== '') {
                $cache_data = json_decode($cache_raw, associative: true);
                switch (true) {
                    case is_array($cache_data) &&
                        isset($cache_data['summary'], $cache_data['session']) &&
                        is_array($cache_data['session']):
                        // new JSON snapshot format
                        $snapshot = $cache_data['session'];
                        if (count($snapshot) > 0) {
                            // shape-agnostic message hash so we can locate the
                            // snapshot's last message inside the freshly-loaded
                            // history. role + serialised content/tool_calls/parts
                            // is unique enough across providers (openai/anthropic
                            // /google) without depending on db ids.
                            $messageHash = static fn(array $m): string => md5(
                                ($m['role'] ?? '') .
                                    '|' .
                                    json_encode($m['content'] ?? null) .
                                    '|' .
                                    json_encode($m['tool_calls'] ?? null) .
                                    '|' .
                                    json_encode($m['parts'] ?? null) .
                                    '|' .
                                    json_encode($m['tool_call_id'] ?? null)
                            );

                            $anchor = is_array($snapshot[count($snapshot) - 1])
                                ? $snapshot[count($snapshot) - 1]
                                : (array) $snapshot[count($snapshot) - 1];
                            $anchor_role = $anchor['role'] ?? '';
                            $anchor_hash = $messageHash($anchor);
                            // walk the freshly-loaded history; latest match wins
                            // (defensive against duplicate "OK" assistants etc.)
                            $anchor_idx = null;
                            foreach ($session as $i => $msg) {
                                $m = is_array($msg) ? $msg : (array) $msg;
                                if (($m['role'] ?? '') === $anchor_role && $messageHash($m) === $anchor_hash) {
                                    $anchor_idx = $i;
                                }
                            }
                            if ($anchor_idx !== null) {
                                // splice: snapshot replaces everything up to (and
                                // including) the anchor; everything after the
                                // anchor in the fresh history are messages that
                                // arrived since the last compact and must be kept.
                                $tail_after_anchor = array_slice($session, $anchor_idx + 1);
                                self::$sessions[$this->session_id] = array_merge($snapshot, $tail_after_anchor);
                                $session = self::$sessions[$this->session_id];
                                $this->auto_compact_summary = (string) $cache_data['summary'];
                                $this->log(
                                    '🔄 auto_compact: rehydrated snapshot — ' .
                                        count($snapshot) .
                                        ' compacted msgs + ' .
                                        count($tail_after_anchor) .
                                        ' new'
                                );
                            }
                            // anchor not found → snapshot is stale (db edited,
                            // session_id reused, etc). fall through; the regular
                            // compact path below will re-establish a fresh snapshot.
                        }
                        break;
                    default:
                        // legacy plain-text format (pre-snapshot) — only the
                        // running summary, no session payload. keep it so the
                        // summarizer can continue/extend it on the next compact.
                        $this->auto_compact_summary = $cache_raw;
                        break;
                }
            }
        }

        return $session;
    }

    /**
     * Keep complete tool batches on the same side of each boundary.
     */
    private function compactBoundaries(array $session, int $keep_head, int $keep_tail): array
    {
        // ---- split head / middle / tail -----------------------------------
        // Tool-call boundary safety: a `tool` message is only valid when its
        // immediately preceding entry is an `assistant` with `tool_calls`.
        // Strict Jinja templates (e.g. MiniMax-M2.7) raise a Jinja exception
        // when this invariant is violated. Naive slicing at fixed offsets can
        // strand a tool message at the start of `tail` (its parent assistant
        // got compacted into the summary) or at the end of `head` (its
        // assistant follows in middle). Walk both boundaries until they land
        // on a safe role.
        $head_end = $keep_head;
        $tail_start = count($session) - $keep_tail;

        // grow head forward so it doesn't END with an assistant whose tool_calls
        // result lives in middle — keep the assistant + tool result paired.
        // PARALLEL tool calls put SEVERAL consecutive `tool` messages after one
        // assistant; the batch must be consumed completely (last may already be
        // a `tool` of the same batch), otherwise the remaining outputs get
        // compacted away and the provider rejects the orphaned tool_calls with
        // "No tool output found for function call".
        while ($head_end < $tail_start) {
            $last = is_array($session[$head_end - 1] ?? null)
                ? $session[$head_end - 1]
                : (array) ($session[$head_end - 1] ?? []);
            $next = is_array($session[$head_end] ?? null) ? $session[$head_end] : (array) ($session[$head_end] ?? []);
            $last_has_tool_calls = ($last['role'] ?? '') === 'assistant' && ($last['tool_calls'] ?? []) !== [];
            $last_is_tool = ($last['role'] ?? '') === 'tool';
            $next_is_tool = ($next['role'] ?? '') === 'tool';
            if (($last_has_tool_calls || $last_is_tool) && $next_is_tool) {
                $head_end++;
                continue;
            }
            break;
        }

        // grow tail backward so it doesn't START with a `tool` message — the
        // matching assistant tool_calls would be in the summary and template
        // would orphan it. shift left until tail starts on user/assistant.
        while ($tail_start > $head_end) {
            $first = is_array($session[$tail_start] ?? null)
                ? $session[$tail_start]
                : (array) ($session[$tail_start] ?? []);
            if (($first['role'] ?? '') === 'tool') {
                $tail_start--;
                continue;
            }
            // also: if tail starts with an assistant that has only `content`
            // referring to a prior tool result (e.g. post-tool-turn), that's
            // ok — assistant text after a tool result is a legal end-of-turn.
            // we only correct the tool-as-first case above.
            break;
        }

        for ($message_index = 0; $message_index < count($session); $message_index++) {
            $message = is_array($session[$message_index] ?? null)
                ? $session[$message_index]
                : (array) ($session[$message_index] ?? []);
            if (($message['role'] ?? null) !== 'assistant' || ($message['tool_calls'] ?? []) === []) {
                continue;
            }
            $batch_end = $message_index + 1;
            while ($batch_end < count($session)) {
                $batch_message = is_array($session[$batch_end] ?? null)
                    ? $session[$batch_end]
                    : (array) ($session[$batch_end] ?? []);
                if (($batch_message['role'] ?? null) !== 'tool') {
                    break;
                }
                $batch_end++;
            }
            $head_splits_batch = $message_index < $head_end && $head_end < $batch_end;
            $tail_splits_batch = $message_index < $tail_start && $tail_start < $batch_end;
            if (!$head_splits_batch && !$tail_splits_batch) {
                continue;
            }
            $head_end = min($head_end, $message_index);
            $tail_start = min($tail_start, $message_index);
        }

        return [$head_end, $tail_start];
    }

    /**
     * Include paths from both the previous summary and the current messages.
     */
    private function compactTranscript(array $middle): array
    {
        // ---- flatten middle to plain-text transcript ----------------------
        // recursive extractor (closure so we don't need a named helper) —
        // handles all provider shapes: OpenAI blocks, Anthropic content
        // blocks, Google parts. pulls strings from any `text`/`content`/
        // `parts` key and numeric indexes, ignoring meta keys like `type`.
        $extract = static function (mixed $node) use (&$extract): string {
            if ($node === null) {
                return '';
            }
            if (is_string($node)) {
                return $node;
            }
            if (is_object($node)) {
                $node = (array) $node;
            }
            if (!is_array($node)) {
                return '';
            }
            $parts = [];
            foreach ($node as $k => $v) {
                if (in_array($k, ['text', 'content', 'parts'], strict: true) || is_int($k)) {
                    $parts[] = $extract($v);
                }
            }
            return trim(implode(' ', array_filter($parts, static fn($p) => $p !== '')));
        };
        $prior_summary_marker = '[Zusammenfassung des bisherigen Verlaufs';
        $transcript_lines = [];
        foreach ($middle as $msg) {
            $msg_arr = is_array($msg) ? $msg : (array) $msg;
            $role = $msg_arr['role'] ?? 'unknown';
            $text = $extract($msg_arr['content'] ?? ($msg_arr['parts'] ?? null));
            if ($text !== '' && str_contains($text, $prior_summary_marker)) {
                continue;
            }
            if ($text === '') {
                // tool-call envelope without text — preserve tool name/args so
                // the summarizer knows what happened
                $text = match (true) {
                    ($msg_arr['tool_calls'] ?? []) !== [] => '[tool_calls] ' .
                        substr((string) json_encode($msg_arr['tool_calls']), offset: 0, length: 500),
                    ($msg_arr['function_call'] ?? []) !== [] => '[function_call] ' .
                        substr((string) json_encode($msg_arr['function_call']), offset: 0, length: 500),
                    default => $text
                };
            }
            if ($text !== '') {
                $transcript_lines[] = strtoupper((string) $role) . ': ' . $text;
            }
        }
        $transcript = implode("\n\n", $transcript_lines);
        $preserved_paths = [];
        $collect_paths = static function (mixed $node) use (&$collect_paths, &$preserved_paths): void {
            if (is_object($node)) {
                $node = (array) $node;
            }
            if (is_array($node)) {
                foreach ($node as $value) {
                    $collect_paths($value);
                }
                return;
            }
            if (!is_string($node)) {
                return;
            }
            $text = str_replace('\\/', replace: '/', subject: $node);
            $candidate = trim($text);
            if (
                !str_contains($candidate, "\n") &&
                preg_match('#^(?:/(?:host|var|tmp|home|root|mnt)/|[A-Za-z]:\\\\)#u', $candidate) === 1
            ) {
                $preserved_paths[rtrim($candidate, characters: " \t.,;:!?\"'`)]}>\\")] = true;
            }
            if (
                preg_match_all(
                    '#(?<![A-Za-z0-9])(?:/(?:host|var|tmp|home|root|mnt)/[^\r\n\"\'`<>]+|[A-Za-z]:\\\\[^\r\n\"\'`<>]+)#u',
                    $text,
                    $matches
                ) === false
            ) {
                return;
            }
            foreach ($matches[0] as $path) {
                $preserved_paths[rtrim($path, characters: " \t.,;:!?\"'`)]}>\\")] = true;
            }
        };
        $collect_paths($middle);
        $collect_paths($this->auto_compact_summary);

        return [$transcript, $preserved_paths];
    }

    /**
     * Use an isolated session to avoid recursively compacting this one.
     */
    private function summarizeTranscript(string $transcript): ?string
    {
        // ---- nested summarizer call ---------------------------------------
        $system_prompt =
            'Du bist ein Kontext-Komprimierer. Fasse den folgenden Gesprächsverlauf strukturiert zusammen, ' .
            'sodass ein nachfolgender Assistent ohne den vollen Verlauf weiterarbeiten kann.' .
            "\n\n" .
            'Bewahre unbedingt:' .
            "\n" .
            '- Nutzer-Ziel und offene Fragen' .
            "\n" .
            '- Bereits ausgeführte Tool-Aufrufe mit ihren Argumenten und Ergebnis-Kernfakten (z.B. "fetch_mails mit limit=10 ergab 10 Mails, Betreffe: ...")' .
            "\n" .
            '- Vom Nutzer geäußerte Präferenzen und Entscheidungen' .
            "\n" .
            '- Wichtige Werte (IDs, Namen, Datumsangaben und sämtliche Dateipfade) die im weiteren Verlauf referenziert werden könnten' .
            "\n\n" .
            'Format: Markdown mit Abschnitten "Ziel", "Ausgeführte Aktionen", "Schlüsselwerte", "Offene Punkte".' .
            "\n" .
            'Kürze aggressiv. Keine Prosa-Einleitung, kein "Zusammenfassung:" am Anfang.';
        $user_prompt = '';
        if ($this->auto_compact_summary !== null && $this->auto_compact_summary !== '') {
            $user_prompt .=
                "Bisherige Zusammenfassung (weiterführen und ergänzen):\n\n" .
                $this->auto_compact_summary .
                "\n\n----\n\n";
        }
        $user_prompt .= "Neu hinzugekommener Verlauf (diesen integrieren):\n\n" . $transcript;

        $new_summary = null;
        try {
            // fresh session per summarizer run — a stable suffix would collide
            // across successive compactions within the same process because
            // aihelper's constructor keeps stale data when history is empty
            // (__::x([]) === false, so history: [] does not overwrite).
            $summarizer = self::create(
                provider: $this->name,
                model: $this->model,
                temperature: 0.0,
                api_key: $this->api_key,

                log: $this->log,
                max_tries: 1,
                session_id: $this->session_id . '::compact::' . uniqid('', more_entropy: true),
                history: [],
                stream: false,
                url: $this->url,
                enable_thinking: false,
                auto_compact: false
            );
            if ($summarizer instanceof self) {
                $summarizer->prependPromptToSession($system_prompt);
                $result = $summarizer->ask($user_prompt);
                // drop ephemeral summarizer session so long-running worker
                // processes don't accumulate dead compact-sessions
                $sid = $summarizer->getSessionId();
                if ($sid !== null) {
                    unset(self::$sessions[$sid]);
                }
                if (($result['success'] ?? false) === true) {
                    $text = is_string($result['response'] ?? null) ? trim($result['response']) : '';
                    if (
                        $text !== '' &&
                        preg_match(
                            '/^#{1,3}\s+(?:Ziel|Ausgef.uhrte Aktionen|Schl.sselwerte|Offene Punkte)\b/miu',
                            $text
                        ) === 1
                    ) {
                        $new_summary = $text;
                    }
                    if ($text !== '' && $new_summary === null) {
                        $this->log('⚠️ auto_compact: summarizer returned an unusable summary');
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->log('⚠️ auto_compact summarizer error: ' . $e->getMessage());
        }

        return $new_summary;
    }

    /**
     * Keep a bounded fallback and restore paths omitted by the summarizer.
     */
    private function completeSummary(?string $new_summary, string $transcript, array $preserved_paths): ?string
    {
        // ---- apply result to session --------------------------------------
        if ($new_summary === null) {
            $fallback_transcript = trim($transcript);
            $fallback_limit = 24_000;
            if (mb_strlen($fallback_transcript) > $fallback_limit) {
                $fallback_transcript =
                    mb_substr($fallback_transcript, start: 0, length: intdiv($fallback_limit, num2: 2)) .
                    "\n\n[... Verlauf für die Komprimierung gekürzt ...]\n\n" .
                    mb_substr($fallback_transcript, -intdiv($fallback_limit, num2: 2));
            }
            $prior_summary = trim((string) $this->auto_compact_summary);
            if ($prior_summary !== '' && $fallback_transcript !== '') {
                $new_summary = $prior_summary . "\n\n## Neu hinzugekommener Verlauf\n\n" . $fallback_transcript;
            }
            if ($prior_summary !== '' && $fallback_transcript === '') {
                $new_summary = $prior_summary;
            }
            if ($prior_summary === '' && $fallback_transcript !== '') {
                $new_summary = "## Ziel und Verlauf\n\n" . $fallback_transcript;
            }
        }
        if ($preserved_paths !== []) {
            $paths_section =
                "## Dateipfade\n" .
                implode("\n", array_map(static fn($path): string => '- `' . $path . '`', array_keys($preserved_paths)));
            if ($new_summary === null) {
                $new_summary = $paths_section;
            }
            if (!str_contains($new_summary, $paths_section)) {
                $new_summary .= "\n\n" . $paths_section;
            }
        }

        return $new_summary;
    }

    /**
     * Leave the latest unanswered tool result intact.
     */
    private function pendingTailStart(array $tail): int
    {
        // Processed large payloads are represented by the summary. Keep only
        // the final unanswered tool result intact for the immediate next call.
        $pending_tail_start = count($tail);
        while ($pending_tail_start > 0) {
            $pending_entry = is_array($tail[$pending_tail_start - 1] ?? null)
                ? $tail[$pending_tail_start - 1]
                : (array) ($tail[$pending_tail_start - 1] ?? []);
            $is_pending_tool_result = ($pending_entry['role'] ?? null) === 'tool';
            $is_pending_function_result = ($pending_entry['type'] ?? null) === 'function_call_output';
            $is_pending_anthropic_result =
                ($pending_entry['role'] ?? null) === 'user' &&
                is_array($pending_entry['content'] ?? null) &&
                array_filter(
                    $pending_entry['content'],
                    static fn(mixed $block): bool => is_array($block) && ($block['type'] ?? null) === 'tool_result'
                ) !== [];
            $is_pending_google_result =
                ($pending_entry['role'] ?? null) === 'user' &&
                is_array($pending_entry['parts'] ?? null) &&
                array_filter(
                    $pending_entry['parts'],
                    static fn(mixed $part): bool => is_array($part) && isset($part['functionResponse'])
                ) !== [];
            $is_pending_image_message =
                ($pending_entry['role'] ?? null) === 'user' &&
                is_array($pending_entry['content'] ?? null) &&
                array_filter(
                    $pending_entry['content'],
                    static fn(mixed $block): bool => is_array($block) &&
                        in_array($block['type'] ?? null, ['image', 'image_url', 'input_image'], strict: true)
                ) !== [];
            if (
                !$is_pending_tool_result &&
                !$is_pending_function_result &&
                !$is_pending_anthropic_result &&
                !$is_pending_google_result &&
                !$is_pending_image_message
            ) {
                break;
            }
            $pending_tail_start--;
        }

        return $pending_tail_start;
    }

    /**
     * Persist the exact compacted session used for the next turn.
     */
    private function applyCompaction(array $head, array $tail, string $new_summary): void
    {
        $this->auto_compact_summary = $new_summary;
        $summary_banner =
            "[Zusammenfassung des bisherigen Verlaufs — die zwischen den initialen Instruktionen und den letzten Turns liegenden Nachrichten wurden komprimiert]\n\n" .
            $new_summary;
        $summary_message = $this->bringPromptInFormat($summary_banner);
        $pending_tail_start = $this->pendingTailStart($tail);

        $payloads_removed = 0;
        $head = self::replaceOversizedContextPayloadsWithStubs($head, $payloads_removed);
        $processed_tail = self::replaceOversizedContextPayloadsWithStubs(
            array_slice($tail, offset: 0, length: $pending_tail_start),
            $payloads_removed
        );
        $tail = array_merge($processed_tail, array_slice($tail, $pending_tail_start));
        if ($payloads_removed > 0) {
            $this->log(
                '🖼️ auto_compact: stripped ' .
                    $payloads_removed .
                    ' processed large tool/image payload(s) from head/tail'
            );
        }
        self::$sessions[$this->session_id] = array_merge($head, [$summary_message], $tail);
        // persist a full JSON snapshot (summary + compacted session). on the
        // next process boot the rehydration block at the top of this function
        // splices this snapshot in front of any new messages from the freshly
        // loaded history, so the (slow) compact pass runs only when the
        // threshold is actually re-breached — not on every worker pickup.
        if ($this->auto_compact_cache !== null) {
            $cache_payload = json_encode(
                [
                    'summary' => $new_summary,
                    'session' => self::$sessions[$this->session_id]
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            if ($cache_payload !== false && file_put_contents($this->auto_compact_cache, $cache_payload) === false) {
                $this->log('⚠️ auto_compact: failed to persist cache to ' . $this->auto_compact_cache);
            }
        }
    }

    /**
     * Unwrap weak-tool-caller envelope mimicry.
     *
     * Some open-weight models (observed: gemma-4-31b-it) over-mimic the openai
     * tool-call schema example shown in the system prompt and emit the FULL
     * wrapper {"name": "<tool>", "arguments": {...}} INSIDE the arguments
     * payload, instead of just the inner args object. This helper detects the
     * wrapped pattern and unwraps it once. It is conservative: it only unwraps
     * when the outer args are exactly {name: <string>, arguments: <object>}
     * AND the inner name matches the actual tool name (so legitimate tools
     * with literal "name"/"arguments" parameters are not mis-unwrapped).
     */
    protected function unwrapMimickedToolArgs(string $tool_name, array $args): array
    {
        if (count($args) !== 2) {
            return $args;
        }
        if (!array_key_exists('name', $args) || !array_key_exists('arguments', $args)) {
            return $args;
        }
        if (!is_string($args['name']) || !is_array($args['arguments'])) {
            return $args;
        }
        if ($args['name'] !== $tool_name) {
            return $args;
        }
        $this->log('unwrapped envelope-mimicked tool args for "' . $tool_name . '"', 'local tool loop');
        return $args['arguments'];
    }

    protected function runLocalToolLoop(array $return): array
    {
        $is_anthropic = in_array($this->name, ['anthropic', 'xai', 'deepseek'], strict: true);
        $is_google = $this->name === 'google';
        $is_chat_completions = in_array($this->name, ['openrouter', 'llamacpp', 'nvidia', 'cliproxyapi'], strict: true);
        $max_tool_rounds = 200;
        // loop-guard: track consecutive identical (name, args) tool calls and
        // short-circuit after the threshold so that weak tool-callers (observed
        // with gemma-4) don't spin on a "verification" tool until $max_tool_rounds.
        $repeat_signature = null;
        $repeat_count = 0;
        $repeat_threshold = 3;
        // cumulative loop-guard: count how often each (name, args) signature
        // has appeared across this whole ask() call AND store a hash of every
        // result it produced. when a signature has been seen >= cumulative
        // threshold times AND every single one of those calls produced a
        // byte-identical result, the model is clearly not making progress —
        // this catches the alternating-pattern loops the consecutive guard
        // above misses (e.g. click→snapshot→click→snapshot where the snapshot
        // keeps returning the same page state because the click doesn't
        // actually navigate). safe for long browser sessions: each new page
        // yields a different snapshot result, so the *unique*-results count
        // grows and the cumulative guard never trips.
        $signature_results = [];
        $cumulative_threshold = 5;
        while ($max_tool_rounds > 0) {
            // extract pending tool calls from session
            $tool_calls = $this->pendingLocalCalls($is_google, $is_anthropic, $is_chat_completions);
            if ($tool_calls === []) {
                break;
            }
            $this->log(count($tool_calls) . ' tool call(s)', 'local tool loop');
            $tool_results = $this->executeLocalBatch(
                $tool_calls,
                $repeat_signature,
                $repeat_count,
                $repeat_threshold,
                $signature_results,
                $cumulative_threshold
            );
            $this->limitToolBatch($tool_results);
            // append tool results in provider-specific format
            $this->appendLocalResults($tool_results, $is_google, $is_anthropic, $is_chat_completions);
            $this->stubOversizedFileBlocks();
            $this->emitStreamBlockSeparator();

            // Retry the follow-up LLM call honoring max_tries so transient
            // empty responses (e.g. llama.cpp slot contention under parallel
            // load) get a chance to recover. Mirrors the retry loop in ask().
            // add_prompt_to_session stays false — there is no user prompt in
            // tool-loop follow-ups — so the simple "only retry if failed"
            // condition is sufficient without the first-attempt guard that
            // ask() needs.
            // also re-run auto-compact here: tool results can balloon the
            // session beyond the model's context length between iterations,
            // and ask()'s single up-front call cannot foresee that.
            $this->autoCompactSession();
            $return = $this->requestAfterTools($return);
            $max_tool_rounds--;
        }
        return $return;
    }

    /**
     * Read only unanswered calls from the latest assistant turn.
     */
    private function pendingLocalCalls(bool $is_google, bool $is_anthropic, bool $is_chat_completions): array
    {
        $tool_calls = [];
        $session = self::$sessions[$this->session_id] ?? [];
        if ($is_google) {
            // google: functionCall parts inside last model message
            $last = $session !== [] ? end($session) : null;
            if ($last !== null && isset($last['role']) && $last['role'] === 'model' && isset($last['parts'])) {
                foreach ($last['parts'] as $part) {
                    $fc = is_object($part) ? $part->functionCall ?? null : $part['functionCall'] ?? null;
                    if ($fc !== null) {
                        $name = is_object($fc) ? $fc->name : $fc['name'];
                        $args = is_object($fc) ? (array) ($fc->args ?? []) : $fc['args'] ?? [];
                        $args = $this->unwrapMimickedToolArgs($name, $args);
                        $tool_calls[] = [
                            'id' => $name,
                            'name' => $name,
                            'arguments' => $args
                        ];
                    }
                }
            }
            return $tool_calls;
        }

        if ($is_anthropic) {
            // anthropic: tool_use blocks inside last assistant message content
            $last = $session !== [] ? end($session) : null;
            if (
                $last !== null &&
                isset($last['role']) &&
                $last['role'] === 'assistant' &&
                isset($last['content']) &&
                is_array($last['content'])
            ) {
                foreach ($last['content'] as $block) {
                    $type = is_object($block) ? $block->type ?? null : $block['type'] ?? null;
                    if ($type === 'tool_use') {
                        $name = is_object($block) ? $block->name : $block['name'];
                        $args = is_object($block) ? (array) ($block->input ?? []) : $block['input'] ?? [];
                        $args = $this->unwrapMimickedToolArgs($name, $args);
                        $tool_calls[] = [
                            'id' => is_object($block) ? $block->id : $block['id'],
                            'name' => $name,
                            'arguments' => $args
                        ];
                    }
                }
            }
            return $tool_calls;
        }

        if ($is_chat_completions) {
            // chat completions: tool_calls inside last assistant message
            $last = $session !== [] ? end($session) : null;
            if (
                $last !== null &&
                isset($last['role']) &&
                $last['role'] === 'assistant' &&
                isset($last['tool_calls']) &&
                is_array($last['tool_calls'])
            ) {
                foreach ($last['tool_calls'] as $tc) {
                    $name = $tc['function']['name'] ?? '';
                    $args = json_decode($tc['function']['arguments'] ?? '{}', associative: true) ?: [];
                    // unwrap envelope-mimicking args produced by some weak tool-callers
                    // (observed with gemma-4): the model emits the FULL openai tool-call
                    // wrapper {"name":"...","arguments":{...}} INSIDE the arguments string
                    // instead of just the inner args object. detect and unwrap.
                    $args = $this->unwrapMimickedToolArgs($name, $args);
                    $tool_calls[] = [
                        'id' => $tc['id'] ?? '',
                        'name' => $name,
                        'arguments' => $args
                    ];
                }
            }
            return $tool_calls;
        }

        // responses api: function_call items as top-level session entries
        for ($i = count($session) - 1; $i >= 0; $i--) {
            if (($session[$i]['type'] ?? null) !== 'function_call') {
                break;
            }
            $name = $session[$i]['name'];
            $args = json_decode($session[$i]['arguments'], associative: true) ?? [];
            $args = $this->unwrapMimickedToolArgs($name, $args);
            $tool_calls[] = [
                'id' => $session[$i]['call_id'],
                'name' => $name,
                'arguments' => $args
            ];
        }

        return $tool_calls;
    }

    /**
     * Preserve structured errors and image blocks separately.
     */
    private function decodeLocalResult(mixed $result): array
    {
        $tool_images = [];
        $transcript_failed = false;
        if ($result === null) {
            $output = 'Error: tool call failed (no response from MCP server)';
            $transcript_failed = true;
            return [$output, $tool_images, $transcript_failed];
        }

        if (($result['result']['isError'] ?? false) === true) {
            $output = json_encode(
                [
                    'isError' => true,
                    'content' => $result['result']['content'] ?? []
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
            $transcript_failed = true;
            return [$output, $tool_images, $transcript_failed];
        }

        if (isset($result['result']['content']) && is_array($result['result']['content'])) {
            $parts = [];
            foreach ($result['result']['content'] as $item) {
                if (($item['type'] ?? null) === 'image' && is_string($item['data'] ?? null)) {
                    $tool_images[] = [
                        'data' => $item['data'],
                        'mime_type' => $item['mimeType'] ?? ($item['mime_type'] ?? 'image/png')
                    ];
                    continue;
                }
                $parts[] = $item['text'] ?? json_encode($item, JSON_UNESCAPED_UNICODE);
            }
            $output = implode("\n", $parts);
            if ($output === '' && $tool_images !== []) {
                $output =
                    'Tool returned ' . count($tool_images) . ' image' . (count($tool_images) === 1 ? '' : 's') . '.';
            }
            return [$output, $tool_images, $transcript_failed];
        }

        $output = json_encode($result, JSON_UNESCAPED_UNICODE);

        return [$output, $tool_images, $transcript_failed];
    }

    /**
     * Emit a matching transcript completion even for an unknown tool.
     */
    private function executeLocalCall(array $tc): array
    {
        $tool_images = [];
        $transcript_failed = false;
        $transcript_id = $this->emitTranscript(
            null,
            $this->toolTranscriptLabel((string) $tc['name'], $tc['arguments']),
            'running',
            $tc['arguments']
        );
        switch (true) {
            case !isset($this->mcp_servers_tools_map[$tc['name']]):
                $this->log('unknown tool: ' . $tc['name'], 'local tool loop');
                $output = 'Error: unknown tool "' . $tc['name'] . '"';
                $transcript_failed = true;
                break;
            default:
                $server = $this->mcp_servers_tools_map[$tc['name']];

                $this->log(
                    $tc['name'] . '(' . json_encode($tc['arguments'], JSON_UNESCAPED_UNICODE) . ')',
                    'local tool call'
                );
                if ($this->stream === true) {
                    echo ": keepalive\n\n";
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
                $result = static::callMcpTool(
                    name: $tc['name'],
                    args: $tc['arguments'],
                    url: $server['url'],
                    authorization_token: $server['authorization_token']
                );
                [$output, $tool_images, $transcript_failed] = $this->decodeLocalResult($result);

                $max_output_chars = min(150_000, max(50_000, (int) ($this->getContextLengthForModel() * 0.75)));
                $output = $this->truncateLocalToolOutput($output, $max_output_chars);
                $this->log(mb_substr($output, start: 0, length: 200), 'local tool result');
                break;
        }
        $this->emitTranscript(
            $transcript_id,
            $this->toolTranscriptLabel((string) $tc['name'], $tc['arguments']),
            $transcript_failed ? 'error' : 'completed',
            $output
        );

        return [$output, $tool_images];
    }

    /**
     * Check both consecutive and cumulative identical results.
     */
    private function rejectRepeatedCall(
        array $tc,
        int $repeat_count,
        int $repeat_threshold,
        string $signature,
        array $signature_results,
        int $cumulative_threshold,
        array &$tool_results
    ): bool {
        if ($repeat_count > $repeat_threshold) {
            $this->emitTranscript(
                null,
                $this->toolTranscriptLabel((string) $tc['name'], $tc['arguments']),
                'error',
                'Loop guard stopped repeated identical calls.'
            );
            $this->log(
                'loop-guard tripped for "' . $tc['name'] . '" after ' . $repeat_threshold . ' identical calls',
                'local tool loop'
            );
            $tool_results[] = [
                'id' => $tc['id'],
                'name' => $tc['name'],
                'output' =>
                    'Error: this tool was already called ' .
                    $repeat_threshold .
                    ' times with identical arguments and produced the same result each time. ' .
                    'STOP repeating this call. The previous result is final — proceed to the next step in the task, or finalize your answer.'
            ];
            return true;
        }
        // cumulative guard: identical args + identical results
        // accumulating without intermediate progress
        $prev_hashes = $signature_results[$signature] ?? [];
        if (count($prev_hashes) >= $cumulative_threshold && count(array_unique($prev_hashes)) === 1) {
            $this->emitTranscript(
                null,
                $this->toolTranscriptLabel((string) $tc['name'], $tc['arguments']),
                'error',
                'Loop guard stopped repeated identical results.'
            );
            $this->log(
                'loop-guard tripped (cumulative): "' .
                    $tc['name'] .
                    '" called ' .
                    count($prev_hashes) .
                    ' times with identical args + identical results',
                'local tool loop'
            );
            $tool_results[] = [
                'id' => $tc['id'],
                'name' => $tc['name'],
                'output' =>
                    'Error: this tool has already been called ' .
                    count($prev_hashes) .
                    ' times with identical arguments AND every call returned a byte-identical result. ' .
                    'The page/system state is not changing — continuing with this approach will keep producing the same result. ' .
                    'CHANGE STRATEGY: try a different tool, different parameters, or finalize your answer.'
            ];
            return true;
        }
        return false;
    }

    /**
     * Carry repetition counters across all rounds of the current turn.
     */
    private function executeLocalBatch(
        array $tool_calls,
        ?string &$repeat_signature,
        int &$repeat_count,
        int $repeat_threshold,
        array &$signature_results,
        int $cumulative_threshold
    ): array {
        $tool_results = [];
        foreach ($tool_calls as $tc) {
            if (isset($this->mcp_servers_tools_map[$tc['name']])) {
                foreach ($this->mcp_servers_tools_map[$tc['name']]['default_arguments'] ?? [] as $key => $value) {
                    if (
                        !array_key_exists($key, $tc['arguments']) ||
                        $tc['arguments'][$key] === null ||
                        (is_string($tc['arguments'][$key]) && trim($tc['arguments'][$key]) === '')
                    ) {
                        $tc['arguments'][$key] = $value;
                    }
                }
                foreach ($this->mcp_servers_tools_map[$tc['name']]['forced_arguments'] ?? [] as $key => $value) {
                    $tc['arguments'][$key] = is_callable($value) ? $value($tc['arguments']) : $value;
                }
            }
            // loop-guard: if the same (name, args) is emitted N times in a row,
            // refuse to execute and return a forceful stop-instruction to the model.
            $signature = $tc['name'] . '|' . json_encode($tc['arguments'], JSON_UNESCAPED_UNICODE);
            $repeat_count = $signature === $repeat_signature ? $repeat_count + 1 : 1;
            $repeat_signature = $signature;
            if (
                $this->rejectRepeatedCall(
                    $tc,
                    $repeat_count,
                    $repeat_threshold,
                    $signature,
                    $signature_results,
                    $cumulative_threshold,
                    $tool_results
                )
            ) {
                continue;
            }

            [$output, $tool_images] = $this->executeLocalCall($tc);

            // record the hash of this round's output for the cumulative
            // loop-guard. this happens unconditionally (also for unknown-
            // tool errors) so a model that keeps calling a non-existent
            // tool also gets caught after $cumulative_threshold attempts.
            $result_signature = (string) $output;
            foreach ($tool_images as $tool_image) {
                $result_signature .= '|' . $tool_image['mime_type'] . ':' . hash('sha256', $tool_image['data']);
            }
            $signature_results[$signature][] = md5($result_signature);
            $tool_results[] = [
                'id' => $tc['id'],
                'name' => $tc['name'],
                'output' => $output,
                'images' => $tool_images
            ];
        }

        return $tool_results;
    }

    /**
     * Redistribute unused space among oversized results.
     */
    private function limitToolBatch(array &$tool_results): void
    {
        $max_tool_batch_chars = min(150_000, max(50_000, (int) ($this->getContextLengthForModel() * 0.75)));
        $tool_batch_chars = array_sum(
            array_map(static fn(array $result): int => mb_strlen($result['output']), $tool_results)
        );
        if ($tool_batch_chars > $max_tool_batch_chars && $tool_results !== []) {
            $remaining_indices = array_keys($tool_results);
            $remaining_chars = $max_tool_batch_chars;
            while ($remaining_indices !== []) {
                $max_result_chars = max(1, intdiv($remaining_chars, count($remaining_indices)));
                $oversized_indices = [];
                foreach ($remaining_indices as $result_index) {
                    $result_length = mb_strlen($tool_results[$result_index]['output']);
                    if ($result_length > $max_result_chars) {
                        $oversized_indices[] = $result_index;
                        continue;
                    }
                    $remaining_chars -= $result_length;
                }
                if (count($oversized_indices) === count($remaining_indices)) {
                    foreach ($oversized_indices as $result_index) {
                        $tool_results[$result_index]['output'] = $this->truncateLocalToolOutput(
                            $tool_results[$result_index]['output'],
                            $max_result_chars
                        );
                    }
                    break;
                }
                $remaining_indices = $oversized_indices;
            }
        }
    }

    /**
     * Group tool images in a following user message.
     */
    private function appendChatToolResults(array $tool_results): void
    {
        foreach ($tool_results as $tr) {
            self::$sessions[$this->session_id][] = [
                'role' => 'tool',
                'tool_call_id' => $tr['id'],
                'content' => $tr['output']
            ];
        }
        $image_content = [];
        foreach ($tool_results as $tr) {
            foreach ($tr['images'] ?? [] as $tool_image) {
                $image_content[] = [
                    'type' => 'image_url',
                    'image_url' => [
                        'url' => 'data:' . $tool_image['mime_type'] . ';base64,' . $tool_image['data'],
                        'detail' => 'auto'
                    ]
                ];
            }
        }
        if ($image_content !== []) {
            array_unshift($image_content, [
                'type' => 'text',
                'text' => 'Images returned by the preceding tool call.'
            ]);
            self::$sessions[$this->session_id][] = [
                'role' => 'user',
                'content' => $image_content
            ];
        }
    }

    /**
     * Keep native tool references when writing results back into history.
     */
    private function appendLocalResults(
        array $tool_results,
        bool $is_google,
        bool $is_anthropic,
        bool $is_chat_completions
    ): void {
        if ($is_google) {
            $response_parts = [];
            foreach ($tool_results as $tr) {
                $response_parts[] = [
                    'functionResponse' => [
                        'name' => $tr['name'],
                        'response' => ['result' => $tr['output']]
                    ]
                ];
                foreach ($tr['images'] ?? [] as $tool_image) {
                    $response_parts[] = [
                        'inlineData' => [
                            'mimeType' => $tool_image['mime_type'],
                            'data' => $tool_image['data']
                        ]
                    ];
                }
            }
            self::$sessions[$this->session_id][] = [
                'role' => 'user',
                'parts' => $response_parts
            ];
            return;
        }

        if ($is_anthropic) {
            $result_blocks = [];
            foreach ($tool_results as $tr) {
                $result_content = [['type' => 'text', 'text' => $tr['output']]];
                foreach ($tr['images'] ?? [] as $tool_image) {
                    $result_content[] = [
                        'type' => 'image',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => $tool_image['mime_type'],
                            'data' => $tool_image['data']
                        ]
                    ];
                }
                $result_blocks[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => $tr['id'],
                    'content' => $result_content
                ];
            }
            self::$sessions[$this->session_id][] = [
                'role' => 'user',
                'content' => $result_blocks
            ];
            return;
        }

        if ($is_chat_completions) {
            $this->appendChatToolResults($tool_results);
            return;
        }

        foreach ($tool_results as $tr) {
            $function_output = [['type' => 'input_text', 'text' => $tr['output']]];
            foreach ($tr['images'] ?? [] as $tool_image) {
                $function_output[] = [
                    'type' => 'input_image',
                    'image_url' => 'data:' . $tool_image['mime_type'] . ';base64,' . $tool_image['data'],
                    'detail' => 'auto'
                ];
            }
            self::$sessions[$this->session_id][] = [
                'type' => 'function_call_output',
                'call_id' => $tr['id'],
                'output' => $function_output
            ];
        }
    }

    /**
     * Keep the running cost when converting a runaway stream to a retry.
     */
    private function continueLocalTurn(array $return, bool &$transient_retry): array
    {
        try {
            $return = $this->askThis(
                prompt: null,
                files: null,
                add_prompt_to_session: false,
                prev_output_text: null,
                prev_costs: $return['costs']
            );
        } catch (\RuntimeException $e) {
            switch (true) {
                case str_starts_with($e->getMessage(), 'whitespace runaway'):
                    $this->log('⚠️ caught whitespace runaway (tool-loop) — converting to retry: ' . $e->getMessage());
                    $return = [
                        'response' => 'whitespace runaway detected, retrying',
                        'success' => false,
                        'costs' => $return['costs'] ?? 0.0
                    ];
                    break;
                case $this->isTransientRequestError($e->getMessage()):
                    $this->log('⚠️ transient request error (tool-loop) — retrying: ' . $e->getMessage());
                    $return = [
                        'response' => $e->getMessage(),
                        'success' => false,
                        'costs' => $return['costs'] ?? 0.0
                    ];
                    $transient_retry = true;
                    break;
                default:
                    throw $e;
            }
        }

        return $return;
    }

    /**
     * Retry the model request without executing the completed tools again.
     */
    private function requestAfterTools(array $return): array
    {
        $return['success'] = false;
        $max_tries = $this->max_tries;
        $extra_transient_retries = max(0, 3 - $this->max_tries);
        $extra_availability_retries = max(0, 9 - $this->max_tries);
        $transient_retry = false;
        $availability_retry = false;
        $attempt = 0;
        while ($return['success'] === false && $max_tries > 0) {
            if ($attempt > 0) {
                $backoff_s = $this->retryBackoffSeconds($attempt, $transient_retry, $availability_retry);
                $this->log('⚠️ tries left: ' . $max_tries . ' — backoff ' . $backoff_s . 's');
                if ($backoff_s > 0) {
                    sleep($backoff_s);
                }
            }
            $transient_retry = false;
            $availability_retry = false;
            $return = $this->continueLocalTurn($return, $transient_retry);

            $retryResponse = '';
            if ($return['success'] === false && $this->isTransientRequestError($return['response'] ?? '')) {
                $transient_retry = true;
                $retryResponse = is_string($return['response'] ?? null)
                    ? strtolower($return['response'])
                    : strtolower(
                        json_encode($return['response'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''
                    );
                $availability_retry =
                    str_contains($retryResponse, 'auth_unavailable') ||
                    str_contains($retryResponse, 'no auth available') ||
                    str_contains($retryResponse, 'connection refused') ||
                    str_contains($retryResponse, 'no response from provider') ||
                    str_contains($retryResponse, 'too many concurrent requests') ||
                    str_contains($retryResponse, 'temporarily unavailable') ||
                    str_contains($retryResponse, 'overloaded') ||
                    str_contains($retryResponse, 'upstream connect error') ||
                    str_contains($retryResponse, 'connection termination') ||
                    str_contains($retryResponse, 'http 520') ||
                    str_contains($retryResponse, 'error code: 520') ||
                    str_contains($retryResponse, '(http 0)');
            }
            if ($availability_retry) {
                $maximum_availability_tries =
                    str_contains($retryResponse, 'auth_unavailable') ||
                    str_contains($retryResponse, 'no auth available')
                        ? 3
                        : 9;
                if ($attempt + 1 < $maximum_availability_tries && $extra_availability_retries > 0) {
                    $extra_availability_retries--;
                    $max_tries++;
                }
            }
            if (!$availability_retry && $transient_retry && $extra_transient_retries > 0) {
                $extra_transient_retries--;
                $max_tries++;
            }

            $this->log($return, 'local tool loop return');
            $attempt++;
            $max_tries--;
        }

        return $return;
    }

    // read a key from a block that may be an array or a stdClass (rehydrated history)
    private function blockGet(mixed $container, string $key): mixed
    {
        if (is_object($container)) {
            return $container->$key ?? null;
        }
        return is_array($container) ? $container[$key] ?? null : null;
    }

    // detect an inline file/image block across the provider dialects. returns
    // [payload, filename|null, stub-factory] or null when it is not one.
    private function detectInlineFileBlock(mixed $block): ?array
    {
        $type = $this->blockGet($block, 'type');
        // openai responses api
        if ($type === 'input_file' || $type === 'input_image') {
            $payload =
                $type === 'input_file' ? $this->blockGet($block, 'file_data') : $this->blockGet($block, 'image_url');
            return [
                $payload,
                $this->blockGet($block, 'filename'),
                static fn(string $text) => ['type' => 'input_text', 'text' => $text]
            ];
        }
        // chat completions (openrouter/llamacpp/nvidia/cliproxyapi)
        if ($type === 'file') {
            $file = $this->blockGet($block, 'file');
            return [
                $this->blockGet($file, 'file_data'),
                $this->blockGet($file, 'filename'),
                static fn(string $text) => ['type' => 'text', 'text' => $text]
            ];
        }
        if ($type === 'image_url') {
            $url = $this->blockGet($block, 'image_url');
            return [
                is_string($url) ? $url : $this->blockGet($url, 'url'),
                null,
                static fn(string $text) => ['type' => 'text', 'text' => $text]
            ];
        }
        // anthropic
        if (($type === 'document' || $type === 'image') && $this->blockGet($block, 'source') !== null) {
            return [
                $this->blockGet($this->blockGet($block, 'source'), 'data'),
                null,
                static fn(string $text) => ['type' => 'text', 'text' => $text]
            ];
        }
        // google
        $inline = $this->blockGet($block, 'inline_data') ?? $this->blockGet($block, 'inlineData');
        if ($inline !== null) {
            return [$this->blockGet($inline, 'data'), null, static fn(string $text) => ['text' => $text]];
        }
        return null;
    }

    // large inlined files (base64 pdfs/images) only need to reach the model once;
    // afterwards they burn context on every follow-up request (a 44mb pdf ≈ 270k
    // tokens). replace any that exceed $max_chars with a short text stub.
    protected function stubOversizedFileBlocks(int $max_chars = 1_000_000): void
    {
        if (!($this->session_id ?? false) || (self::$sessions[$this->session_id] ?? []) === []) {
            return;
        }
        $session = &self::$sessions[$this->session_id];
        foreach ($session as &$entry) {
            if ($this->blockGet($entry, 'role') !== 'user') {
                continue;
            }
            foreach (['content', 'parts'] as $key) {
                $blocks = $this->blockGet($entry, $key);
                if (!is_array($blocks)) {
                    continue;
                }
                $changed = false;
                foreach ($blocks as $index => $block) {
                    $detected = $this->detectInlineFileBlock($block);
                    if ($detected === null) {
                        continue;
                    }
                    [$payload, $filename, $stub] = $detected;
                    if (!is_string($payload) || strlen($payload) <= $max_chars) {
                        continue;
                    }
                    $blocks[$index] = $stub($this->stubbedAttachmentLabel($filename));
                    $changed = true;
                }
                if ($changed) {
                    if (is_object($entry)) {
                        $entry->$key = $blocks;
                    }
                    if (!is_object($entry)) {
                        $entry[$key] = $blocks;
                    }
                }
            }
        }
        unset($entry);
    }

    private function stubbedAttachmentLabel(mixed $filename): string
    {
        $named = is_string($filename) && $filename !== '' ? ' "' . $filename . '"' : '';
        return '[attachment' .
            $named .
            ' removed from context to save tokens — its full content was already provided in an earlier request of this conversation]';
    }

    // in the live stream, separate a follow-up text turn from the previous one
    // with a blank line (pre- vs post-tool narration): the per-turn parser strips
    // leading newlines and never forwards the tool boundary, so text blocks would
    // otherwise glue ("…ausgewertet.Läuft").
    protected function emitStreamBlockSeparator(): void
    {
        if ($this->stream !== true || !$this->stream_text_emitted_since_tool) {
            return;
        }
        echo 'data: ' . json_encode(['choices' => [['delta' => ['content' => "\n\n"]]]]) . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
        $this->stream_text_emitted_since_tool = false;
    }

    protected function buildLocalToolsArgs(
        string $schema_key = 'parameters',
        bool $wrap_function_type = false,
        array $strip_schema_keys = []
    ): array {
        if ($this->mcp_servers_tools_map === []) {
            // fetch tools/list from all MCP servers in parallel
            [$mh, $handles] = $this->fetchLocalToolLists();
            // collect results
            $fetch_failed = [];
            foreach ($handles as $h) {
                $response = curl_multi_getcontent($h['ch']);
                $httpCode = curl_getinfo($h['ch'], CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $h['ch']);
                [$toolsData, $failureReason] = $this->readToolList($response, $httpCode, $h);
                if ($toolsData === null) {
                    $fetch_failed[] = ($h['mcp']['url'] ?? '?') . ' ' . $failureReason;
                    continue;
                }
                $url = $h['mcp']['url'] ?? null;
                $authorization_token = $h['mcp']['authorization_token'] ?? null;
                $allowed_tools = $h['mcp']['allowed_tools'] ?? null;
                foreach ($toolsData['result']['tools'] as $tool) {
                    if ($allowed_tools !== null && !in_array($tool['name'], $allowed_tools, strict: true)) {
                        continue;
                    }
                    $schema = self::buildLocalToolsArgsSanitize(
                        $tool['inputSchema'] ?? ['type' => 'object'],
                        $strip_schema_keys
                    );
                    $tool_def = [
                        'name' => $tool['name'],
                        'description' => $tool['description'] ?? '',
                        $schema_key => $schema
                    ];
                    if ($wrap_function_type) {
                        $tool_def['type'] = 'function';
                    }
                    $this->mcp_servers_tools_map[$tool['name']] = [
                        'url' => $url,
                        'authorization_token' => $authorization_token,
                        'default_arguments' => $h['mcp']['default_tool_arguments'][$tool['name']] ?? [],
                        'forced_arguments' => $h['mcp']['forced_tool_arguments'][$tool['name']] ?? [],
                        'schema' => $tool_def
                    ];
                }
            }
            curl_multi_close($mh);
            // fail loudly instead of silently sending a request without tools
            if ($this->mcp_servers_tools_map === [] && $handles !== []) {
                throw new \Exception(
                    $fetch_failed !== []
                        ? 'tools/list failed for all MCP servers: ' . implode(', ', $fetch_failed)
                        : 'MCP servers responded but no usable tools remained (check allowed_tools filters)'
                );
            }
        }
        $tools = [];
        foreach ($this->mcp_servers_tools_map as $tool_entry) {
            $tools[] = $tool_entry['schema'];
        }
        return $tools;
    }

    /**
     * Start all configured tool requests before waiting for a response.
     */
    private function fetchLocalToolLists(): array
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($this->mcp_servers as $mcp__value) {
            $url = $mcp__value['url'] ?? null;
            if ($url === null) {
                continue;
            }
            if (substr($url, -1) !== '/') {
                $url .= '/';
            }
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, value: true);
            curl_setopt($ch, CURLOPT_POST, value: true);
            curl_setopt(
                $ch,
                CURLOPT_POSTFIELDS,
                json_encode([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'tools/list'
                ])
            );
            $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
            if ($mcp__value['authorization_token'] ?? false) {
                $headers[] = 'Authorization: Bearer ' . $mcp__value['authorization_token'];
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, value: 30);
            curl_setopt($ch, CURLOPT_TIMEOUT, value: 60);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, value: true);
            curl_setopt($ch, CURLOPT_UNRESTRICTED_AUTH, value: true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, value: 3);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, value: false);
            curl_multi_add_handle($mh, $ch);
            $handles[] = ['ch' => $ch, 'mcp' => $mcp__value];
        }
        // execute all in parallel
        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh);
            }
        } while ($active && $status === CURLM_OK);

        return [$mh, $handles];
    }

    /**
     * Retry only the affected server after an incomplete response.
     */
    private function readToolList(mixed $response, int $httpCode, array $h): array
    {
        $toolsData = null;
        $failureReason = '(http ' . $httpCode . ')';
        for ($attempt = 0; $attempt < 3; $attempt++) {
            if ($attempt > 0) {
                usleep($attempt * 500_000);
                $response = curl_exec($h['ch']);
                $httpCode = curl_getinfo($h['ch'], CURLINFO_HTTP_CODE);
            }
            $curlError = curl_error($h['ch']);
            if ($httpCode < 200 || $httpCode >= 300 || !is_string($response) || $response === '') {
                $failureReason = '(http ' . $httpCode . ($curlError !== '' ? ', ' . $curlError : '') . ')';
                $retryable =
                    in_array($httpCode, [0, 408, 425, 429], strict: true) || ($httpCode >= 500 && $httpCode <= 599);
                if ($retryable && $attempt < 2) {
                    continue;
                }
                break;
            }
            if (str_contains($response, 'event: message')) {
                $matches = [];
                preg_match('/^data: (.+)$/m', $response, $matches);
                if (isset($matches[1])) {
                    $response = trim($matches[1]);
                }
            }
            $toolsData = json_decode($response, associative: true);
            if (isset($toolsData['result']['tools']) && is_array($toolsData['result']['tools'])) {
                break;
            }
            $failureReason = '(unparseable tools/list response)';
            $toolsData = null;
        }

        return [$toolsData, $failureReason];
    }

    protected static function buildLocalToolsArgsSanitize(array $schema, array $strip_keys = []): array
    {
        foreach ($strip_keys as $strip_key) {
            unset($schema[$strip_key]);
        }
        foreach ($schema as $key => &$value) {
            if (is_array($value)) {
                // "type": ["array", "null"] → "type": "array"
                $value = match (true) {
                    $key === 'type' && $value !== [] && array_is_list($value) => $value[0],
                    $value === [] && $key === 'items' => ['type' => 'string'],
                    $value === [] && in_array($key, ['properties', 'additionalProperties'], strict: true)
                        => new \stdClass(),
                    default => self::buildLocalToolsArgsSanitize($value, $strip_keys)
                };
            }
        }
        // ensure "items" exists when "type" is "array"
        if (isset($schema['type']) && $schema['type'] === 'array' && !isset($schema['items'])) {
            $schema['items'] = ['type' => 'string'];
        }
        return $schema;
    }

    /**
     * Separate credentials, endpoints and remote accounts without persisting their values.
     */
    protected function modelCatalogKey(): ?string
    {
        $scope = [
            static::class,
            $this->name,
            $this->harness,
            $this->harness_provider,
            $this->url,
            $this->api_key,
            $this->cli_auth_home,
            $this->ssh_host,
            $this->ssh_user,
            $this->ssh_port,
            $this->ssh_key
        ];
        return hash('sha256', serialize($scope));
    }

    /**
     * Never share a private catalog through a directory controlled by another user.
     */
    private function modelCatalogPath(): ?string
    {
        $key = $this->modelCatalogKey();
        if ($key === null) {
            return null;
        }
        $user = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        $directory = sys_get_temp_dir() . '/aihelper-models-' . $user;
        if (!is_dir($directory) && !mkdir($directory, permissions: 0o700) && !is_dir($directory)) {
            return null;
        }
        if (is_link($directory) || fileowner($directory) !== $user || (fileperms($directory) & 0o077) !== 0) {
            return null;
        }
        return $directory . '/' . $key . '.json';
    }

    /**
     * Never treat an expired or rejected login like a temporary outage.
     */
    protected function catalogResponse(object $response): mixed
    {
        $status = $response->status ?? 0;
        if (in_array($status, [401, 403], strict: true)) {
            $this->model_catalog_status = 'unauthorized';
            $this->models = [];
            $path = $this->modelCatalogPath();
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
            return null;
        }
        if ($status === 200 || ($status === 0 && str_starts_with((string) $this->url, 'file://'))) {
            $result = $response->result ?? null;
            if (($result->data ?? ($result->models ?? $result)) === []) {
                $this->model_catalog_status = 'empty';
            }
            return $result;
        }
        if ($status >= 400 && $status < 500 && !in_array($status, [408, 429], strict: true)) {
            $this->model_catalog_status = 'unavailable';
        }
        return null;
    }

    /**
     * Keep model discovery separate from inference, API logs and live authentication probes.
     */
    protected function requestModelPage(string $url, ?array $headers = null): mixed
    {
        return $this->catalogResponse(
            __::curl(
                url: $url,
                method: 'GET',
                headers: $headers ?? ['Authorization' => 'Bearer ' . $this->api_key],
                timeout: min(20, $this->timeout ?? 20),
                follow_redirects: false
            )
        );
    }

    /**
     * Read OpenAI-compatible inventories without assuming that every entry is a chat model.
     */
    protected function compatibleProviderModels(string $url): array
    {
        $result = $this->requestModelPage(rtrim($url, characters: '/') . '/models');
        $models = [];
        foreach ($result->data ?? [] as $model) {
            $id = $model->id ?? '';
            if (!is_string($id) || $id === '' || preg_match('/embed|rerank|moderation/i', $id)) {
                continue;
            }
            $models[] = ['name' => $id] + $this->providerModelMetadata($model);
        }
        return $models;
    }

    /**
     * Leave absent values unset so a partial upstream response cannot erase richer metadata.
     */
    protected function providerModelMetadata(object $model): array
    {
        $context =
            $model->context_length ??
            ($model->context_window ?? ($model->inputTokenLimit ?? ($model->max_input_tokens ?? null)));
        $output =
            $model->max_output_tokens ??
            ($model->outputTokenLimit ?? ($model->top_provider->max_completion_tokens ?? ($model->max_tokens ?? null)));
        $inputTypes = $model->architecture->input_modalities ?? ($model->input_modalities ?? null);
        $outputTypes = $model->architecture->output_modalities ?? ($model->output_modalities ?? null);
        $metadata = [];
        if (is_numeric($context) && $context > 0) {
            $metadata['context_length'] = (int) $context;
        }
        if (is_numeric($output) && $output > 0) {
            $metadata['max_output_tokens'] = (int) $output;
        }
        if (is_array($inputTypes)) {
            $metadata['supports_image_to_text'] = in_array('image', $inputTypes, strict: true);
            $metadata['supports_audio_to_text'] = in_array('audio', $inputTypes, strict: true);
        }
        if (is_array($outputTypes)) {
            $metadata['supports_text_to_image'] = in_array('image', $outputTypes, strict: true);
            $metadata['supports_text_to_audio'] = in_array('audio', $outputTypes, strict: true);
        }
        if (is_array($model->supported_parameters ?? null)) {
            $parameters = $model->supported_parameters;
            $metadata['supported_parameters'] = $parameters;
            $metadata['supports_temperature'] = in_array('temperature', $parameters, strict: true);
            $metadata['supports_tools'] = in_array('tools', $parameters, strict: true);
            $reasoning = array_intersect(['reasoning', 'reasoning_effort'], $parameters) !== [];
            $metadata['supports_effort'] = $reasoning;
            $metadata['efforts'] = $reasoning ? $this->getEffortValues() : [];
        }
        if (is_numeric($model->pricing->prompt ?? null) && is_numeric($model->pricing->completion ?? null)) {
            $metadata['costs'] = [
                'input' => (float) $model->pricing->prompt,
                'input_cached' => is_numeric($model->pricing->input_cache_read ?? null)
                    ? (float) $model->pricing->input_cache_read
                    : null,
                'output' => (float) $model->pricing->completion
            ];
            if (is_numeric($model->pricing->input_cache_write ?? null)) {
                $metadata['costs']['input_cache_write'] = (float) $model->pricing->input_cache_write;
            }
        }
        $levels = $model->effort->supported_levels ?? ($model->supportedEffortLevels ?? null);
        $effort = $model->capabilities->effort ?? null;
        if (isset($effort->supported)) {
            $levels = array_filter(
                $this->getEffortValues(),
                static fn(string $level): bool => ($effort->{$level}->supported ?? false) === true
            );
        }
        if (isset($model->capabilities->image_input->supported)) {
            $metadata['supports_image_to_text'] = $model->capabilities->image_input->supported;
        }
        if (is_array($levels)) {
            $metadata['efforts'] = array_values(array_intersect($this->getEffortValues(), $levels));
            $metadata['supports_effort'] = $metadata['efforts'] !== [];
        }
        return $metadata;
    }

    /**
     * Only cache native model rows; benchmark enrichment has its own credentials and lifetime.
     */
    protected function cachedProviderModels(): array
    {
        $this->model_catalog_status = 'unavailable';
        if (!method_exists($this, 'fetchModelsFromProvider')) {
            return [];
        }
        if ($this instanceof ai_test) {
            $this->model_catalog_status = 'offline';
            return $this->fetchModelsFromProvider();
        }
        $path = $this->modelCatalogPath();
        $lock = $path !== null ? fopen($path . '.lock', mode: 'c') : false;
        try {
            $locked = $lock !== false && flock($lock, LOCK_EX);
            $previous =
                $locked && is_file($path) ? json_decode((string) file_get_contents($path), associative: true) : null;
            $age = time() - (int) ($previous['time'] ?? 0);
            $rows = $previous['models'] ?? [];
            $usable = is_array($rows) && $rows !== [] && $age >= 0 && $age < self::MODEL_CATALOG_MAX_AGE;
            if ($usable) {
                foreach ($rows as $row) {
                    if (!is_string($row['name'] ?? null) || trim($row['name']) === '') {
                        $usable = false;
                        break;
                    }
                }
            }
            if ($usable && $age < self::MODEL_CATALOG_TTL) {
                $this->model_catalog_status = 'cached';
                return $rows;
            }
            $this->model_catalog_status = 'fresh';
            $models = $this->fetchModelsFromProvider();
            if ($this->model_catalog_status === 'empty') {
                if ($models === []) {
                    $this->models = [];
                    if ($locked && is_file($path)) {
                        unlink($path);
                    }
                }
                if ($models !== []) {
                    $this->model_catalog_status = 'fresh';
                }
            }
            if ($this->model_catalog_status !== 'fresh') {
                return $models;
            }
            if ($models === []) {
                if (!$this->is_harness && $usable) {
                    $this->model_catalog_status = 'stale';
                    return $rows;
                }
                $this->model_catalog_status = 'unavailable';
                return [];
            }
            if ($locked && $path === $this->modelCatalogPath()) {
                $data = json_encode(['time' => time(), 'models' => $models], JSON_PRESERVE_ZERO_FRACTION);
                if ($data !== false && file_put_contents($path . '.tmp', $data) === strlen($data)) {
                    rename($path . '.tmp', $path);
                }
            }
            return $models;
        } finally {
            if ($lock !== false) {
                fclose($lock);
            }
        }
    }

    public function fetchModels(): array
    {
        $defaults = get_class_vars(static::class);
        $standardEndpoint =
            rtrim((string) $this->url, characters: '/') === rtrim((string) $defaults['url'], characters: '/');
        $anonymous = trim((string) $this->api_key) === '';
        $requiresKey = in_array(
            $this->name,
            ['openai', 'anthropic', 'google', 'xai', 'deepseek', 'elevenlabs'],
            strict: true
        );
        $native = $standardEndpoint && $requiresKey && $anonymous ? [] : $this->cachedProviderModels();
        if (
            $native === [] &&
            (!$standardEndpoint || in_array($this->model_catalog_status, ['unauthorized', 'empty'], strict: true))
        ) {
            return [];
        }
        $public = $this instanceof ai_test ? [] : array_column($this->fetchModelsFromModelsDev(), null, 'name');
        if ($native === []) {
            $offline = $public !== [] ? array_values($public) : $defaults['models'];
            if ($offline !== []) {
                $this->model_catalog_status = 'offline';
            }
            return $this->normalizeAndEnrichModels($offline);
        }

        // Public inventories may also contain media models omitted by the chat endpoint.
        $models = $standardEndpoint && $anonymous && $this->name === 'nvidia' ? $public : [];
        foreach ($native as $row) {
            $name = $row['name'] ?? '';
            if ($name === '') {
                continue;
            }
            $metadata = $public[$name] ?? [];
            if ($metadata === [] && preg_match('/^(.+)-(?:\d{8}|\d{4}-\d{2}-\d{2})$/', $name, $match)) {
                $metadata = $public[$match[1]] ?? [];
                unset($metadata['default'], $metadata['test']);
            }
            if (isset($row['costs'], $metadata['costs'])) {
                $row['costs'] =
                    array_filter($row['costs'], static fn(mixed $rate): bool => $rate !== null) + $metadata['costs'];
            }
            $models[$name] = $row + $metadata;
            if ($requiresKey || in_array($this->name, ['openrouter', 'nvidia'], strict: true)) {
                $models[$name]['costs'] ??= ['input' => null, 'input_cached' => null, 'output' => null];
            }
            if (
                $this->name === 'openai' &&
                !isset($models[$name]['supports_effort']) &&
                preg_match('/^(gpt-5|o1|o3|o4)(-|\.|$)/', $name)
            ) {
                $models[$name]['supports_effort'] = true;
                $models[$name]['efforts'] = $this->getEffortValues();
            }
        }
        if ($models !== [] && !in_array(true, array_column($models, 'default'), strict: true)) {
            $candidates = array_filter($models, static fn(array $model): bool => $model['supports_tools'] ?? true);
            $chat =
                $candidates ?:
                array_filter(
                    $models,
                    static fn(array $model): bool => !($model['supports_text_to_image'] ?? false) &&
                        !($model['supports_text_to_audio'] ?? false) &&
                        !($model['supports_audio_to_text'] ?? false)
                );
            $first = array_key_first($chat ?: $models);
            $models[$first]['default'] = true;
            if (
                isset($chat[$first]) &&
                in_array(true, array_column($public, 'test'), strict: true) &&
                !in_array(true, array_column($models, 'test'), strict: true)
            ) {
                $models[$first]['test'] = true;
            }
        }
        return $this->normalizeAndEnrichModels(array_values($models));
    }

    protected function normalizeAndEnrichModels(array $models): array
    {
        $normalized_models = $this->normalizeModelEntries($models);

        $artificial_analysis_api_key = $_SERVER['ARTIFICIAL_ANALYSIS_API_KEY'] ?? null;
        if ($artificial_analysis_api_key === null || $artificial_analysis_api_key === '') {
            $artificial_analysis_api_key = $_ENV['ARTIFICIAL_ANALYSIS_API_KEY'] ?? null;
        }
        if ($artificial_analysis_api_key === null || $artificial_analysis_api_key === '') {
            $artificial_analysis_api_key = getenv('ARTIFICIAL_ANALYSIS_API_KEY') ?: null;
        }
        if ($artificial_analysis_api_key === null || $artificial_analysis_api_key === '') {
            return $normalized_models;
        }

        $cache_key =
            hash('sha256', $artificial_analysis_api_key) .
            '-' .
            (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid());
        $this->loadBenchmarkCache($cache_key, $artificial_analysis_api_key);

        $artificial_analysis_models = self::$artificial_analysis_cache[$cache_key]['models'];
        foreach ($normalized_models as $model_key => $model) {
            foreach ($this->getModelMatchingKeys((string) ($model['name'] ?? '')) as $matching_key) {
                if (!isset($artificial_analysis_models[$matching_key])) {
                    continue;
                }
                $artificial_analysis_model = $artificial_analysis_models[$matching_key];
                $normalized_models[$model_key]['artificial_analysis_intelligence_index'] =
                    $artificial_analysis_model->evaluations->artificial_analysis_intelligence_index ?? null;
                $normalized_models[$model_key]['artificial_analysis_coding_index'] =
                    $artificial_analysis_model->evaluations->artificial_analysis_coding_index ?? null;
                $normalized_models[$model_key]['artificial_analysis_agentic_index'] =
                    $artificial_analysis_model->evaluations->artificial_analysis_agentic_index ?? null;
                $normalized_models[$model_key]['artificial_analysis_output_speed'] =
                    $artificial_analysis_model->performance_v3->mean_output_tokens_per_second ?? null;
                $normalized_models[$model_key]['artificial_analysis_time_to_first_token'] =
                    $artificial_analysis_model->performance_v3->mean_time_to_first_token_seconds ?? null;
                $normalized_models[$model_key]['artificial_analysis_time_to_first_answer_token'] =
                    $artificial_analysis_model->performance_v3->mean_time_to_first_answer_token_seconds ?? null;
                $normalized_models[$model_key]['artificial_analysis_response_time'] = null;
                $normalized_models[$model_key]['artificial_analysis_index_cost'] =
                    $artificial_analysis_model->artificial_analysis_intelligence_index_cost->total_cost ?? null;
                break;
            }
        }

        return $normalized_models;
    }

    /**
     * Supply defaults without dropping provider-specific model metadata.
     */
    private function normalizeModelEntries(array $models): array
    {
        $normalized_models = [];
        foreach ($models as $model) {
            if (!isset($model['name'])) {
                continue;
            }
            $normalized = [
                'name' => $model['name'],
                'owned_by' => $model['owned_by'] ?? null,
                'context_length' => $model['context_length'] ?? 128_000,
                'max_output_tokens' => $model['max_output_tokens'] ?? 16_384,
                'costs' => $model['costs'] ?? ['input' => 0, 'input_cached' => 0, 'output' => 0],
                'supports_temperature' => $model['supports_temperature'] ?? true,
                'supports_tools' => $model['supports_tools'] ?? true,
                'supports_text_to_image' => $model['supports_text_to_image'] ?? false,
                'supports_text_to_audio' => $model['supports_text_to_audio'] ?? false,
                'supports_image_to_text' => $model['supports_image_to_text'] ?? false,
                'supports_audio_to_text' => $model['supports_audio_to_text'] ?? false,
                'supports_effort' => $model['supports_effort'] ?? false,
                'efforts' => $model['efforts'] ?? [],
                'effort_budget_min' => $model['effort_budget_min'] ?? null,
                'effort_budget_max' => $model['effort_budget_max'] ?? null,
                'open_weights' => (bool) ($model['open_weights'] ?? false),
                'supported_parameters' => $model['supported_parameters'] ?? [],
                'artificial_analysis_intelligence_index' => $model['artificial_analysis_intelligence_index'] ?? null,
                'artificial_analysis_coding_index' => $model['artificial_analysis_coding_index'] ?? null,
                'artificial_analysis_agentic_index' => $model['artificial_analysis_agentic_index'] ?? null,
                'artificial_analysis_output_speed' => $model['artificial_analysis_output_speed'] ?? null,
                'artificial_analysis_time_to_first_token' => $model['artificial_analysis_time_to_first_token'] ?? null,
                'artificial_analysis_time_to_first_answer_token' =>
                    $model['artificial_analysis_time_to_first_answer_token'] ?? null,
                'artificial_analysis_response_time' => $model['artificial_analysis_response_time'] ?? null,
                'artificial_analysis_index_cost' => $model['artificial_analysis_index_cost'] ?? null,
                'default' => isset($model['default']) ? $model['default'] : false,
                'test' => isset($model['test']) ? $model['test'] : false
            ];
            $normalized_models[] =
                $normalized +
                array_intersect_key($model, [
                    'native_variants' => true,
                    'effort_variants' => true,
                    'cost_tiers' => true
                ]);
        }

        return $normalized_models;
    }

    /**
     * Keep the first match when several names map to the same model.
     */
    private function indexBenchmarkModels(object $response, array &$fresh_models): void
    {
        foreach ($response->result->data as $model_data) {
            foreach ([$model_data->slug ?? '', $model_data->name ?? ''] as $value) {
                foreach ($this->getModelMatchingKeys((string) $value) as $model_key) {
                    if (!isset($fresh_models[$model_key])) {
                        $fresh_models[$model_key] = $model_data;
                    }
                }
            }
        }
    }

    /**
     * Serialize refreshes across workers without blocking offline model selection.
     */
    private function loadBenchmarkCache(
        string $cache_key,
        #[\SensitiveParameter] string $artificial_analysis_api_key
    ): void {
        if ((self::$artificial_analysis_cache[$cache_key]['expires_at'] ?? 0) <= time()) {
            self::$artificial_analysis_cache[$cache_key] = ['expires_at' => time() + 300, 'models' => []];
            $cache_file = sys_get_temp_dir() . '/aihelper-artificial-analysis-' . $cache_key . '.json';
            $lock = fopen($cache_file, mode: 'c+');
            if ($lock === false) {
                return;
            }
            try {
                if (!flock($lock, LOCK_EX)) {
                    return;
                }
                $cached = json_decode(stream_get_contents($lock));
                $models = (array) ($cached->models ?? []);
                $expires_at = (int) ($cached->expires_at ?? 0);
                if ($expires_at <= time()) {
                    $fresh_models = [];
                    $complete = false;
                    $expires_at = time() + 300;
                    $page = 1;
                    do {
                        $response = __::curl(
                            url: 'https://artificialanalysis.ai/api/v2/language/models/free?page=' . $page,
                            method: 'GET',
                            headers: ['x-api-key' => $artificial_analysis_api_key],
                            timeout: $this->timeout
                        );
                        if (($response->status ?? null) !== 200 || !is_array($response->result->data ?? null)) {
                            if (($response->status ?? null) === 429) {
                                $retry_after = (int) ($response->headers['retry-after'][0] ?? 0);
                                $expires_at = max(
                                    time() + ($retry_after > 0 ? $retry_after : 300),
                                    (int) ($response->headers['x-ratelimit-reset'][0] ?? 0)
                                );
                            }
                            break;
                        }
                        $this->indexBenchmarkModels($response, $fresh_models);

                        $complete = ($response->result->pagination->has_more ?? false) !== true;
                        $page++;
                    } while (!$complete);
                    if ($complete) {
                        $models = $fresh_models;
                        $expires_at = time() + 86_400;
                    }
                    rewind($lock);
                    ftruncate($lock, size: 0);
                    fwrite($lock, json_encode(['expires_at' => $expires_at, 'models' => $models]));
                    fflush($lock);
                }
                self::$artificial_analysis_cache[$cache_key] = ['expires_at' => $expires_at, 'models' => $models];
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    protected function getModelMatchingKeys(string $model): array
    {
        $model = strtolower($model);
        $model = preg_replace('/:[a-z0-9_-]+$/i', replacement: '', subject: $model) ?? $model;
        $values = [$model];
        if (str_contains($model, '/')) {
            $values[] = substr($model, (int) strrpos($model, needle: '/') + 1);
        }
        $values[] = preg_replace('/-\d{4}-\d{2}-\d{2}$/', replacement: '', subject: end($values)) ?? end($values);
        $values[] =
            preg_replace('/-(high|medium|low|minimal|max)$/', replacement: '', subject: end($values)) ?? end($values);
        $values[] =
            preg_replace(
                '/\s*\((xhigh|high|medium|low|minimal|max|adaptive[^)]*)\)$/i',
                replacement: '',
                subject: $model
            ) ?? $model;

        $keys = [];
        foreach ($values as $value) {
            $key = preg_replace('/[^a-z0-9]+/', replacement: '', subject: $value) ?? '';
            if ($key !== '') {
                $keys[$key] = true;
            }
        }
        return array_keys($keys);
    }

    abstract protected function askThis(
        ?string $prompt = null,
        mixed $files = null,
        bool $add_prompt_to_session = true,
        ?string $prev_output_text = null,
        float $prev_costs = 0.0,
        int $length_continuation_count = 0
    ): array;

    /**
     * If the model was cut off by the length limit (max_tokens / finish_reason=length /
     * incomplete / finishReason=MAX_TOKENS), append the partial response to the session
     * and auto-continue via a fresh askThis call. Returns the recursive result, or null
     * if no continuation is needed. Capped at 10 continuations per turn.
     */
    protected function continueIfNotFinished(
        mixed $response,
        string $output_text,
        float $costs,
        int $length_continuation_count
    ): ?array {
        if ($length_continuation_count >= 10 || !__::x($response->result ?? null)) {
            return null;
        }
        $r = $response->result;
        $is_cutoff =
            ($r->stop_reason ?? null) === 'max_tokens' ||
            ($r->choices[0]->finish_reason ?? null) === 'length' ||
            (($r->status ?? null) === 'incomplete' &&
                ($r->incomplete_details->reason ?? null) === 'max_output_tokens') ||
            ($r->candidates[0]->finishReason ?? null) === 'MAX_TOKENS';
        if (!$is_cutoff) {
            return null;
        }
        $this->log('length cutoff detected — auto-continuing (' . ($length_continuation_count + 1) . '/10)');
        $this->addResponseToSession($response);
        return $this->askThis(
            prompt: 'Continue.',
            files: null,
            add_prompt_to_session: true,
            prev_output_text: $output_text,
            prev_costs: $costs,
            length_continuation_count: $length_continuation_count + 1
        );
    }

    public function ping(): bool
    {
        if (method_exists($this, 'fetchModelsFromProvider')) {
            return $this->fetchModelsFromProvider() !== [];
        }
        return $this->fetchModels() !== [];
    }

    abstract protected function makeApiCall(?array $args = null): mixed;

    protected function applyTemperatureParameter(array $args, ?string $container_key = null): array
    {
        if ($this->temperature === null) {
            return $args;
        }

        $supports_temperature = true;
        foreach ($this->models as $models__value) {
            if (($models__value['name'] ?? null) !== $this->model) {
                continue;
            }

            $supports_temperature = $models__value['supports_temperature'] ?? true;
            break;
        }

        if ($supports_temperature === false) {
            return $args;
        }

        if ($container_key === null) {
            $args['temperature'] = $this->temperature;
            return $args;
        }

        if (!isset($args[$container_key]) || !is_array($args[$container_key])) {
            $args[$container_key] = [];
        }
        $args[$container_key]['temperature'] = $this->temperature;

        return $args;
    }

    /**
     * Keep new releases usable before external model catalogs are updated.
     */
    protected function openAiReleaseMetadata(string $name): array
    {
        $costs = match ($name) {
            'gpt-6.2-sol' => ['input' => 2e-6, 'input_cached' => 1e-7, 'output' => 1e-5],
            'gpt-6.3-astra', 'gpt-6.2-astra' => ['input' => 8e-6, 'input_cached' => 4e-7, 'output' => 4e-5],
            'gpt-6.1-terra' => ['input' => 1e-6, 'input_cached' => 5e-8, 'output' => 5e-6],
            'gpt-6-sol' => ['input' => 2e-6, 'input_cached' => 2e-7, 'output' => 1e-5],
            'gpt-6-luna' => ['input' => 1e-7, 'input_cached' => 1e-8, 'output' => 5e-7],
            'gpt-5.6-terra' => ['input' => 2e-6, 'input_cached' => 2e-7, 'output' => 1.2e-5],
            'gpt-5.6-luna' => ['input' => 2e-7, 'input_cached' => 2e-8, 'output' => 1.2e-6],
            'gpt-5.5' => ['input' => 5e-6, 'input_cached' => 5e-7, 'output' => 3e-5],
            default => []
        };
        if ($costs === []) {
            return [];
        }
        return [
            'context_length' => 1_050_000,
            'max_output_tokens' => 128_000,
            'costs' => $costs,
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_image_to_text' => true,
            'supports_effort' => true,
            'efforts' => match ($name) {
                'gpt-5.5' => ['none', 'low', 'medium', 'high', 'xhigh'],
                'gpt-6.3-astra', 'gpt-6.2-astra', 'gpt-6.2-sol' => ['low', 'medium', 'high', 'xhigh', 'max'],
                default => ['none', 'low', 'medium', 'high', 'xhigh', 'max']
            }
        ];
    }

    protected function getEffortValues(): array
    {
        return ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max', 'ultra'];
    }

    protected function getEffortForRequest(): ?string
    {
        if ($this->effort === null) {
            return null;
        }
        foreach ($this->models as $model) {
            if (($model['name'] ?? null) !== $this->model) {
                continue;
            }
            if (($model['supports_effort'] ?? false) !== true) {
                return null;
            }
            $efforts = $model['efforts'] ?? [];
            if ($efforts !== [] && !in_array($this->effort, $efforts, strict: true)) {
                return null;
            }
            return $this->effort;
        }
        return null;
    }

    protected function getEffortLevel(?string $effort = null): string
    {
        $effort ??= $this->effort;
        return match ($effort) {
            'none', 'minimal', 'low' => 'low',
            'medium' => 'medium',
            default => 'high'
        };
    }

    protected function getEffortBudgetTokens(?string $effort = null): int
    {
        $effort ??= $this->effort;
        return match ($effort) {
            'none' => 0,
            'minimal' => 512,
            'low' => 1024,
            'medium' => 4096,
            'high' => 10_000,
            'xhigh' => 20_000,
            'max' => 32_000,
            default => 1024
        };
    }

    protected function getEffortBudgetTokensForRequest(?string $effort = null): int
    {
        $budget = $this->getEffortBudgetTokens($effort);
        foreach ($this->models as $model) {
            if (($model['name'] ?? null) !== $this->model) {
                continue;
            }
            if ($budget > 0 && isset($model['effort_budget_min']) && $model['effort_budget_min'] !== null) {
                $budget = max((int) $model['effort_budget_min'], $budget);
            }
            if (isset($model['effort_budget_max']) && $model['effort_budget_max'] !== null) {
                $budget = min((int) $model['effort_budget_max'], $budget);
            }
            break;
        }
        return $budget;
    }

    protected function trimPrompt(string $prompt): string
    {
        return __::trim_whitespace(__::trim_indentation($prompt));
    }

    abstract protected function bringPromptInFormat(string $prompt, mixed $files = null): array;

    abstract protected function addResponseToSession(mixed $response): void;

    protected function truncateLocalToolOutput(string $output, int $max_length): string
    {
        $original_length = mb_strlen($output);
        $persisted_path = null;
        if (
            preg_match(
                '#complete structured result persisted at ([^;\]]*aihelper-tool-results[^;\]]+)#',
                $output,
                $persisted_path_match
            ) === 1
        ) {
            $persisted_path = $persisted_path_match[1];
        }
        $decoded = json_decode(trim($output), associative: true);
        if (is_array($decoded)) {
            $compact = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($compact)) {
                $output = $compact;
            }
        }
        if (mb_strlen($output) <= $max_length) {
            return $output;
        }

        if ($persisted_path === null && is_array($decoded) && $this->session_id !== null && $this->session_id !== '') {
            $result_directory =
                sys_get_temp_dir() .
                '/aihelper-tool-results/' .
                preg_replace('/[^a-zA-Z0-9_-]/', replacement: '_', subject: $this->session_id);
            if (
                (is_dir($result_directory) || mkdir($result_directory, permissions: 0o700, recursive: true)) &&
                is_writable($result_directory)
            ) {
                chmod($result_directory, permissions: 0o700);
                $persisted_path = $result_directory . '/' . hash('sha256', $output) . '.json';
                if (
                    (!is_file($persisted_path) && file_put_contents($persisted_path, $output, LOCK_EX) === false) ||
                    !chmod($persisted_path, permissions: 0o600)
                ) {
                    $persisted_path = null;
                }
            }
        }

        $append_marker = static function (string $trimmed) use (
            $max_length,
            $original_length,
            $persisted_path
        ): string {
            $marker = "\n\n[... truncated from {$original_length} chars";
            if ($persisted_path !== null) {
                $marker .= '; complete structured result persisted at ' . $persisted_path;
            }
            $marker .= ']';
            if (mb_strlen($marker) >= $max_length) {
                return mb_substr($marker, start: 0, length: $max_length);
            }
            return mb_substr($trimmed, start: 0, length: $max_length - mb_strlen($marker)) . $marker;
        };

        if (is_array($decoded)) {
            $truncate_json = static function (mixed $data, int $max_string = 500, int $max_items = 5) use (
                &$truncate_json
            ): mixed {
                if (is_array($data) && array_is_list($data)) {
                    $sliced = array_map(
                        static fn(mixed $value): mixed => $truncate_json($value, $max_string, $max_items),
                        array_slice($data, offset: 0, length: $max_items)
                    );
                    if (count($data) > $max_items) {
                        $sliced[] = '[... ' . (count($data) - $max_items) . ' more items, ' . count($data) . ' total]';
                    }
                    return $sliced;
                }
                if (is_array($data)) {
                    return array_map(
                        static fn(mixed $value): mixed => $truncate_json($value, $max_string, $max_items),
                        $data
                    );
                }
                if (is_string($data) && mb_strlen($data) > $max_string) {
                    return mb_substr($data, start: 0, length: $max_string) . '... [' . mb_strlen($data) . ' chars]';
                }
                return $data;
            };
            $trimmed = json_encode($truncate_json($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($trimmed)) {
                return $append_marker($trimmed);
            }
        }

        return $append_marker($output);
    }

    protected function truncateMcpToolResultContent(mixed $content, int $max_length = 500): mixed
    {
        if (!is_array($content)) {
            return $content;
        }

        for ($i = 0; $i < count($content); $i++) {
            if (
                isset($content[$i]->type) &&
                $content[$i]->type === 'mcp_tool_result' &&
                isset($content[$i]->content) &&
                is_array($content[$i]->content)
            ) {
                foreach ($content[$i]->content as $content_item__key => $content_item__value) {
                    $type = is_object($content_item__value)
                        ? $content_item__value->type ?? null
                        : $content_item__value['type'] ?? null;
                    $text = is_object($content_item__value)
                        ? $content_item__value->text ?? null
                        : $content_item__value['text'] ?? null;
                    if ($type !== 'text' || !is_string($text) || mb_strlen($text) <= $max_length) {
                        continue;
                    }

                    $original_length = mb_strlen($text);
                    $truncated = mb_substr($text, start: 0, length: $max_length);
                    $truncated .= "\n\n[... content truncated: {$original_length} chars reduced to {$max_length} chars ...]";

                    if (is_object($content_item__value)) {
                        $content[$i]->content[$content_item__key]->text = $truncated;
                    }
                    if (!is_object($content_item__value)) {
                        $content[$i]->content[$content_item__key]['text'] = $truncated;
                    }
                }
            }
        }

        return $content;
    }

    protected function modifyArgsLocal(?array $args): ?array
    {
        $model_name = strtolower($this->model ?? '');
        $enable_thinking = $this->enable_thinking;
        $configured_effort = $this->effort;
        if ($configured_effort !== null) {
            $enable_thinking = $configured_effort !== 'none';
        }
        $uses_tools = ($args['tools'] ?? []) !== [] && is_array($args['tools']);

        $profile = $this->localPromptProfile($args, $uses_tools);

        $this->applyLocalSampling($args, $model_name, $uses_tools, $enable_thinking, $configured_effort);

        // --- qwen3: suppress runaway thinking via empty <think> priming ---
        // DISABLED: we now rely on Qwen's recommended sampling params (presence_penalty=1.5)
        // to control reasoning loops while keeping thinking enabled. kept as commented-out
        // fallback in case loops re-appear. re-enable this block if needed.
        // if (str_contains($model_name, 'qwen3') && $provider !== 'llamacpp') {
        //     $think_block = "<think>\n\n</think>\n\n";
        //     // responses api format
        //     if (!empty($args['input']) && is_array($args['input'])) {
        //         $already_primed = false;
        //         foreach ($args['input'] as $item) {
        //             if (!is_array($item) || ($item['role'] ?? null) !== 'assistant') {
        //                 continue;
        //             }
        //             foreach ($item['content'] ?? [] as $part) {
        //                 if (is_array($part) && ($part['text'] ?? '') === $think_block) {
        //                     $already_primed = true;
        //                     break 2;
        //                 }
        //             }
        //         }
        //         if (!$already_primed) {
        //             $args['input'][] = [
        //                 'role' => 'assistant',
        //                 'content' => [['type' => 'output_text', 'text' => $think_block]]
        //             ];
        //         }
        //     }
        //     // chat completions format
        //     if (!empty($args['messages']) && is_array($args['messages'])) {
        //         $already_primed = false;
        //         foreach ($args['messages'] as $msg) {
        //             if (($msg['role'] ?? null) === 'assistant' && ($msg['content'] ?? '') === $think_block) {
        //                 $already_primed = true;
        //                 break;
        //             }
        //         }
        //         if (!$already_primed) {
        //             $args['messages'][] = ['role' => 'assistant', 'content' => $think_block];
        //         }
        //     }
        // }

        // --- output limits per profile ---
        // Matches Qwen3.5+ and Qwen4+ (see detection notes in the sampling branch above).
        $modernQwen =
            preg_match('/qwen(\d+)\.(\d+)/', $model_name, $_qm) === 1 &&
            ((int) $_qm[1] >= 4 || ((int) $_qm[1] === 3 && (int) $_qm[2] >= 5));
        if (!$modernQwen && str_contains($model_name, 'qwen3')) {
            $args += ['max_output_tokens' => 8000];
        }
        if (
            $modernQwen ||
            (str_contains($model_name, 'minimax') && str_contains($model_name, 'm2')) ||
            str_contains($model_name, 'glm') ||
            (preg_match('/gemma-?(\d+)/', $model_name, $_gm) === 1 && (int) $_gm[1] >= 4)
        ) {
            $args += match ($profile) {
                'agentic' => ['max_output_tokens' => 12_000, 'parallel_tool_calls' => false, 'max_tool_calls' => 30],
                'creative' => ['max_output_tokens' => 2500],
                'reasoning' => ['max_output_tokens' => 4000],
                default => ['max_output_tokens' => 8000]
            };
        }

        // for chat completions (llamacpp/openrouter): map max_output_tokens to max_tokens
        if (isset($args['messages'], $args['max_output_tokens']) && !isset($args['max_tokens'])) {
            $args['max_tokens'] = $args['max_output_tokens'];
        }

        unset($args['reasoning'], $args['ttl']);

        return $args;
    }

    /**
     * Classify the last user message unless tools force the agentic profile.
     */
    private function localPromptProfile(?array $args, bool $uses_tools): string
    {
        // --- detect profile ---
        $profile = 'default';
        if ($uses_tools) {
            return 'agentic';
        }
        $prompt_text = '';
        // scan input (responses api) or messages (chat completions)
        $items = $args['input'] ?? ($args['messages'] ?? []);
        foreach (array_reverse($items) as $item) {
            if (!is_array($item) || ($item['role'] ?? null) !== 'user') {
                continue;
            }
            $content = $item['content'] ?? [];
            if (is_string($content)) {
                $prompt_text = $content;
                break;
            }
            foreach ($content as $part) {
                if (is_array($part) && isset($part['text'])) {
                    $prompt_text .= ' ' . $part['text'];
                }
            }
            break;
        }
        $prompt_text = mb_strtolower(trim($prompt_text));

        if ($prompt_text !== '') {
            $creative_keywords = [
                'geschichte',
                'kreativ',
                'gedicht',
                'erzähl',
                'schreib',
                'story',
                'märchen',
                'roman',
                'szene',
                'witz',
                'witzig',
                'lustig',
                'ulkig',
                'humor',
                'komisch'
            ];
            $reasoning_keywords = [
                'denke',
                'überlege',
                'analysiere',
                'erkläre',
                'warum',
                'berechne',
                'löse',
                'beweise',
                'vergleiche',
                'schlussfolgere'
            ];
            $matches = static fn(array $keywords) => array_reduce(
                $keywords,
                static fn($carry, $kw) => $carry || str_contains($prompt_text, $kw),
                initial: false
            );
            $profile = match (true) {
                $matches($creative_keywords) => 'creative',
                $matches($reasoning_keywords) || preg_match('/\d+\s*[\*\+\-x\/]\s*\d+/', $prompt_text) === 1
                    => 'reasoning',
                default => $profile
            };
        }

        return $profile;
    }

    /**
     * Respect explicit thinking overrides for hybrid models.
     */
    private function applyQwenSampling(?array &$args, ?bool $enable_thinking, ?string $configured_effort): void
    {
        // Matches Qwen3.5+ (3.5, 3.6, 3.7, … 3.10, …) and any Qwen4+ (4.x,
        // 5.x, …). Keeps the regex forward-compatible with future releases.
        // Official Unsloth recommendation (https://unsloth.ai/docs/models/qwen3.6):
        //   Thinking / General:  temp=1.0, top_p=0.95, top_k=20, min_p=0.0, presence_penalty=1.5
        //   Instruct / General:  temp=0.7, top_p=0.8,  top_k=20, min_p=0.0, presence_penalty=1.5
        // presence_penalty=1.5 is critical to prevent repetition loops during reasoning
        // (confirmed looping on 3.6-35B-A3B without it — same MoE/A3B architecture as 3.5).
        // Resolve effective thinking mode:
        //   - explicit $enable_thinking=true/false from caller takes precedence
        //   - null means "use server-side default" — we can't see that default here,
        //     but our llama-server is started with enable_thinking=true for this
        //     family, so null is treated like true for sampling purposes.
        $thinking_effective = $enable_thinking !== false;
        if ($thinking_effective) {
            $args['temperature'] = 1.0;
            $args += [
                'top_p' => 0.95,
                'top_k' => 20,
                'min_p' => 0.0,
                'presence_penalty' => 1.5,
                'repeat_penalty' => 1.0
            ];
        }
        if (!$thinking_effective) {
            $args['temperature'] = 0.7;
            $args += [
                'top_p' => 0.8,
                'top_k' => 20,
                'min_p' => 0.0,
                'presence_penalty' => 1.5,
                'repeat_penalty' => 1.0
            ];
        }

        // Only emit chat_template_kwargs when the caller explicitly wants to
        // override the server default. Leaving it unset keeps the llama-server
        // startup value (--chat-template-kwargs) in charge.
        if ($enable_thinking !== null) {
            $args['chat_template_kwargs'] = ($args['chat_template_kwargs'] ?? []) + [
                'enable_thinking' => $enable_thinking
            ];
            // soft hint to keep the <think> block bounded — Qwen3.x's chat
            // template renders this into a system-level instruction (not a
            // hard server-side cap), so the model self-conditions rather
            // than getting truncated mid-thought
            if ($enable_thinking) {
                $args['chat_template_kwargs'] += [
                    'thinking_budget' =>
                        $configured_effort !== null ? $this->getEffortBudgetTokensForRequest($configured_effort) : 2000
                ];
            }
        }
    }

    /**
     * Only GLM 5 and later accept the thinking override.
     */
    private function applyGlmSampling(
        ?array &$args,
        bool $uses_tools,
        ?string $configured_effort,
        ?bool $enable_thinking,
        array $_glm
    ): void {
        // Covers GLM-4.7 / GLM-4.7-Flash and GLM-5.x / GLM-5.1.
        // Officially documented sampler profiles:
        //   General      : temperature=1.0, top_p=0.95, min_p=0.01    (https://unsloth.ai/docs/models/glm-5.1)
        //   Tool-Calling : temperature=0.7, top_p=1.0,  min_p=0.01    (https://unsloth.ai/docs/models/tutorials/glm-4.7-flash)
        // repeat_penalty must be disabled (=1.0) per the GLM-4.7-Flash tutorial.
        // Charly's master and any sub-chat that issues MCP tools both run as
        // tool-calling — switch profile based on $uses_tools so the same
        // handler covers both paths cleanly.
        // hybrid-thinking enable_thinking is only valid for GLM ≥ 5; the
        // GLM-4.7-Flash tutorial does not document a thinking flag, so we
        // only emit chat_template_kwargs when the caller explicitly requests
        // an override AND we're on a hybrid-thinking model line.
        //
        // Anti-loop hardening (community-sourced, not in unsloth's official
        // sampler profile but observed to mitigate the deterministic
        // <think>-block runaway documented in
        // https://huggingface.co/unsloth/GLM-4.7-Flash-GGUF/discussions/26
        // and https://github.com/ggml-org/llama.cpp/issues/19613):
        //   - top_k=40 caps the candidate pool, preventing the model from
        //     getting stuck cycling between low-probability synonyms during
        //     reasoning
        //   - DRY (Don't Repeat Yourself) sampler bites n-gram repetitions
        //     at the sampler level without disturbing the global token
        //     distribution like repeat_penalty would
        //   - thinking_budget_tokens=4000 is a per-request hint to llama.cpp
        //     to inject </think> after N reasoning tokens; documented for
        //     Qwen3.5+ in llama.cpp Discussion #21445, untested for GLM but
        //     llama.cpp ignores unknown keys silently, so it costs nothing
        if ($uses_tools) {
            $args['temperature'] = 0.7;
            $args += [
                'top_p' => 1.0,
                'top_k' => 40,
                'min_p' => 0.01,
                'repeat_penalty' => 1.0,
                'dry_multiplier' => 0.8,
                'dry_base' => 1.75,
                'dry_allowed_length' => 2,
                'thinking_budget_tokens' =>
                    $configured_effort !== null ? $this->getEffortBudgetTokensForRequest($configured_effort) : 4000
            ];
        }
        if (!$uses_tools) {
            $args['temperature'] = 1.0;
            $args += [
                'top_p' => 0.95,
                'top_k' => 40,
                'min_p' => 0.01,
                'repeat_penalty' => 1.0,
                'dry_multiplier' => 0.8,
                'dry_base' => 1.75,
                'dry_allowed_length' => 2,
                'thinking_budget_tokens' =>
                    $configured_effort !== null ? $this->getEffortBudgetTokensForRequest($configured_effort) : 4000
            ];
        }

        $glm_major = (int) $_glm[1];
        if ($enable_thinking !== null && $glm_major >= 5) {
            $args['chat_template_kwargs'] = ($args['chat_template_kwargs'] ?? []) + [
                'enable_thinking' => $enable_thinking
            ];
        }
    }

    /**
     * Keep caller-specified sampling values ahead of model defaults.
     */
    private function applyLocalSampling(
        ?array &$args,
        string $model_name,
        bool $uses_tools,
        ?bool $enable_thinking,
        ?string $configured_effort
    ): void {
        // --- sampling parameters per model family ---
        if (str_contains($model_name, 'qwq')) {
            $args += ['top_p' => 0.95, 'top_k' => 40];
            return;
        }

        if (
            preg_match('/qwen(\d+)\.(\d+)/', $model_name, $_qm) === 1 &&
            ((int) $_qm[1] >= 4 || ((int) $_qm[1] === 3 && (int) $_qm[2] >= 5))
        ) {
            $this->applyQwenSampling($args, $enable_thinking, $configured_effort);
            return;
        }

        if (str_contains($model_name, 'qwen3')) {
            $args += ['top_p' => 0.8, 'top_k' => 20];
            return;
        }

        if (str_contains($model_name, 'minimax') && str_contains($model_name, 'm2')) {
            // Official MiniMax M2.7 recommendation (https://unsloth.ai/docs/models/minimax-m27
            // and the MiniMaxAI/MiniMax-M2.7 HuggingFace card):
            // temperature=1.0, top_p=0.95, top_k=40, min_p=0.01 — and explicitly
            // NO penalty parameters. The model was tuned to work without
            // presence_penalty, frequency_penalty or repeat_penalty; adding them
            // disturbs the token distribution and (with llama.cpp at Q4_K_XL)
            // causes the model to emit EOS prematurely after just the intro
            // text, before any tool calls. If repetition loops in the <think>
            // stream re-appear, prefer a small frequency_penalty (~0.3) over a
            // large presence_penalty.
            $args['temperature'] = 1.0;
            $args += [
                'top_p' => 0.95,
                'top_k' => 40,
                'min_p' => 0.01
            ];
            return;
        }

        if (preg_match('/gemma-?(\d+)/', $model_name, $_gm) === 1 && (int) $_gm[1] >= 4) {
            // Official Gemma 4 recommendation (https://unsloth.ai/docs/models/gemma-4):
            // temperature=1.0, top_p=0.95, top_k=64. No penalty parameters
            // documented. enable_thinking is controlled via chat_template_kwargs
            // server-side (set in runpod.sh per-model startup).
            $args['temperature'] = 1.0;
            $args += [
                'top_p' => 0.95,
                'top_k' => 64
            ];
            // Allow caller to override the server-default enable_thinking flag
            // (mirrors the Qwen3.5+ branch above for consistency).
            if ($enable_thinking !== null) {
                $args['chat_template_kwargs'] = ($args['chat_template_kwargs'] ?? []) + [
                    'enable_thinking' => $enable_thinking
                ];
            }
            return;
        }

        if (
            preg_match('/glm-?(\d+)\.?(\d+)?/', $model_name, $_glm) === 1 &&
            ((int) $_glm[1] >= 5 || ((int) $_glm[1] === 4 && (int) ($_glm[2] ?? 0) >= 7))
        ) {
            $this->applyGlmSampling($args, $uses_tools, $configured_effort, $enable_thinking, $_glm);
            return;
        }

        if (preg_match('/kimi-?k(\d+)\.?(\d+)?/', $model_name, $_kim) === 1) {
            // Official Kimi K2.6 recommendation (https://unsloth.ai/docs/models/kimi-k2.6):
            //   Thinking Mode (default): temperature=1.0, top_p=0.95
            //   Instant Mode (non-think): temperature=0.6, top_p=0.95
            // Hybrid thinking model — enable_thinking via chat_template_kwargs.
            // Treats Kimi-Dev variants as legacy (they don't match this regex,
            // they match `kimi-dev` not `kimi-k…`).
            $thinking_effective = $enable_thinking !== false;
            $args['temperature'] = $thinking_effective ? 1.0 : 0.6;
            $args += [
                'top_p' => 0.95
            ];
            if ($enable_thinking !== null) {
                $args['chat_template_kwargs'] = ($args['chat_template_kwargs'] ?? []) + [
                    'enable_thinking' => $enable_thinking
                ];
            }
            return;
        }

        if (str_contains($model_name, 'gpt-oss') && $uses_tools) {
            $args += ['top_p' => 0.9, 'top_k' => 20];
        }
    }

    protected function stripThinkingBlocks(string $text): string
    {
        // remove <think>...</think> blocks produced by reasoning models (e.g. QwQ).
        // also strip orphan closing </think> tags — llama-server occasionally
        // misclassifies the closing tag as content when the think block is
        // empty (post-tool-turn after a tool_call), leaving '</think>...' at
        // the start of the assistant content.
        $text = preg_replace('/<think>.*?<\/think>\s*/s', replacement: '', subject: $text);
        $text = preg_replace('/^\s*<\/think>\s*/', replacement: '', subject: $text);
        return trim($text);
    }

    /**
     * Whitespace-runaway detector for streamed buffers.
     *
     * Inspects the trailing whitespace run on every currently-growing stream
     * buffer (reasoning + every assembling tool_call's arguments). Stateless —
     * the buffers themselves are the source of truth. Throws when any trailing
     * run exceeds the threshold — symptom of a sampling loop (observed on
     * GPT-5.5 around JSON tool_call closing boundaries: model produces
     * \n/\t/space tokens indefinitely instead of emitting the closing brace).
     *
     * @throws \RuntimeException when the trailing whitespace run exceeds the threshold.
     */
    protected function detectWhitespaceEndlessLoop(): void
    {
        $threshold = 500;
        $buffers = [['reasoning', $this->stream_reasoning_buffer]];
        $tcs = $this->stream_response->result->choices[0]->message->tool_calls ?? [];
        foreach ($tcs as $tc) {
            if (isset($tc['function']['arguments'])) {
                $buffers[] = ['tool_call arguments', $tc['function']['arguments']];
            }
        }
        foreach ($buffers as [$context, $buffer]) {
            $trail = strlen($buffer) - strlen(rtrim($buffer, characters: " \t\n\r"));
            if ($trail > $threshold) {
                throw new \RuntimeException(
                    'whitespace runaway: ' .
                        $trail .
                        ' trailing whitespace chars in ' .
                        $context .
                        ' stream (threshold ' .
                        $threshold .
                        ') — likely sampling-loop'
                );
            }
        }
    }

    /**
     * Stateful removal of <tool_call>...</tool_call> and <minimax:tool_call>...</minimax:tool_call>
     * blocks from a streamed text. Handles tags split across chunks by buffering partial tag prefixes.
     * Used to hide tool call XML from user-visible content/reasoning streams
     * (they are extracted separately by the reasoning_buffer parser).
     */
    protected function stripToolCallBlocks(string $text): string
    {
        // strip both minimax and standard tool_call blocks
        $text = $this->stripToolCallBlocksPair($text, '<minimax:tool_call>', '</minimax:tool_call>');
        return $this->stripToolCallBlocksPair($text, '<tool_call>', '</tool_call>');
    }

    protected function stripToolCallBlocksPair(string $text, string $open_tag, string $close_tag): string
    {
        $pending = $this->stream_tool_call_strip_tag_buf . $text;
        $this->stream_tool_call_strip_tag_buf = '';
        $out = '';

        while ($pending !== '') {
            $needle = $this->stream_tool_call_strip_in_block ? $close_tag : $open_tag;
            $pos = strpos($pending, $needle);
            if ($pos !== false) {
                if (!$this->stream_tool_call_strip_in_block) {
                    $out .= substr($pending, offset: 0, length: $pos);
                    $this->stream_tool_call_strip_in_block = true;
                    $pending = substr($pending, $pos + strlen($open_tag));
                    continue;
                }
                $this->stream_tool_call_strip_in_block = false;
                $pending = substr($pending, $pos + strlen($close_tag));
                continue;
            }
            // no match found; buffer a possible partial-tag suffix
            $max_len = max(strlen($open_tag), strlen($close_tag)) - 1;
            $buf_len = 0;
            for ($i = min($max_len, strlen($pending)); $i >= 1; $i--) {
                $tail = substr($pending, -$i);
                if (str_starts_with($open_tag, $tail) || str_starts_with($close_tag, $tail)) {
                    $buf_len = $i;
                    break;
                }
            }
            if ($buf_len > 0) {
                $this->stream_tool_call_strip_tag_buf = substr($pending, -$buf_len);
                $pending = substr($pending, offset: 0, length: strlen($pending) - $buf_len);
            }
            if (!$this->stream_tool_call_strip_in_block) {
                $out .= $pending;
            }
            break;
        }
        return $out;
    }

    protected function resetToolCallStripState(): void
    {
        $this->stream_tool_call_strip_in_block = false;
        $this->stream_tool_call_strip_tag_buf = '';
    }

    protected static function extractErrorMessage(mixed $input): ?string
    {
        // accepts either a parsed error array (from stream callbacks)
        // or a full response object (from askThis)
        if (!is_object($input) && !is_array($input)) {
            return null;
        }
        if (is_array($input)) {
            $error = $input;
        }

        if (is_object($input)) {
            $error = $input->result->error ?? null;
            if ($error === null && ($input->result->type ?? null) === 'error') {
                $error = $input->result->error ?? null;
            }
            if ($error === null) {
                return null;
            }
        }

        if (is_string($error)) {
            return $error;
        }
        // normalize object to array
        if (is_object($error)) {
            $error = json_decode(json_encode($error), associative: true);
        }
        if (!is_array($error)) {
            return null;
        }
        if ($error['metadata']['raw'] ?? false) {
            return $error['metadata']['raw'];
        }
        $msg = $error['message'] ?? json_encode($error, JSON_UNESCAPED_UNICODE);
        // enrich with metadata details (e.g. openrouter error_type, provider_name)
        if (($error['metadata'] ?? []) !== [] && is_array($error['metadata'])) {
            $details = array_filter($error['metadata'], static fn($v) => is_string($v));
            if ($details !== []) {
                $msg .=
                    ' (' .
                    implode(', ', array_map(static fn($k, $v) => "{$k}: {$v}", array_keys($details), $details)) .
                    ')';
            }
        }
        return $msg;
    }

    protected function normalizeStreamTextDelta(
        string $text,
        string $existing_text = '',
        bool $strip_leading_newlines = false
    ): string {
        if ($strip_leading_newlines) {
            $text = ltrim($text, characters: "\n");
        }

        if ($text === '') {
            return '';
        }

        $this->stream_reasoning_id = null;
        $existing_newline_count = 0;
        if ($existing_text !== '' && preg_match('/\n+$/', $existing_text, $existing_matches) === 1) {
            $existing_newline_count = strlen($existing_matches[0]);
        }

        if ($existing_newline_count > 0 && preg_match('/^\n+/', $text, $leading_matches) === 1) {
            $allowed_leading_newlines = max(0, 2 - min($existing_newline_count, 2));
            $text = str_repeat("\n", $allowed_leading_newlines) . substr($text, strlen($leading_matches[0]));
        }

        return preg_replace('/\n{3,}/', replacement: "\n\n", subject: $text);
    }

    protected function parseJson(mixed $msg): mixed
    {
        if (is_string($msg) && __::string_is_json(trim($msg))) {
            return json_decode(trim($msg));
        }
        if (is_string($msg) && preg_match('/```(?:json)?\s*(\{.*?\}|\[.*?\])\s*```/s', $msg, $m) === 1) {
            $decoded = json_decode($m[1]);
            if ($decoded !== null || strtolower(trim($m[1])) === 'null') {
                return $decoded;
            }
        }
        if (is_string($msg) && preg_match('/\{(?:[^{}]|(?R))*\}|\[(?:[^\[\]]|(?R))*\]/', $msg, $m) === 1) {
            $decoded = json_decode($m[0]);
            if ($decoded !== null || strtolower(trim($m[0])) === 'null') {
                return $decoded;
            }
        }
        return $msg;
    }

    public function getSessionId(): ?string
    {
        return $this->session_id;
    }

    public function __clone()
    {
        if ($this->session_id !== null) {
            self::$session_instances[$this->session_id] = (self::$session_instances[$this->session_id] ?? 0) + 1;
        }
    }

    public function __destruct()
    {
        if ($this->session_id === null || !isset(self::$session_instances[$this->session_id])) {
            return;
        }
        if (--self::$session_instances[$this->session_id] > 0) {
            return;
        }
        unset(self::$session_instances[$this->session_id], self::$sessions[$this->session_id]);
    }

    /**
     * Return the native conversation identifier reported by a CLI harness.
     */
    public function getCliSessionId(): ?string
    {
        return $this->cli_session_id;
    }

    /**
     * Keep native CLI session state separate from shared authentication.
     */
    public function setCliStorage(?string $cli_session_home, ?string $cli_auth_home): static
    {
        $cli_session_home = trim($cli_session_home ?? '');
        $cli_auth_home = trim($cli_auth_home ?? '');
        $this->cli_session_home = $cli_session_home !== '' ? $cli_session_home : null;
        $this->cli_auth_home = $cli_auth_home !== '' ? $cli_auth_home : null;
        return $this;
    }

    public function getSessionContent(): array
    {
        return self::$sessions[$this->session_id];
    }

    public function getAutoCompactRemovedMessages(): array
    {
        return $this->auto_compact_removed_messages;
    }

    // only a harness can use them: they are placed on disk for the cli to discover.
    // every other provider carries the same knowledge inside its system prompt
    public function setCliSkills(array $skills): static
    {
        $this->cli_skills = $skills;
        return $this;
    }

    // harnesses render it as a real system prompt, everyone else gets it as
    // the first message of the session
    public function setSystemPrompt(string $prompt): static
    {
        $prompt = $this->trimPrompt($prompt);
        if ($prompt === '') {
            return $this;
        }
        $this->system_prompt = $prompt;
        if ($this->is_harness !== true) {
            $this->prependPromptToSession($prompt);
        }
        return $this;
    }

    public function prependPromptToSession(string $prompt, mixed $files = null): void
    {
        $prompt = $this->trimPrompt($prompt);
        array_unshift(self::$sessions[$this->session_id], $this->bringPromptInFormat($prompt, $files));
    }

    public function appendPromptToSession(string $prompt, mixed $files = null): void
    {
        $prompt = $this->trimPrompt($prompt);
        self::$sessions[$this->session_id][] = $this->bringPromptInFormat($prompt, $files);
    }

    public function log(mixed $msg, ?string $prefix = null): void
    {
        if ($this->log !== null) {
            $msg = $this->redactLogData($msg);
            if (!is_string($msg)) {
                $msg = json_encode($msg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $msg = preg_replace(
                '/(?i)(authorization\s*[:=]\s*bearer\s+)[^\s,\'"}]+/',
                replacement: '$1***',
                subject: $msg
            );
            $msg = preg_replace(
                '/(?i)("?(?:access_token|refresh_token|id_token|client_secret|token|secret|password|api[_-]?key)"?\s*[:=]\s*")([^"]+)(")/',
                replacement: '$1***$3',
                subject: $msg
            );
            $msg = preg_replace(
                '/(?i)(\b[a-z0-9_]*(?:access_token|refresh_token|id_token|client_secret|token|secret|password|passwd|passphrase|api[_-]?key|private[_-]?key|access[_-]?key|authorization|cookie)\b\s*[:=]\s*)(?:"[^"]*"|\'[^\']*\'|[^\s\\,;]+)/',
                replacement: '$1***',
                subject: $msg
            );
            $msg = preg_replace_callback(
                '/data:(?<mime>[A-Za-z0-9.+-]+\/[A-Za-z0-9.+-]+)(?:;[^,\s]*)?;base64,(?<payload>[A-Za-z0-9+\/=\-_]+)/i',
                static function (array $matches): string {
                    $payload = strtr($matches['payload'], ['-' => '+', '_' => '/']);
                    $payload .= str_repeat('=', (4 - (strlen($payload) % 4)) % 4);
                    $binary = base64_decode($payload, strict: true);
                    if ($binary === false) {
                        $binary = $matches['payload'];
                    }
                    return sprintf(
                        '[binary data omitted: mime=%s bytes=%d sha256=%s]',
                        $matches['mime'],
                        strlen($binary),
                        hash('sha256', $binary)
                    );
                },
                $msg
            );
            $msg = preg_replace_callback(
                '/(?<prefix>\\\\?"data\\\\?"\s*:\s*\\\\?")(?<payload>[A-Za-z0-9+\/=\-_]+)(?<middle>\\\\?"\s*,\s*\\\\?"(?:mimeType|mime_type)\\\\?"\s*:\s*\\\\?")(?<mime>[A-Za-z0-9.+-]+\/[A-Za-z0-9.+-]+)(?<suffix>\\\\?")/i',
                static function (array $matches): string {
                    $payload = strtr($matches['payload'], ['-' => '+', '_' => '/']);
                    $payload .= str_repeat('=', (4 - (strlen($payload) % 4)) % 4);
                    $binary = base64_decode($payload, strict: true);
                    if ($binary === false) {
                        $binary = $matches['payload'];
                    }
                    return sprintf(
                        '%s[binary data omitted: mime=%s bytes=%d sha256=%s]%s%s%s',
                        $matches['prefix'],
                        $matches['mime'],
                        strlen($binary),
                        hash('sha256', $binary),
                        $matches['middle'],
                        $matches['mime'],
                        $matches['suffix']
                    );
                },
                $msg
            );
            /*
            $msg = str_replace(["\r\n", "\r", "\n"], ' ', $msg);
            $msg = preg_replace_callback(
                '/s:(\d+):"(.*?)";/s',
                function ($matches) {
                    return strlen($matches[2]) > 1000 ? 's:' . $matches[1] . ':"...";' : $matches[0];
                },
                $msg
            );
            */
            $msg =
                'ℹ️' .
                ' ' .
                $this->name .
                ' - ' .
                $this->model .
                ' - ' .
                \DateTime::createFromFormat('U.u', sprintf('%.6F', microtime(true)))
                    ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                    ->format('Y-m-d H:i:s.u') .
                ($prefix !== null ? ' - ' . $prefix : '') .
                ' ' .
                'ℹ️' .
                PHP_EOL .
                $msg .
                PHP_EOL .
                PHP_EOL;
            file_put_contents($this->log, $msg, FILE_APPEND);
        }
    }

    /**
     * Redact sensitive fields before serialization.
     */
    private function redactLogData(mixed $msg): mixed
    {
        $sensitiveValues = [];
        foreach ($this->mcp_servers ?? [] as $mcpServer) {
            $authorizationToken = $mcpServer['authorization_token'] ?? null;
            if (is_string($authorizationToken) && $authorizationToken !== '') {
                $sensitiveValues[] = $authorizationToken;
            }
        }
        $redact = static function (mixed $value) use (&$redact, $sensitiveValues): mixed {
            if (is_object($value)) {
                $value = (array) $value;
            }
            if (is_array($value)) {
                $contentType = strtolower((string) ($value['type'] ?? ''));
                $mimeType = $value['mimeType'] ?? ($value['mime_type'] ?? ($value['media_type'] ?? null));
                $binaryData = $value['data'] ?? null;
                foreach ($value as $key => $item) {
                    if (
                        is_string($key) &&
                        preg_match(
                            '/^(?:authorization|authorization_token|access_token|refresh_token|id_token|client_secret|token|secret|password|passwd|passphrase|api[_-]?key|private[_-]?key|access[_-]?key|cookie)$/i',
                            $key
                        ) === 1
                    ) {
                        $value[$key] = '***';
                        continue;
                    }
                    if (
                        $key === 'data' &&
                        in_array($contentType, ['audio', 'image', 'base64'], strict: true) &&
                        is_string($binaryData) &&
                        is_string($mimeType)
                    ) {
                        $payload = strtr($binaryData, ['-' => '+', '_' => '/']);
                        $payload .= str_repeat('=', (4 - (strlen($payload) % 4)) % 4);
                        $binary = base64_decode($payload, strict: true);
                        if ($binary === false) {
                            $binary = $binaryData;
                        }
                        $value[$key] = sprintf(
                            '[binary data omitted: mime=%s bytes=%d sha256=%s]',
                            $mimeType,
                            strlen($binary),
                            hash('sha256', $binary)
                        );
                        continue;
                    }
                    $value[$key] = $redact($item);
                }
                return $value;
            }
            if (!is_string($value)) {
                return $value;
            }
            if ($sensitiveValues !== []) {
                $value = str_replace($sensitiveValues, replace: '***', subject: $value);
            }
            $trimmedValue = trim($value);
            if (($trimmedValue[0] ?? '') === '{' || ($trimmedValue[0] ?? '') === '[') {
                $decodedValue = json_decode($value, associative: true);
                if (is_array($decodedValue)) {
                    return json_encode($redact($decodedValue), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
            return preg_replace(
                '/(?i)(\bAIHELPER_MCP_TOKEN_[A-Z0-9_]+\s*=\s*)(?:"(?:\\.|[^"])*"|\'(?:\\.|[^\'])*\'|[^\s,;]+)/',
                replacement: '$1***',
                subject: $value
            ) ?? $value;
        };
        return $redact($msg);
    }

    public function getTestModels(): array
    {
        return array_map(
            static fn($models__value) => $models__value['name'],
            array_values(array_filter($this->models, static fn($models__value) => $models__value['test'] === true))
        );
    }

    protected function getContextLengthForModel(): int
    {
        foreach ($this->models as $models__value) {
            if ($models__value['name'] === $this->model) {
                return $models__value['context_length'] ?? 128_000;
            }
        }
        return 128_000;
    }

    protected function getMaxOutputTokensForModel(): int
    {
        foreach ($this->models as $models__value) {
            if ($models__value['name'] === $this->model) {
                return $models__value['max_output_tokens'] ?? 16_384;
            }
        }
        return 16_384;
    }

    protected function addCosts(mixed $response, array &$return): void
    {
        //$this->log($response, 'add costs');
        //$this->log('response with length ' . strlen(json_encode($response)), 'add costs');

        $input_tokens = 0;
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->usage ?? null) &&
            __::x($response?->result?->usage->input_tokens ?? null)
        ) {
            $input_tokens += $response->result->usage->input_tokens;
        }
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->usageMetadata ?? null) &&
            __::x($response?->result?->usageMetadata->promptTokenCount ?? null)
        ) {
            $input_tokens += $response->result->usageMetadata->promptTokenCount;
        }
        // chat completions format (openrouter)
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->usage ?? null) &&
            __::x($response?->result?->usage->prompt_tokens ?? null)
        ) {
            $input_tokens += $response->result->usage->prompt_tokens;
        }

        $usage = $response->result->usage ?? null;
        // OpenAI and Gemini include cache hits in the prompt total; Anthropic reports them separately.
        $included =
            $usage->input_tokens_details->cached_tokens ??
            ($usage->prompt_tokens_details->cached_tokens ??
                ($response->result->usageMetadata->cachedContentTokenCount ?? 0));
        $input_tokens = max(0, $input_tokens - $included);
        $input_cached_tokens = $included + ($usage->cache_read_input_tokens ?? 0);
        $cacheWriteTokens = $usage->cache_creation_input_tokens ?? 0;

        $output_tokens = 0;
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->usage ?? null) &&
            __::x($response?->result?->usage->output_tokens ?? null)
        ) {
            $output_tokens += $response->result->usage->output_tokens;
        }
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->usageMetadata ?? null) &&
            __::x($response?->result?->usageMetadata->candidatesTokenCount ?? null)
        ) {
            $output_tokens += $response->result->usageMetadata->candidatesTokenCount;
        }
        // chat completions format (openrouter)
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->usage ?? null) &&
            __::x($response?->result?->usage->completion_tokens ?? null)
        ) {
            $output_tokens += $response->result->usage->completion_tokens;
        }

        $costs = 0;
        foreach ($this->models as $models__value) {
            if ($models__value['name'] === $this->model) {
                // image/audio model entries carry costs.image|audio instead of
                // input/output token rates — guard with ?? 0 so a stray ask()
                // call on a non-text model does not warn.
                $rates = $models__value['costs'];
                $costs =
                    $input_tokens * ($rates['input'] ?? 0) +
                    $input_cached_tokens * ($rates['input_cached'] ?? ($rates['input'] ?? 0)) +
                    $cacheWriteTokens * ($rates['input_cache_write'] ?? ($rates['input'] ?? 0)) +
                    $output_tokens * ($rates['output'] ?? 0);
                break;
            }
        }

        $this->log(
            round($costs, precision: 5) . ' - response with length ' . strlen(json_encode($response)),
            'add costs'
        );
        $return['costs'] += round($costs, precision: 5);
        if (!isset($return['output_tokens'])) {
            $return['output_tokens'] = 0;
        }
        $return['output_tokens'] += $output_tokens;
    }

    protected function getStreamCallback(): ?\Closure
    {
        if ($this->stream === false) {
            return null;
        }

        $this->stream_event = null;
        $this->stream_buffer_in = '';
        $this->stream_buffer_data = '';
        $this->stream_current_block_type = null;
        $this->stream_reasoning_id = null;
        $this->stream_block_offset = 0;
        $this->stream_text_id = null;
        $this->stream_text_blocks = [];
        $this->stream_text_phases = [];
        $this->stream_first_text_sent = false;
        $this->stream_running = false;
        $this->stream_in_think = false;
        $this->stream_think_tag_buf = '';
        $this->stream_callback = null;

        // the cli harnesses hand over literal anthropic streaming events
        if ($this->is_harness || in_array($this->name, ['anthropic', 'test'], strict: true)) {
            $this->initializeBlockStream();
        }

        if ($this->name === 'openai' || $this->name === 'lmstudio') {
            $this->initializeResponseStream();
        }

        if (in_array($this->name, ['openrouter', 'llamacpp', 'nvidia', 'cliproxyapi'], strict: true)) {
            $this->initializeChatStream();
        }

        if ($this->name === 'google') {
            $this->initializeGoogleStream();
        }

        if (!headers_sent() && ob_get_length() <= 0) {
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');
            header('Cache-Control: no-cache, no-transform');
        }
        $initial_ob_level = ob_get_level();
        while (ob_get_level() > $initial_ob_level) {
            ob_end_clean();
        }
        // set php settings
        if (!headers_sent() && ob_get_length() <= 0) {
            foreach (
                ['zlib.output_compression' => '0', 'output_buffering' => '0', 'implicit_flush' => '1']
                as $setting => $value
            ) {
                try {
                    ini_set($setting, $value);
                } catch (\ValueError) {
                    continue;
                }
            }
        }
        // 2k padding (for browsers)
        ob_implicit_flush(true);
        echo ': pad ' . str_repeat(' ', times: 2048) . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();

        return $this->stream_callback;
    }

    /**
     * Keep the text separator and metadata aligned with the native block index.
     */
    private function startStreamBlock(mixed $parsed): void
    {
        // add new content block
        if (isset($parsed['type']) && $parsed['type'] === 'content_block_start') {
            $this->stream_reasoning_id = null;
            $initial_block_type = $parsed['content_block']['type'] ?? null;
            $initial_thinking = $parsed['content_block']['thinking'] ?? '';
            // if this is not the first block and previous was text, add separator
            if ($this->stream_current_block_type === 'text' && ($this->stream_response->result->content ?? []) !== []) {
                $lastBlock = end($this->stream_response->result->content);
                if (isset($lastBlock->text) && $lastBlock->text !== '' && !preg_match('/\n$/', $lastBlock->text)) {
                    $text = "\n\n";
                    $lastBlock->text .= $text;
                    $this->emitTextDelta(
                        $text,
                        $this->stream_text_blocks[array_key_last($this->stream_response->result->content)] ?? null
                    );
                    $this->stream_running = false;
                }
            }
            if ($initial_block_type === 'thinking' && is_string($initial_thinking) && $initial_thinking !== '') {
                $this->emitReasoningDelta($initial_thinking);
            }
            // add the full content block from the API
            if (isset($parsed['content_block'])) {
                $contentBlock = $parsed['content_block'];
                if ($this->is_harness === true && $initial_block_type === 'text') {
                    unset($contentBlock['id'], $contentBlock['phase']);
                }
                $this->stream_response->result->content[] = (object) $contentBlock;
            }
            if ($initial_block_type === 'text') {
                $index = $this->stream_block_offset + ($parsed['index'] ?? 0);
                $id = 'text-' . ($parsed['content_block']['id'] ?? bin2hex(random_bytes(8)));
                $this->stream_text_blocks[$index] = $id;
                $this->setStreamTextPhase($id, $parsed['content_block']['phase'] ?? null);
                $initialText = (string) ($parsed['content_block']['text'] ?? '');
                if ($initialText !== '') {
                    $this->stream_first_text_sent = true;
                    $this->stream_text_emitted_since_tool = true;
                }
                $this->emitTextDelta($initialText, $id);
            }
            $this->stream_current_block_type = $parsed['content_block']['type'] ?? null;
        }
    }

    /**
     * Skip the rest of the event when no visible delta remains.
     */
    private function appendStreamBlock(mixed $parsed): bool
    {
        if (isset($parsed['type']) && $parsed['type'] === 'content_block_delta') {
            $index = $this->stream_block_offset + ($parsed['index'] ?? 0);
            if (isset($this->stream_response->result->content[$index])) {
                $block = &$this->stream_response->result->content[$index];

                // handle text delta
                if (isset($parsed['delta']['text'])) {
                    $text = $parsed['delta']['text'];
                    $existing_text = isset($block->text) ? $block->text : '';

                    // strip leading newlines at the start of each text block
                    $text = $this->normalizeStreamTextDelta($text, $existing_text, $existing_text === '');
                    if ($text === '') {
                        $this->stream_buffer_data = '';
                        $this->stream_event = null;
                        return false;
                    }
                    $this->stream_first_text_sent = true;
                    $this->stream_text_emitted_since_tool = true;

                    if (!isset($block->text)) {
                        $block->text = '';
                    }
                    $block->text .= $text;

                    $this->emitTextDelta($text, $this->stream_text_blocks[$index] ?? null);
                    $this->stream_running = false;
                }

                // handle tool_use input delta (partial_json)
                if (isset($parsed['delta']['partial_json'])) {
                    // convert input to string if it's an object/array from content_block_start
                    if (!isset($block->input) || !is_string($block->input)) {
                        $block->input = '';
                    }
                    $block->input .= $parsed['delta']['partial_json'];
                }

                // handle thinking delta
                $delta_type = $parsed['delta']['type'] ?? null;
                $is_thinking_delta =
                    $delta_type === 'thinking_delta' || ($delta_type === null && isset($parsed['delta']['thinking']));
                if ($is_thinking_delta && isset($parsed['delta']['thinking'])) {
                    $thinking_chunk = (string) $parsed['delta']['thinking'];
                    if ($thinking_chunk !== '') {
                        if (!isset($block->thinking)) {
                            $block->thinking = '';
                        }
                        $block->thinking .= $thinking_chunk;
                        $this->emitReasoningDelta($thinking_chunk);
                        $this->stream_running = false;
                    }
                }

                // handle signature delta (required for multi-turn: thinking blocks must be resent with valid signature)
                if (isset($parsed['delta']['signature'])) {
                    $block->signature = $parsed['delta']['signature'];
                }
            }
        }
        return true;
    }

    /**
     * Decode tool input only once the entire block has arrived.
     */
    private function finishStreamBlock(mixed $parsed): void
    {
        if (isset($parsed['type']) && $parsed['type'] === 'content_block_stop') {
            $index = isset($parsed['index'])
                ? $this->stream_block_offset + $parsed['index']
                : count($this->stream_response->result->content) - 1;

            // parse partial_json input to real json object for tool_use/mcp_tool_use blocks
            if (isset($this->stream_response->result->content[$index])) {
                $block = &$this->stream_response->result->content[$index];
                // a tool without arguments never sends a partial_json, so its
                // input is still the empty array json_decode made of "{}"
                if (is_array($block->input ?? null) && $block->input === []) {
                    $block->input = new \stdClass();
                }
                if (isset($block->input) && is_string($block->input)) {
                    // convert empty string to empty object (anthropic API requires tool_use.input to be a dict, not an array — json_encode(new stdClass()) → "{}", json_encode([]) → "[]")
                    if ($block->input === '') {
                        $block->input = new \stdClass();
                    }

                    if (is_string($block->input)) {
                        $parsedInput = json_decode($block->input);
                        if ($parsedInput !== null) {
                            // Empty JSON arrays also represent a tool without arguments.
                            $block->input = $parsedInput === [] ? new \stdClass() : $parsedInput;
                        }
                    }
                }
            }

            // add newline for pause_turn (next sentence coming in new request)
            if (
                $this->stream_current_block_type === 'text' &&
                $this->stream_response->result->stop_reason === 'pause_turn'
            ) {
                if (
                    isset(
                        $this->stream_response->result->content[$index],
                        $this->stream_response->result->content[$index]->text
                    )
                ) {
                    $text = "\n\n";
                    $this->stream_response->result->content[$index]->text .= $text;
                    $this->emitTextDelta($text, $this->stream_text_blocks[$index] ?? null);
                    $this->stream_running = false;
                }
            }
        }
    }

    /**
     * Track native message offsets across a multi-message response.
     */
    private function handleBlockEvent(): void
    {
        $parsed = json_decode($this->stream_buffer_data, associative: true);
        $this->stream_running = true;

        if ($this->stream_event === 'harness_session' && is_array($parsed)) {
            echo "event: harness_session\n";
            echo 'data: ' . json_encode($parsed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
            $this->stream_running = false;
        }

        // extract stop_reason from message_delta event
        if (isset($parsed['type']) && $parsed['type'] === 'message_delta' && isset($parsed['delta']['stop_reason'])) {
            $this->stream_response->result->stop_reason = $parsed['delta']['stop_reason'];
        }

        // anchor the block indices of the message that starts here
        if (isset($parsed['type']) && $parsed['type'] === 'message_start') {
            $this->stream_block_offset = count($this->stream_response->result->content ?? []);
            $this->stream_text_id = null;
        }

        $this->startStreamBlock($parsed);

        if (($parsed['type'] ?? '') === 'content_block_metadata') {
            $index = $this->stream_block_offset + ($parsed['index'] ?? 0);
            if (isset($this->stream_text_blocks[$index])) {
                $this->setStreamTextPhase($this->stream_text_blocks[$index], $parsed['phase'] ?? null);
            }
        }

        // stream delta content
        if (!$this->appendStreamBlock($parsed)) {
            return;
        }

        // content_block_stop: finalize content blocks and parse partial_json to real json
        $this->finishStreamBlock($parsed);

        if (isset($parsed['usage'])) {
            $this->stream_response->result->usage->input_tokens += $parsed['usage']['input_tokens'] ?? 0;
            $this->stream_response->result->usage->cache_creation_input_tokens +=
                $parsed['usage']['cache_creation_input_tokens'] ?? 0;
            $this->stream_response->result->usage->cache_read_input_tokens +=
                $parsed['usage']['cache_read_input_tokens'] ?? 0;
            $this->stream_response->result->usage->output_tokens += $parsed['usage']['output_tokens'] ?? 0;
            $this->log(
                'ADDED USAGE [' .
                    json_encode($parsed['usage']) .
                    ' - overall cur ' .
                    json_encode($this->stream_response->result->usage) .
                    ']',
                'stream usage'
            );
        }

        if (isset($parsed['type']) && $parsed['type'] === 'message_stop') {
            // harnesses can emit more turns and exit events; ask() ends their stream
            if ($this->is_harness !== true && $this->stream_response->result->stop_reason !== 'pause_turn') {
                // finally sleep to ensure all chunks arrive
                sleep(2);
                echo "data: [DONE]\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
                $this->stream_running = false;
            }
        }

        // send SSE keepalive comment for non-text events (tool calls, thinking, etc.)
        // to prevent client/infrastructure timeout during long-running tool use
        if ($this->stream_running) {
            echo ": keepalive\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
    }

    /**
     * Mirror a non-streaming message while receiving content blocks.
     */
    private function initializeBlockStream(): void
    {
        // mimic non stream result
        $this->stream_response = (object) [
            'result' => (object) [
                'content' => [],
                'stop_reason' => null,
                'usage' => (object) [
                    'input_tokens' => 0,
                    'cache_creation_input_tokens' => 0,
                    'cache_read_input_tokens' => 0,
                    'output_tokens' => 0
                ]
            ]
        ];

        $this->stream_callback = function ($chunk) {
            // libcurl aborts once the write callback reports a length other
            // than the one it handed in
            if ($this->shouldAbort()) {
                $this->aborted = true;
                return 0;
            }
            /*
        echo $chunk;
        return strlen($chunk);
        */

            $this->log($chunk, 'chunk');
            $this->stream_buffer_in .= $chunk;

            // check if chunk is full json
            if (json_decode($chunk, associative: true) !== null) {
                $parsed = json_decode($chunk, associative: true);
                if (isset($parsed['error']['message'])) {
                    $this->stream_response->result->error = (object) [
                        'message' => self::extractErrorMessage($parsed['error'])
                    ];
                }
            }

            // parse line by line
            if (str_contains($this->stream_buffer_in, "\n")) {
                while (($pos = strpos($this->stream_buffer_in, needle: "\n")) !== false) {
                    $line = rtrim(substr($this->stream_buffer_in, offset: 0, length: $pos), characters: "\r");
                    $this->stream_buffer_in = substr($this->stream_buffer_in, $pos + 1);

                    if (str_starts_with($line, 'event: ')) {
                        $this->stream_event = substr($line, offset: 7);
                        continue;
                    }

                    if (str_starts_with($line, 'data: ')) {
                        $dataLine = substr($line, offset: 6);
                        $this->stream_buffer_data =
                            $this->stream_buffer_data === '' ? $dataLine : $this->stream_buffer_data . "\n" . $dataLine;
                        continue;
                    }

                    if ($line === '' && $this->stream_event !== null && $this->stream_buffer_data !== '') {
                        $this->handleBlockEvent();
                    }

                    if ($line === '') {
                        $this->stream_event = null;
                        $this->stream_buffer_data = '';
                        continue;
                    }
                }
            }

            return strlen($chunk);
        };
    }

    /**
     * Hold partial tags until the next chunk supplies the remaining characters.
     */
    private function splitThinkingDelta(string $raw): array
    {
        // split delta into normal text and <think>...</think> reasoning parts
        $pending = $this->stream_think_tag_buf . $raw;
        $this->stream_think_tag_buf = '';
        $normal_text = '';
        $reasoning_text = '';

        while ($pending !== '') {
            $pos = strpos($pending, $this->stream_in_think ? '</think>' : '<think>');
            if ($pos !== false) {
                if ($this->stream_in_think) {
                    $reasoning_text .= substr($pending, offset: 0, length: $pos);
                    $this->stream_in_think = false;
                    $pending = substr($pending, $pos + strlen('</think>'));
                    continue;
                }
                $normal_text .= substr($pending, offset: 0, length: $pos);
                $this->stream_in_think = true;
                $pending = substr($pending, $pos + strlen('<think>'));
                continue;
            }
            // no closing/opening tag found; buffer partial tag at end
            $max_len = strlen($this->stream_in_think ? '</think>' : '<think>') - 1;
            $buf_len = 0;
            for ($i = min($max_len, strlen($pending)); $i >= 1; $i--) {
                $tail = substr($pending, -$i);
                if (str_starts_with('<think>', $tail) || str_starts_with('</think>', $tail)) {
                    $buf_len = $i;
                    break;
                }
            }
            if ($buf_len > 0) {
                $this->stream_think_tag_buf = substr($pending, -$buf_len);
                $pending = substr($pending, offset: 0, length: strlen($pending) - $buf_len);
            }
            if ($this->stream_in_think) {
                $reasoning_text .= $pending;
                break;
            }
            $normal_text .= $pending;
            break;
        }

        return [$normal_text, $reasoning_text];
    }

    /**
     * Skip the rest of the event when no visible delta remains.
     */
    private function appendResponseDelta(mixed $parsed): bool
    {
        if (isset($parsed['type']) && $parsed['type'] === 'response.output_text.delta') {
            if (isset($parsed['delta'])) {
                $raw = $parsed['delta'];

                [$normal_text, $reasoning_text] = $this->splitThinkingDelta($raw);

                if ($reasoning_text !== '') {
                    $this->emitReasoningDelta($reasoning_text);
                    $this->stream_running = false;
                }

                if ($normal_text !== '') {
                    $existing_text = $this->stream_response->result->output[0]->content[0]->text;

                    // strip leading newlines from the very first text chunk
                    $normal_text = $this->normalizeStreamTextDelta(
                        $normal_text,
                        $existing_text,
                        !$this->stream_first_text_sent
                    );
                }

                if ($normal_text === '') {
                    $this->stream_buffer_data = '';
                    $this->stream_event = null;
                    return false;
                }
                $this->stream_first_text_sent = true;
                $this->stream_text_emitted_since_tool = true;

                $this->stream_response->result->output[0]->content[0]->text .= $normal_text;
                $itemId = (string) ($parsed['item_id'] ?? '');
                $part = (int) ($parsed['content_index'] ?? 0);
                $this->stream_text_blocks[$itemId]['ids'][$part] ??=
                    'text-' . ($itemId !== '' ? $itemId : bin2hex(random_bytes(8))) . '-' . $part;
                $id = $this->stream_text_blocks[$itemId]['ids'][$part];
                if (!array_key_exists($id, $this->stream_text_phases)) {
                    $this->setStreamTextPhase($id, $this->stream_text_blocks[$itemId]['phase'] ?? null);
                }
                $this->emitTextDelta($normal_text, $id);
                $this->stream_running = false;
            }
        }
        return true;
    }

    /**
     * Keep the final provider output and usage in the same response.
     */
    private function finishResponseEvent(mixed $parsed): void
    {
        if (isset($parsed['response']['usage'])) {
            $this->stream_response->result->usage->input_tokens += $parsed['response']['usage']['input_tokens'] ?? null;
            $this->stream_response->result->usage->input_tokens_details =
                (object) ($parsed['response']['usage']['input_tokens_details'] ?? []);
            $this->stream_response->result->usage->output_tokens +=
                $parsed['response']['usage']['output_tokens'] ?? null;
        }

        if (isset($parsed['type']) && $parsed['type'] === 'response.completed') {
            $this->stream_response->result->id = $parsed['response']['id'] ?? null;
            // carry over full output items (incl. function_call) for the tool loop
            if (isset($parsed['response']['output']) && is_array($parsed['response']['output'])) {
                foreach ($parsed['response']['output'] as $item) {
                    foreach ($this->stream_text_blocks[(string) ($item['id'] ?? '')]['ids'] ?? [] as $id) {
                        $this->setStreamTextPhase($id, $item['phase'] ?? null);
                    }
                }
                $this->stream_response->result->output = json_decode(json_encode($parsed['response']['output']));
            }
            // finally sleep to ensure all chunks arrive
            sleep(2);
            echo "data: [DONE]\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
            $this->stream_running = false;
        }

        if (isset($parsed['type']) && $parsed['type'] === 'response.failed') {
            $this->stream_response->result->error = (object) [
                'message' => isset($parsed['response']['error'])
                    ? self::extractErrorMessage($parsed['response']['error'])
                    : 'unknown error'
            ];
            echo "data: [DONE]\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
            $this->stream_running = false;
        }
    }

    /**
     * Associate each text part with its response item and phase.
     */
    private function handleResponseEvent(): void
    {
        $parsed = json_decode($this->stream_buffer_data, associative: true);
        $this->stream_running = true;

        if (
            isset($parsed['type']) &&
            $parsed['type'] === 'response.output_item.added' &&
            isset($parsed['item']['type']) &&
            $parsed['item']['type'] === 'message'
        ) {
            $this->stream_first_text_sent = false;
            $this->stream_text_id = null;
            $this->stream_text_blocks[(string) ($parsed['item']['id'] ?? '')] = [
                'phase' => $parsed['item']['phase'] ?? null,
                'ids' => []
            ];
        }
        if (($parsed['type'] ?? '') === 'response.output_item.done' && ($parsed['item']['type'] ?? '') === 'message') {
            foreach ($this->stream_text_blocks[(string) ($parsed['item']['id'] ?? '')]['ids'] ?? [] as $id) {
                $this->setStreamTextPhase($id, $parsed['item']['phase'] ?? null);
            }
        }

        // response.reasoning_summary_text.delta = OpenAI o3 condensed reasoning
        // response.reasoning_text.delta = LM Studio native reasoning (e.g. Qwen3.5)
        if (
            isset($parsed['type']) &&
            ($parsed['type'] === 'response.reasoning_summary_text.delta' ||
                $parsed['type'] === 'response.reasoning_text.delta')
        ) {
            if (isset($parsed['delta']) && $parsed['delta'] !== '') {
                $this->emitReasoningDelta($parsed['delta']);
                $this->stream_running = false;
            }
        }

        if (!$this->appendResponseDelta($parsed)) {
            return;
        }

        $this->finishResponseEvent($parsed);

        // send SSE keepalive comment for non-text events (tool calls, MCP results, etc.)
        // to prevent client/infrastructure timeout during long-running agentic runs
        if ($this->stream_running) {
            echo ": keepalive\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
    }

    /**
     * Preserve output items even when deltas span several chunks.
     */
    private function initializeResponseStream(): void
    {
        // mimic non stream result
        $this->stream_response = (object) [
            'result' => (object) [
                'id' => null,
                'output' => [
                    (object) [
                        'type' => 'message',
                        'content' => [
                            (object) [
                                'type' => 'output_text',
                                'text' => ''
                            ]
                        ]
                    ]
                ],
                'usage' => (object) [
                    'input_tokens' => 0,
                    'cache_creation_input_tokens' => 0,
                    'cache_read_input_tokens' => 0,
                    'output_tokens' => 0
                ]
            ]
        ];

        $this->stream_callback = function ($chunk) {
            // libcurl aborts once the write callback reports a length other
            // than the one it handed in
            if ($this->shouldAbort()) {
                $this->aborted = true;
                return 0;
            }
            /*
        echo $chunk;
        return strlen($chunk);
        */

            $this->log($chunk, 'chunk');
            $this->stream_buffer_in .= $chunk;

            // check if chunk is full json
            if (json_decode($chunk, associative: true) !== null) {
                $parsed = json_decode($chunk, associative: true);
                if (isset($parsed['error']['message'])) {
                    $this->stream_response->result->error = (object) [
                        'message' => self::extractErrorMessage($parsed['error'])
                    ];
                }
            }

            // parse line by line
            if (str_contains($this->stream_buffer_in, "\n")) {
                while (($pos = strpos($this->stream_buffer_in, needle: "\n")) !== false) {
                    $line = rtrim(substr($this->stream_buffer_in, offset: 0, length: $pos), characters: "\r");
                    $this->stream_buffer_in = substr($this->stream_buffer_in, $pos + 1);

                    if (str_starts_with($line, 'event: ')) {
                        $this->stream_event = substr($line, offset: 7);
                        continue;
                    }

                    if (str_starts_with($line, 'data: ')) {
                        $dataLine = substr($line, offset: 6);
                        $this->stream_buffer_data =
                            $this->stream_buffer_data === '' ? $dataLine : $this->stream_buffer_data . "\n" . $dataLine;
                        continue;
                    }

                    if ($line === '' && $this->stream_event !== null && $this->stream_buffer_data !== '') {
                        $this->handleResponseEvent();
                    }

                    if ($line === '') {
                        $this->stream_event = null;
                        $this->stream_buffer_data = '';
                        continue;
                    }
                }
            }

            return strlen($chunk);
        };
    }

    /**
     * Accumulate partial function arguments by the native tool index.
     */
    private function appendToolCallDelta(array $delta): void
    {
        $this->stream_text_id = null;
        foreach ($delta['tool_calls'] as $tc_delta) {
            $idx = $tc_delta['index'] ?? 0;
            $tool_calls = &$this->stream_response->result->choices[0]->message->tool_calls;
            while (count($tool_calls) <= $idx) {
                $tool_calls[] = [
                    'id' => '',
                    'type' => 'function',
                    'function' => ['name' => '', 'arguments' => '']
                ];
            }
            if (isset($tc_delta['id'])) {
                $tool_calls[$idx]['id'] .= $tc_delta['id'];
            }
            if (isset($tc_delta['function']['name'])) {
                $tool_calls[$idx]['function']['name'] .= $tc_delta['function']['name'];
            }
            if (isset($tc_delta['function']['arguments'])) {
                $tool_calls[$idx]['function']['arguments'] .= $tc_delta['function']['arguments'];
            }
        }
        echo ": keepalive\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    /**
     * Keep tool XML in the reasoning buffer but out of the visible text.
     */
    private function appendChatDelta(array $delta): void
    {
        // handle reasoning delta (OpenRouter sends reasoning as separate field)
        $reasoning = $delta['reasoning'] ?? ($delta['reasoning_content'] ?? null);
        if ($reasoning !== null && $reasoning !== '') {
            // always keep full reasoning (including tool_call XML) in buffer
            // for the reasoning_buffer parser to extract tool calls from
            $this->stream_reasoning_buffer .= $reasoning;
            // strip tool_call XML from what's streamed to the user, but keep
            // legitimate whitespace (newlines between paragraphs, etc.)
            $reasoning_visible = $this->stripToolCallBlocks($reasoning);
            if ($reasoning_visible !== '') {
                $this->stream_running = true;
                $this->emitReasoningDelta($reasoning_visible);
            }
        }

        $raw = $delta['content'] ?? null;
        if ($raw === null || $raw === '') {
            return;
        }

        [$normal_text, $reasoning_text] = $this->splitThinkingDelta($raw);

        // keep full reasoning_text in buffer for the parser to extract tool calls from
        if ($reasoning_text !== '') {
            $this->stream_reasoning_buffer .= $reasoning_text;
        }

        // strip tool_call XML from user-visible reasoning stream
        $reasoning_visible = $reasoning_text !== '' ? $this->stripToolCallBlocks($reasoning_text) : '';
        if ($reasoning_visible !== '') {
            $this->emitReasoningDelta($reasoning_visible);
        }

        if ($normal_text !== '') {
            // also buffer content for tool call extraction (qwen3 may emit
            // tool_call XML directly in content, not just reasoning)
            $this->stream_reasoning_buffer .= $normal_text;
            // strip tool_call XML from user-visible content
            $normal_text = $this->stripToolCallBlocks($normal_text);
        }

        if ($normal_text !== '') {
            $existing_text = $this->stream_response->result->choices[0]->message->content;
            $normal_text = $this->normalizeStreamTextDelta(
                $normal_text,
                $existing_text,
                !$this->stream_first_text_sent
            );
        }

        if ($normal_text === '') {
            return;
        }

        $this->stream_first_text_sent = true;
        $this->stream_text_emitted_since_tool = true;
        $this->stream_response->result->choices[0]->message->content .= $normal_text;
        $this->stream_running = true;

        $this->emitTextDelta($normal_text);
    }

    /**
     * Consume a single data line including completion and error markers.
     */
    private function handleChatData(string $dataLine): void
    {
        if ($dataLine === '[DONE]') {
            sleep(2);
            echo "data: [DONE]\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
            return;
        }

        $parsed = json_decode($dataLine, associative: true);
        if ($parsed === null) {
            return;
        }

        if (isset($parsed['error'])) {
            $this->stream_response->result->error = (object) [
                'message' => self::extractErrorMessage($parsed['error'])
            ];
            return;
        }

        if (isset($parsed['usage'])) {
            $this->stream_response->result->usage->prompt_tokens += $parsed['usage']['prompt_tokens'] ?? 0;
            $this->stream_response->result->usage->prompt_tokens_details =
                (object) ($parsed['usage']['prompt_tokens_details'] ?? []);
            $this->stream_response->result->usage->completion_tokens += $parsed['usage']['completion_tokens'] ?? 0;
        }

        // capture finish_reason
        if (isset($parsed['choices'][0]['finish_reason']) && $parsed['choices'][0]['finish_reason'] !== null) {
            $this->stream_response->result->choices[0]->finish_reason = $parsed['choices'][0]['finish_reason'];
        }

        if (!isset($parsed['choices'][0]['delta'])) {
            return;
        }

        $delta = $parsed['choices'][0]['delta'];

        // tool_calls delta
        if (isset($delta['tool_calls'])) {
            $this->appendToolCallDelta($delta);

            return;
        }

        $this->appendChatDelta($delta);
    }

    /**
     * Accumulate choices independently of the Responses API event format.
     */
    private function initializeChatStream(): void
    {
        // mimic non-stream result (chat completions format)
        $this->stream_response = (object) [
            'result' => (object) [
                'choices' => [
                    (object) [
                        'finish_reason' => null,
                        'message' => (object) [
                            'role' => 'assistant',
                            'content' => '',
                            'tool_calls' => []
                        ]
                    ]
                ],
                'usage' => (object) [
                    'prompt_tokens' => 0,
                    'completion_tokens' => 0
                ]
            ]
        ];

        $this->stream_reasoning_buffer = '';
        $this->resetToolCallStripState();

        $this->stream_callback = function ($chunk) {
            // libcurl aborts once the write callback reports a length other
            // than the one it handed in
            if ($this->shouldAbort()) {
                $this->aborted = true;
                return 0;
            }
            $this->log($chunk, 'chunk');
            $this->stream_buffer_in .= $chunk;

            // check if chunk is full json (error)
            if (json_decode($chunk, associative: true) !== null) {
                $parsed = json_decode($chunk, associative: true);
                if (isset($parsed['error']['message'])) {
                    $this->stream_response->result->error = (object) [
                        'message' => self::extractErrorMessage($parsed['error'])
                    ];
                }
            }

            if (str_contains($this->stream_buffer_in, "\n")) {
                while (($pos = strpos($this->stream_buffer_in, needle: "\n")) !== false) {
                    $line = rtrim(substr($this->stream_buffer_in, offset: 0, length: $pos), characters: "\r");
                    $this->stream_buffer_in = substr($this->stream_buffer_in, $pos + 1);

                    $this->detectWhitespaceEndlessLoop();

                    if (!str_starts_with($line, 'data: ')) {
                        continue;
                    }

                    $dataLine = substr($line, offset: 6);

                    $this->handleChatData($dataLine);
                }
            }

            return strlen($chunk);
        };
    }

    /**
     * Keep thought parts separate from visible content and tool calls.
     */
    private function appendGoogleParts(mixed $parsed): void
    {
        // text delta
        if (isset($parsed['candidates'][0]['content']['parts'])) {
            foreach ($parsed['candidates'][0]['content']['parts'] as $part) {
                if (isset($part['text']) && ($part['thought'] ?? false)) {
                    // thinking/reasoning — send as separate event, don't accumulate
                    $this->stream_running = true;
                    $this->emitReasoningDelta($part['text']);
                }
                if (isset($part['text']) && !($part['thought'] ?? false)) {
                    $text = $part['text'];
                    // accumulate (raw, before normalization)
                    $parts = &$this->stream_response->result->candidates[0]->content->parts;
                    if ($parts === [] || !isset(end($parts)->text)) {
                        $parts[] = (object) ['text' => ''];
                    }
                    $parts[count($parts) - 1]->text .= $text;
                    // normalize
                    $existing_text = $parts[count($parts) - 1]->text;
                    $text = $this->normalizeStreamTextDelta(
                        $text,
                        substr($existing_text, offset: 0, length: -strlen($text)),
                        !$this->stream_first_text_sent
                    );
                    if ($text === '') {
                        continue;
                    }
                    $this->stream_first_text_sent = true;
                    $this->stream_text_emitted_since_tool = true;
                    // echo SSE
                    $this->stream_running = true;
                    $this->emitTextDelta($text);
                }

                if (isset($part['functionCall'])) {
                    $this->stream_text_id = null;
                    $parts = &$this->stream_response->result->candidates[0]->content->parts;
                    $fc = $part['functionCall'];
                    // ensure args is always an object (empty args would serialize as [] otherwise)
                    if (!isset($fc['args']) || (is_array($fc['args']) && ($fc['args'] ?? []) === [])) {
                        $fc['args'] = new \stdClass();
                    }
                    $partObj = ['functionCall' => (object) $fc];
                    if (isset($part['thoughtSignature'])) {
                        $partObj['thoughtSignature'] = $part['thoughtSignature'];
                    }
                    $parts[] = (object) $partObj;
                    if ($this->stream_running) {
                        echo ": keepalive\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }
                }
            }
        }
    }

    /**
     * Retain candidate usage and finish reasons in the non-streaming shape.
     */
    private function initializeGoogleStream(): void
    {
        // mimic non stream result
        $this->stream_response = (object) [
            'result' => (object) [
                'candidates' => [
                    (object) [
                        'content' => (object) [
                            'parts' => []
                        ]
                    ]
                ],
                'usageMetadata' => (object) [
                    'promptTokenCount' => 0,
                    'candidatesTokenCount' => 0
                ]
            ]
        ];

        $this->stream_callback = function ($chunk) {
            // libcurl aborts once the write callback reports a length other
            // than the one it handed in
            if ($this->shouldAbort()) {
                $this->aborted = true;
                return 0;
            }
            $this->log($chunk, 'chunk');
            $this->stream_buffer_in .= $chunk;

            $parsedChunk = json_decode(trim($chunk), associative: true);
            if (is_array($parsedChunk) && isset($parsedChunk['error'])) {
                $this->stream_response->result->error = (object) [
                    'message' => self::extractErrorMessage($parsedChunk['error'])
                ];
                return strlen($chunk);
            }

            while (($pos = strpos($this->stream_buffer_in, needle: "\n")) !== false) {
                $line = rtrim(substr($this->stream_buffer_in, offset: 0, length: $pos), characters: "\r");
                $this->stream_buffer_in = substr($this->stream_buffer_in, $pos + 1);

                if (str_starts_with($line, 'data: ')) {
                    $dataLine = substr($line, offset: 6);
                    if ($dataLine === '') {
                        continue;
                    }
                    $parsed = json_decode($dataLine, associative: true);
                    if ($parsed === null) {
                        continue;
                    }

                    // error
                    if (isset($parsed['error'])) {
                        $this->stream_response->result->error = (object) [
                            'message' => self::extractErrorMessage($parsed['error'])
                        ];
                        continue;
                    }

                    $this->appendGoogleParts($parsed);

                    // usage / finish
                    if (isset($parsed['usageMetadata'])) {
                        if (isset($parsed['usageMetadata']['cachedContentTokenCount'])) {
                            $this->stream_response->result->usageMetadata->cachedContentTokenCount =
                                $parsed['usageMetadata']['cachedContentTokenCount'];
                        }
                        if (isset($parsed['usageMetadata']['promptTokenCount'])) {
                            $this->stream_response->result->usageMetadata->promptTokenCount =
                                $parsed['usageMetadata']['promptTokenCount'];
                        }
                        if (isset($parsed['usageMetadata']['candidatesTokenCount'])) {
                            $this->stream_response->result->usageMetadata->candidatesTokenCount =
                                $parsed['usageMetadata']['candidatesTokenCount'];
                        }
                    }
                    if (isset($parsed['candidates'][0]['finishReason'])) {
                        sleep(2);
                        echo "data: [DONE]\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                        $this->stream_running = false;
                    }
                }
            }

            return strlen($chunk);
        };
    }

    /**
     * Whether the caller asked for the running request to stop.
     *
     * Polled between chunks, so it must stay cheap — a file check or a flag,
     * never a database round trip. A callback that throws is treated as "keep
     * going": an unreachable cancel signal must not kill a healthy request.
     */
    /**
     * Install or clear the probe that stops a running request.
     */
    public function setAbortCallback(?callable $abort_callback): static
    {
        $this->abort_callback = $abort_callback !== null ? \Closure::fromCallable($abort_callback) : null;
        return $this;
    }

    /**
     * Register a source of follow-up input for a turn that is already running.
     *
     * The input callback may return a legacy string or an identified message.
     * @param (callable(): (string|array{id: string, text: string}|null))|null $input_callback
     * @param (callable(string, 'accepted'|'not_accepted'|'unconfirmed'): void)|null $receipt_callback
     */
    public function setInputCallback(?callable $input_callback, ?callable $receipt_callback = null): static
    {
        $this->input_callback = $input_callback !== null ? \Closure::fromCallable($input_callback) : null;
        $this->steering_receipt_callback =
            $receipt_callback !== null ? \Closure::fromCallable($receipt_callback) : null;
        return $this;
    }

    protected function pendingInput(): string|array|null
    {
        if (!($this->input_callback instanceof \Closure)) {
            return null;
        }
        try {
            $message = ($this->input_callback)();
        } catch (\Throwable) {
            return null;
        }
        if (
            is_array($message) &&
            is_string($message['id'] ?? null) &&
            $message['id'] !== '' &&
            is_string($message['text'] ?? null) &&
            trim($message['text']) !== ''
        ) {
            return $message;
        }
        return is_string($message) && trim($message) !== '' ? $message : null;
    }

    protected function shouldAbort(): bool
    {
        if (!($this->abort_callback instanceof \Closure)) {
            return false;
        }
        try {
            return ($this->abort_callback)() === true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Emit a typed SSE payload without flattening its fields into display text.
     */
    protected function emitReasoningEvent(array $event): void
    {
        $this->emitStreamEvent($event, 'reasoning');
    }

    /**
     * Order all display events without changing the legacy SSE event names.
     */
    protected function emitStreamEvent(array $event, ?string $name = null): void
    {
        if ($this->stream !== true) {
            return;
        }
        $event['seq'] = ++$this->stream_event_sequence;
        if ($name !== null) {
            echo 'event: ' . $name . "\n";
        }
        echo 'data: ' .
            json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) .
            "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    /**
     * Keep assistant text typed while retaining the existing text delta field.
     */
    protected function emitTextDelta(string $delta, ?string $id = null): void
    {
        if ($delta === '' || $this->stream !== true) {
            return;
        }
        $this->stream_text_id = $id ?? ($this->stream_text_id ?? 'text-' . bin2hex(random_bytes(8)));
        $id = $this->stream_text_id;
        $this->stream_text_phases[$id] ??= null;
        $this->stream_reasoning_id = null;
        $this->emitStreamEvent([
            'type' => 'text.delta',
            'id' => $id,
            'delta' => $delta,
            'phase' => $this->stream_text_phases[$id],
            'choices' => [['delta' => ['content' => $delta]]]
        ]);
    }

    /**
     * Preserve explicit provider phases, including metadata arriving after text.
     */
    protected function setStreamTextPhase(string $id, ?string $phase): void
    {
        if (!in_array($phase, ['commentary', 'final_answer'], strict: true)) {
            return;
        }
        $known = array_key_exists($id, $this->stream_text_phases);
        $previous = $this->stream_text_phases[$id] ?? null;
        $this->stream_text_phases[$id] = $phase;
        if ($known && $previous !== $phase) {
            $this->emitStreamEvent(['type' => 'text.phase', 'id' => $id, 'phase' => $phase]);
        }
    }

    /**
     * Append native reasoning to the current text block as soon as it arrives.
     */
    protected function emitReasoningDelta(string $delta): void
    {
        if ($delta === '') {
            return;
        }
        $this->stream_reasoning_id ??= 'reasoning-' . bin2hex(random_bytes(8));
        $this->stream_text_id = null;
        $this->emitReasoningEvent(['type' => 'reasoning.delta', 'id' => $this->stream_reasoning_id, 'delta' => $delta]);
    }

    /**
     * Redact display payloads recursively without changing their JSON structure.
     */
    protected function sanitizeStreamValue(mixed $value, int &$budget = 6000): mixed
    {
        if (is_array($value) || is_object($value)) {
            $object = is_object($value);
            $values = [];
            foreach ((array) $value as $key => $item) {
                $budget -= mb_strlen((string) $key) + 8;
                if ($budget <= 0) {
                    $values[$key] = '[remaining entries omitted]';
                    break;
                }
                if (
                    preg_match(
                        '/^(?:authorization|authorization_token|access_token|refresh_token|id_token|client_secret|token|secret|password|passwd|passphrase|api[_-]?key|private[_-]?key|access[_-]?key|cookie)$/i',
                        (string) $key
                    ) === 1
                ) {
                    $values[$key] = '***';
                    continue;
                }
                if (
                    in_array($key, ['data', 'content_base64'], strict: true) &&
                    is_string($item) &&
                    preg_match('/^[A-Za-z0-9+\\/=\\-_]{256,}$/D', $item) === 1
                ) {
                    $values[$key] = '[binary data omitted]';
                    continue;
                }
                $values[$key] = $this->sanitizeStreamValue($item, $budget);
            }
            return $object ? (object) $values : $values;
        }
        if (!is_string($value)) {
            return $value;
        }
        foreach ($this->mcp_servers ?? [] as $mcpServer) {
            $token = $mcpServer['authorization_token'] ?? null;
            if (is_string($token) && $token !== '') {
                $value = str_replace($token, replace: '***', subject: $value);
            }
        }
        $value =
            preg_replace(
                '/(?i)(authorization\s*[:=]\s*bearer\s+)[^\s,\'"}]+/',
                replacement: '$1***',
                subject: $value
            ) ?? $value;
        $value =
            preg_replace(
                '/(?i)("?(?:access_token|refresh_token|id_token|client_secret|token|secret|password|passwd|passphrase|api[_-]?key|private[_-]?key|access[_-]?key|cookie)"?\s*[:=]\s*)(?:"[^"]*"|\'[^\']*\'|[^\s,;}]+)/',
                replacement: '$1***',
                subject: $value
            ) ?? $value;
        $value =
            preg_replace(
                '/(?i)(\bAIHELPER_MCP_TOKEN_[A-Z0-9_]+\s*=\s*)(?:"(?:\\.|[^"])*"|\'(?:\\.|[^\'])*\'|[^\s,;]+)/',
                replacement: '$1***',
                subject: $value
            ) ?? $value;
        $value =
            preg_replace(
                '/("data"\s*:\s*")[A-Za-z0-9+\/=\-_]{256,}"/',
                replacement: '$1[binary data omitted]"',
                subject: $value
            ) ?? $value;
        $value =
            preg_replace(
                '/data:[A-Za-z0-9.+-]+\/[A-Za-z0-9.+-]+(?:;[^,\s]*)?;base64,[A-Za-z0-9+\/=\-_]+/i',
                replacement: '[binary data omitted]',
                subject: $value
            ) ?? $value;
        $value = trim(str_replace(["\r\n", "\r"], replace: "\n", subject: $value));
        $length = mb_strlen($value);
        if ($length > $budget) {
            $retained = max(0, $budget - 1000);
            $head = (int) floor($retained * 0.8);
            $tail = $retained - $head;
            $omitted = $length - $retained;
            $value =
                mb_substr($value, start: 0, length: $head) .
                "\n… " .
                $omitted .
                " characters omitted …\n" .
                ($tail > 0 ? mb_substr($value, -$tail) : '');
        }
        $budget -= $length;
        return $value;
    }

    /**
     * Upsert one activity by identity; only identical snapshots are suppressed.
     */
    protected function emitTranscript(
        ?string $id,
        string $label,
        string $status,
        mixed $detail = null,
        bool $capturesContent = true,
        string $kind = 'tool'
    ): string {
        $id = trim((string) $id);
        if ($id === '') {
            $id = 'activity-' . bin2hex(random_bytes(8));
        }
        $label = trim($label) !== '' ? trim($label) : $this->transcript_labels[$id] ?? 'Activity';
        $this->transcript_labels[$id] = $label;
        if ($this->stream !== true) {
            return $id;
        }
        $event = [
            'type' => 'activity.upsert',
            'id' => $id,
            'kind' => $kind,
            'label' => $this->sanitizeStreamValue($label),
            'status' => $status,
            'detail' => $this->sanitizeStreamValue($detail),
            'captures_content' => $capturesContent
        ];
        $fingerprint = hash('sha256', json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE));
        if (($this->transcript_states[$id] ?? null) === $fingerprint) {
            return $id;
        }
        $this->transcript_states[$id] = $fingerprint;
        $this->stream_reasoning_id = null;
        $this->stream_text_id = null;
        $this->emitReasoningEvent($event);
        return $id;
    }

    /**
     * Turn a technical tool invocation into the same concise wording used by coding CLIs.
     */
    protected function toolTranscriptLabel(string $name, mixed $input = null): string
    {
        $label = preg_replace('/^mcp__/', replacement: '', subject: trim($name));
        $label = preg_replace('/__+/', replacement: ' · ', subject: (string) $label);
        $label = preg_replace('/_+/', replacement: ' ', subject: (string) $label);
        $label = ucfirst(trim((string) $label)) ?: 'Tool';
        $input = is_object($input) ? (array) $input : $input;
        $input = is_array($input) ? $input : [];
        $normalizedName = strtolower(trim($name));
        $command = trim((string) ($input['command'] ?? ''));
        if ($command !== '' && preg_match('/(?:^|__|_)(?:bash|shell)$/', $normalizedName) === 1) {
            return 'Ran ' . $command;
        }
        $path = trim((string) ($input['file_path'] ?? ($input['path'] ?? '')));
        if ($path !== '' && preg_match('/(?:^|__|_)(?:read|read_file)$/', $normalizedName) === 1) {
            return 'Read ' . $path;
        }
        $query = trim((string) ($input['query'] ?? ($input['pattern'] ?? '')));
        if ($query !== '' && preg_match('/(?:search|grep|glob)/', $normalizedName) === 1) {
            return 'Searched ' . $query;
        }
        return 'Used ' . $label;
    }
}

class ai_openai extends aihelper
{
    public ?string $provider = 'OpenAI';

    public ?string $title = 'OpenAI';

    public ?string $name = 'openai';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 260"><path d="M239.184 106.203a64.72 64.72 0 0 0-5.576-53.103C219.452 28.459 191 15.784 163.213 21.74A65.586 65.586 0 0 0 52.096 45.22a64.72 64.72 0 0 0-43.23 31.36c-14.31 24.602-11.061 55.634 8.033 76.74a64.67 64.67 0 0 0 5.525 53.102c14.174 24.65 42.644 37.324 70.446 31.36a64.72 64.72 0 0 0 48.754 21.744c28.481.025 53.714-18.361 62.414-45.481a64.77 64.77 0 0 0 43.229-31.36c14.137-24.558 10.875-55.423-8.083-76.483m-97.56 136.338a48.4 48.4 0 0 1-31.105-11.255l1.535-.87l51.67-29.825a8.6 8.6 0 0 0 4.247-7.367v-72.85l21.845 12.636c.218.111.37.32.409.563v60.367c-.056 26.818-21.783 48.545-48.601 48.601M37.158 197.93a48.35 48.35 0 0 1-5.781-32.589l1.534.921l51.722 29.826a8.34 8.34 0 0 0 8.441 0l63.181-36.425v25.221a.87.87 0 0 1-.358.665l-52.335 30.184c-23.257 13.398-52.97 5.431-66.404-17.803M23.549 85.38a48.5 48.5 0 0 1 25.58-21.333v61.39a8.29 8.29 0 0 0 4.195 7.316l62.874 36.272l-21.845 12.636a.82.82 0 0 1-.767 0L41.353 151.53c-23.211-13.454-31.171-43.144-17.804-66.405zm179.466 41.695l-63.08-36.63L161.73 77.86a.82.82 0 0 1 .768 0l52.233 30.184a48.6 48.6 0 0 1-7.316 87.635v-61.391a8.54 8.54 0 0 0-4.4-7.213m21.742-32.69l-1.535-.922l-51.619-30.081a8.39 8.39 0 0 0-8.492 0L99.98 99.808V74.587a.72.72 0 0 1 .307-.665l52.233-30.133a48.652 48.652 0 0 1 72.236 50.391zM88.061 139.097l-21.845-12.585a.87.87 0 0 1-.41-.614V65.685a48.652 48.652 0 0 1 79.757-37.346l-1.535.87l-51.67 29.825a8.6 8.6 0 0 0-4.246 7.367zm11.868-25.58L128.067 97.3l28.188 16.218v32.434l-28.086 16.218l-28.188-16.218z"/></svg>
    SVG;

    protected ?string $url = 'https://api.openai.com/v1';

    public ?bool $supports_mcp_remote = true;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        $result = $this->requestModelPage(rtrim($this->url, characters: '/') . '/models');
        foreach ($result->data ?? [] as $model) {
            $name = $model->id ?? null;
            if (
                !is_string($name) ||
                $name === '' ||
                preg_match(
                    '/embed|moderation|realtime|deep-research|search-api|^gpt-3\.5-turbo-instruct|^gpt-audio|^sora-|^(davinci|babbage)-/',
                    $name
                )
            ) {
                continue;
            }
            $row = ['name' => $name] + $this->providerModelMetadata($model) + $this->openAiReleaseMetadata($name);
            $media = match (true) {
                str_starts_with($name, 'gpt-image'), str_starts_with($name, 'dall-e-') => 'supports_text_to_image',
                str_contains($name, 'tts') => 'supports_text_to_audio',
                str_contains($name, 'transcribe'), str_starts_with($name, 'whisper-') => 'supports_audio_to_text',
                default => null
            };
            if ($media !== null) {
                $row[$media] = true;
                $row['supports_tools'] = false;
            }
            $models[] = $row;
        }
        return $models;
    }

    protected function bringPromptInFormat(string $prompt, mixed $files = null): array
    {
        $content = [];

        // add text content
        $content[] = [
            'type' => 'input_text',
            'text' => $prompt
        ];

        // add files
        if (__::x($files ?? null)) {
            if (!is_array($files)) {
                $files = [$files];
            }
            foreach ($files as $files__value) {
                if (!file_exists($files__value)) {
                    continue;
                }
                $mime = mime_content_type($files__value);
                $b64 = base64_encode(file_get_contents($files__value));

                $content[] = match (true) {
                    stripos($mime, needle: 'pdf') !== false || $mime === 'application/pdf' => [
                        'type' => 'input_file',
                        'filename' => 'attachment.pdf',
                        'file_data' => 'data:' . $mime . ';base64,' . $b64
                    ],
                    str_starts_with($mime, 'image/') => [
                        'type' => 'input_image',
                        'image_url' => 'data:' . $mime . ';base64,' . $b64
                    ],
                    default => [
                        'type' => 'input_file',
                        'filename' => 'attachment.bin',
                        'file_data' => 'data:' . $mime . ';base64,' . $b64
                    ]
                };
            }
        }

        return [
            'role' => 'user',
            'content' => $content
        ];
    }

    protected function addResponseToSession(mixed $response): void
    {
        if (__::x($response ?? null) && __::x($response->result ?? null) && __::x($response?->result->output ?? null)) {
            foreach ($response->result->output as $output__value) {
                if (!__::x($output__value->type ?? null)) {
                    continue;
                }

                if ($output__value->type === 'message' && __::x($output__value->content ?? null)) {
                    $content = $output__value->content;

                    // Strip <think>...</think> blocks before storing in history
                    // for single-turn reasoning models (e.g. QwQ). Skip the
                    // strip for the Qwen thinking lineage (3.5+ and 4+) which
                    // is trained to consume prior-turn traces for agentic
                    // multi-step workflows.
                    $_qwen_preserve =
                        preg_match('/qwen(\d+)\.(\d+)/', strtolower($this->model ?? ''), $_qm) === 1 &&
                        ((int) $_qm[1] >= 4 || ((int) $_qm[1] === 3 && (int) $_qm[2] >= 5));
                    if (!$_qwen_preserve) {
                        foreach ($content as $content_item) {
                            if (is_object($content_item) && isset($content_item->text)) {
                                $content_item->text = $this->stripThinkingBlocks($content_item->text);
                            }
                        }
                    }

                    $content = $this->truncateMcpToolResultContent($content);

                    self::$sessions[$this->session_id][] = [
                        'role' => 'assistant',
                        'content' => $content
                    ];
                    continue;
                }

                if (
                    !in_array($output__value->type, ['mcp_call', 'mcp_list_tools'], strict: true) &&
                    // reasoning must be kept for local tool loop (GPT-5 requires it alongside function_call),
                    // but excluded for remote because the API requires it to be followed by a message item —
                    // if that message is missing or empty, storing reasoning alone causes an API error
                    ($output__value->type !== 'reasoning' || $this->mcp_servers_call_type === 'local')
                ) {
                    self::$sessions[$this->session_id][] = json_decode(json_encode($output__value), associative: true);
                }
            }
        }
    }

    protected function askThis(
        ?string $prompt = null,
        mixed $files = null,
        bool $add_prompt_to_session = true,
        ?string $prev_output_text = null,
        float $prev_costs = 0.0,
        int $length_continuation_count = 0
    ): array {
        $return = ['response' => null, 'success' => false, 'costs' => $prev_costs];

        if (__::nx($this->model) || __::nx($this->session_id) || ($add_prompt_to_session && __::nx($prompt))) {
            $return['response'] = 'data missing.';
            return $return;
        }

        if ($add_prompt_to_session) {
            $this->appendPromptToSession($prompt, $files);
        }

        $args = $this->responseArguments();

        if (method_exists($this, 'modifyArgs')) {
            $args = $this->modifyArgs($args);
        }
        $this->log((int) round(strlen(json_encode($args)) / 3.5), 'ask with input token length');
        $this->log($args, 'ask');
        $response = $this->makeApiCall($args);
        if ($this->stream === true) {
            $response = $this->stream_response;
        }
        $this->log($response->result ?? null, 'response');
        $this->addCosts($response, $return);

        $output_text = $this->responseText($response, $prev_output_text);

        // handle function_call output for local tool loop:
        // responses api returns function_call items without text — treat as success so the tool loop can take over
        if (
            $this->mcp_servers_call_type === 'local' &&
            __::nx($output_text ?? null) &&
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->output ?? null)
        ) {
            $has_function_calls = false;
            foreach ($response->result->output as $output__value) {
                if (isset($output__value->type) && $output__value->type === 'function_call') {
                    $has_function_calls = true;
                    break;
                }
            }
            if ($has_function_calls) {
                $this->addResponseToSession($response);
                $return['response'] = '';
                $return['success'] = true;
                return $return;
            }
        }

        if (__::nx($output_text ?? null)) {
            $this->log($response, 'failed');
            $error_msg = $this->extractErrorMessage($response);
            $return['response'] = $error_msg ?? 'No response from provider.';
            return $return;
        }

        // auto-continue when the model was cut off by the length limit
        $continued = $this->continueIfNotFinished(
            $response,
            $output_text,
            $return['costs'],
            $length_continuation_count
        );
        if ($continued !== null) {
            return $continued;
        }

        $return['response'] = $output_text;
        $return['success'] = true;

        $this->addResponseToSession($response);

        // parse json
        $return['response'] = $this->parseJson($return['response']);

        return $return;
    }

    /**
     * Select native or local MCP transport for the Responses API.
     */
    private function responseArguments(): array
    {
        $args = [
            'model' => $this->model,
            'input' => self::$sessions[$this->session_id]
        ];

        $args = $this->applyTemperatureParameter($args);

        if (($this->mcp_servers ?? []) !== []) {
            $args['tools'] = [];
            if ($this->mcp_servers_call_type === 'local') {
                $args['tools'] = $this->buildLocalToolsArgs('parameters', true);
            }
            if ($this->mcp_servers_call_type !== 'local') {
                foreach ($this->mcp_servers as $mcp__key => $mcp__value) {
                    if (!isset($mcp__value['type'])) {
                        $mcp__value['type'] = 'mcp';
                    }
                    if (!isset($mcp__value['require_approval'])) {
                        $mcp__value['require_approval'] = 'never';
                    }
                    if (isset($mcp__value['name']) && !isset($mcp__value['server_label'])) {
                        $mcp__value['server_label'] = $mcp__value['name'];
                        unset($mcp__value['name']);
                    }
                    if (isset($mcp__value['authorization_token']) && !isset($mcp__value['authorization'])) {
                        $mcp__value['authorization'] = $mcp__value['authorization_token'];
                        unset($mcp__value['authorization_token']);
                    }
                    // lmstudio needs this
                    if ($this->name === 'lmstudio') {
                        if (isset($mcp__value['authorization']) && !isset($mcp__value['headers'])) {
                            $mcp__value['headers'] = [
                                'Authorization' => 'Bearer ' . $mcp__value['authorization']
                            ];
                            unset($mcp__value['authorization']);
                        }
                    }
                    if (isset($mcp__value['url']) && !isset($mcp__value['server_url'])) {
                        $mcp__value['server_url'] = $mcp__value['url'];
                        unset($mcp__value['url']);
                    }
                    if (!isset($mcp__value['server_label'])) {
                        $mcp__value['server_label'] = 'mcp-server-' . ($mcp__key + 1);
                    }
                    // sanitize server_label to match pattern ^[A-Za-z][A-Za-z0-9_-]*$
                    $mcp__value['server_label'] = preg_replace(
                        '/[^A-Za-z0-9_-]/',
                        replacement: '_',
                        subject: $mcp__value['server_label']
                    );
                    if (isset($mcp__value['server_url'])) {
                        $mcp__value['server_url'] = rtrim($mcp__value['server_url'], characters: '/') . '/';
                    }
                    $args['tools'][] = $mcp__value;
                }
            }
        }

        if ($this->stream === true) {
            $args['stream'] = true;
        }

        return $args;
    }

    /**
     * Separate text blocks without losing a continued answer.
     */
    private function responseText(mixed $response, ?string $prev_output_text): string
    {
        $output_text = $prev_output_text !== null ? $prev_output_text : '';
        if (__::x($response ?? null) && __::x($response->result ?? null) && __::x($response?->result->output ?? null)) {
            foreach ($response->result->output as $output__value) {
                if (($output__value->type ?? null) !== 'message' || !__::x($output__value->content ?? null)) {
                    continue;
                }
                foreach ($output__value->content as $content__value) {
                    if (!__::x($content__value->text ?? null)) {
                        continue;
                    }
                    if (__::x($output_text ?? null)) {
                        $output_text .= PHP_EOL . PHP_EOL;
                    }
                    $output_text .= __::trim_whitespace($this->stripThinkingBlocks($content__value->text));
                }
            }
        }

        return $output_text;
    }

    protected function modifyArgs(?array $args): ?array
    {
        $configured_effort = $this->getEffortForRequest();
        if ($configured_effort !== null) {
            $args['reasoning'] = ['effort' => $configured_effort, 'summary' => 'detailed'];
            return $args;
        }
        $model_name = strtolower($this->model ?? '');
        $is_o_model = preg_match('/^(o1|o3|o4)(-|$)/', $model_name) === 1;
        $is_o1_pro = preg_match('/^o1-pro/', $model_name) === 1;
        if ($is_o_model && !$is_o1_pro) {
            // reasoning models always reason; enable_thinking=false maps to the
            // lowest effort ("minimal"), null/true keeps the default "medium".
            $effort = $this->enable_thinking === false ? 'minimal' : 'medium';
            $args['reasoning'] = ['effort' => $effort, 'summary' => 'detailed'];
            return $args;
        }

        unset($args['reasoning']);
        return $args;
    }

    protected function makeApiCall(?array $args = null): mixed
    {
        return __::curl(
            url: $this->url . '/responses',
            data: $args,
            method: 'POST',
            headers: [
                'Authorization' => 'Bearer ' . $this->api_key
            ],
            timeout: $this->timeout,
            stream_callback: $this->getStreamCallback()
        );
    }
}

class ai_anthropic extends aihelper
{
    public ?string $provider = 'Anthropic';

    public ?string $title = 'Anthropic';

    public ?string $name = 'anthropic';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M17.304 3.541h-3.672l6.696 16.918H24Zm-10.608 0L0 20.459h3.744l1.37-3.553h7.005l1.369 3.553h3.744L10.536 3.541Zm-.371 10.223L8.616 7.82l2.291 5.945Z"/></svg>
    SVG;

    protected ?string $url = 'https://api.anthropic.com/v1';

    public ?bool $supports_mcp_remote = true;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        $url = rtrim($this->url ?? 'https://api.anthropic.com/v1', characters: '/');
        if ($this->is_harness && !str_ends_with($url, '/v1')) {
            $url .= '/v1';
        }
        $headers = ['anthropic-version' => '2023-06-01', 'x-api-key' => $this->api_key];
        if ($this->is_harness) {
            $headers = ['anthropic-version' => '2023-06-01', 'Authorization' => 'Bearer ' . $this->api_key];
        }
        $page = '';
        do {
            $result = $this->requestModelPage($url . '/models?beta=true&limit=1000' . $page, $headers);
            if (!is_array($result->data ?? null)) {
                return [];
            }
            foreach ($result->data as $model) {
                if (!is_string($model->id ?? null) || $model->id === '' || str_contains($model->id, '-beta')) {
                    continue;
                }
                $models[] = ['name' => $model->id] + $this->providerModelMetadata($model);
            }
            $cursor = $result->last_id ?? null;
            if (($result->has_more ?? false) && (!$cursor || isset($seen[$cursor]))) {
                return [];
            }
            $seen[$cursor] = true;
            $page = '&after_id=' . rawurlencode((string) $cursor);
        } while ($result->has_more ?? false);
        return $models;
    }

    protected function bringPromptInFormat(string $prompt, mixed $files = null): array
    {
        $content = [];

        // add text content
        $content[] = [
            'type' => 'text',
            'text' => $prompt
        ];

        // add files
        if (__::x($files ?? null)) {
            if (!is_array($files)) {
                $files = [$files];
            }
            foreach ($files as $files__value) {
                if (!file_exists($files__value)) {
                    continue;
                }
                $mime = mime_content_type($files__value);
                $b64 = base64_encode(file_get_contents($files__value));
                $type = stripos($mime, needle: 'pdf') !== false || $mime === 'application/pdf' ? 'document' : 'image';

                $content[] = [
                    'type' => $type,
                    'source' => [
                        'type' => 'base64',
                        'media_type' => $mime,
                        'data' => $b64
                    ]
                ];
            }
        }

        return [
            'role' => 'user',
            'content' => $content
        ];
    }

    protected function addResponseToSession(mixed $response): void
    {
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->content ?? null)
        ) {
            $content = $response->result->content;

            // remove orphaned mcp_tool_use assistant messages from the session before appending the new one:
            // a previous mcp_tool_use block is orphaned when the new response being added is also an assistant message,
            // meaning the mcp server returned results and the old pending block is no longer needed standalone
            if ((self::$sessions[$this->session_id] ?? []) !== []) {
                $last = end(self::$sessions[$this->session_id]);
                $lastRole = $last['role'] ?? null;
                $lastContent = $last['content'] ?? null;
                if ($lastRole === 'assistant' && is_array($lastContent)) {
                    foreach ($lastContent as $block) {
                        $type = is_object($block) ? $block->type ?? null : $block['type'] ?? null;
                        if ($type === 'mcp_tool_use') {
                            $this->log(
                                'addResponseToSession: removed orphaned mcp_tool_use block before appending new response'
                            );
                            array_pop(self::$sessions[$this->session_id]);
                            break;
                        }
                    }
                }
            }

            // fix tool_use / mcp_tool_use blocks with empty array or string inputs: anthropic API requires .input to be a dict (JSON object) — empty PHP arrays serialize as "[]" which fails validation
            if (is_array($content)) {
                for ($i = 0; $i < count($content); $i++) {
                    if (
                        isset($content[$i]->type) &&
                        ($content[$i]->type === 'mcp_tool_use' || $content[$i]->type === 'tool_use') &&
                        isset($content[$i]->input)
                    ) {
                        if (is_array($content[$i]->input) && count($content[$i]->input) === 0) {
                            $content[$i]->input = new \stdClass();
                        }
                        if (is_string($content[$i]->input)) {
                            $decoded = json_decode($content[$i]->input);
                            if (is_object($decoded)) {
                                $content[$i]->input = $decoded;
                            }

                            if ($content[$i]->input === '' || $content[$i]->input === '[]') {
                                $content[$i]->input = new \stdClass();
                            }
                        }
                    }
                }
            }

            // truncate long mcp_tool_result content to avoid token limits
            $content = $this->truncateMcpToolResultContent($content);

            // remove trailing whitespace from last text content block to avoid API errors
            if (is_array($content) && count($content) > 0) {
                // find last text block (not last block overall)
                for ($i = count($content) - 1; $i >= 0; $i--) {
                    if (isset($content[$i]->type) && $content[$i]->type === 'text' && isset($content[$i]->text)) {
                        $content[$i]->text = rtrim($content[$i]->text);
                        break;
                    }
                }
            }

            self::$sessions[$this->session_id][] = [
                'role' => 'assistant',
                'content' => $content
            ];
        }
    }

    protected function askThis(
        ?string $prompt = null,
        mixed $files = null,
        bool $add_prompt_to_session = true,
        ?string $prev_output_text = null,
        float $prev_costs = 0.0,
        int $length_continuation_count = 0
    ): array {
        $return = ['response' => null, 'success' => false, 'costs' => $prev_costs];

        if (__::nx($this->model) || __::nx($this->session_id) || ($add_prompt_to_session && __::nx($prompt))) {
            $return['response'] = 'data missing.';
            return $return;
        }

        if ($add_prompt_to_session) {
            $this->appendPromptToSession($prompt, $files);
        }

        $args = $this->messageArguments();

        $this->log((int) round(strlen(json_encode($args)) / 3.5), 'ask with input token length');
        $this->log($args, 'ask');
        $response = $this->makeApiCall($args);
        if ($this->stream === true) {
            $response = $this->stream_response;
        }
        $this->log($response->result ?? null, 'response');
        $this->addCosts($response, $return);

        if (!$this->projectMessageMetadata($response, $return)) {
            return $return;
        }

        $output_text = $this->messageText($response, $prev_output_text);

        // A tool-only reply is a successful turn for the local loop.
        if ($this->mcp_servers_call_type === 'local' && ($response->result->stop_reason ?? null) === 'tool_use') {
            $this->addResponseToSession($response);
            $return['response'] = $output_text ?: '';
            $return['success'] = true;
            return $return;
        }

        // Some providers pause with partial content but no explicit stop reason.
        $stopReason = $response->result->stop_reason ?? null;
        if ($stopReason === 'pause_turn' || (__::nx($stopReason) && __::x($response->result->content ?? null))) {
            $this->log('pause_turn / empty stop_reason detected');

            $this->addResponseToSession($response);

            // recursively call with updated session
            return $this->askThis(
                prompt: $prompt,
                files: $files,
                add_prompt_to_session: false,
                prev_output_text: $output_text,
                prev_costs: $return['costs'],
                length_continuation_count: $length_continuation_count
            );
        }

        if (__::nx($output_text ?? null) && !$this->acceptsEmptyResponse()) {
            $this->log($response, 'failed');
            $error_msg = $this->extractErrorMessage($response);
            $return['response'] = $error_msg ?? 'No response from provider.';
            return $return;
        }

        // auto-continue when the model was cut off by the length limit
        $continued = $this->continueIfNotFinished(
            $response,
            $output_text,
            $return['costs'],
            $length_continuation_count
        );
        if ($continued !== null) {
            return $continued;
        }

        $return['response'] = $output_text;
        $return['success'] = true;

        $this->addResponseToSession($response);

        // parse json
        $return['response'] = $this->parseJson($return['response']);

        return $return;
    }

    /**
     * Apply the provider override after building the message tools.
     */
    private function messageArguments(): array
    {
        $args = [
            'model' => $this->model,
            'max_tokens' => $this->getMaxOutputTokensForModel(),
            'messages' => self::$sessions[$this->session_id]
        ];

        $args = $this->applyTemperatureParameter($args);

        if (($this->mcp_servers ?? []) !== []) {
            if ($this->mcp_servers_call_type === 'local') {
                $args['tools'] = $this->buildLocalToolsArgs('input_schema', false);
            }
            if ($this->mcp_servers_call_type !== 'local') {
                $args['mcp_servers'] = [];
                foreach ($this->mcp_servers as $mcp__key => $mcp__value) {
                    if (!isset($mcp__value['type'])) {
                        $mcp__value['type'] = 'url';
                    }
                    if (!isset($mcp__value['name'])) {
                        $mcp__value['name'] = 'mcp-server-' . ($mcp__key + 1);
                    }
                    if (isset($mcp__value['url'])) {
                        $mcp__value['url'] = rtrim($mcp__value['url'], characters: '/') . '/';
                    }
                    $args['mcp_servers'][] = $mcp__value;
                }
            }
        }

        if ($this->stream === true) {
            $args['stream'] = true;
        }

        if (method_exists($this, 'modifyArgs')) {
            $args = $this->modifyArgs($args);
        }

        return $args;
    }

    /**
     * Expose native history and terminal errors without losing partial output.
     */
    private function projectMessageMetadata(mixed $response, array &$return): bool
    {
        if ($this->is_harness === true && isset($response->result->background_jobs)) {
            $return['background_jobs'] = $response->result->background_jobs;
        }
        if ($this->is_harness === true && isset($response->result->native_inputs)) {
            $return['native_inputs'] = $response->result->native_inputs;
        }
        if ($this->is_harness === true && isset($response->result->native_turn)) {
            $return['native_turn'] = $response->result->native_turn;
        }
        if ($this->is_harness === true && isset($response->result->native_automation_history)) {
            $return['native_automation_history'] = $response->result->native_automation_history;
        }
        if (($response?->result->error ?? null) !== null) {
            $return['response'] = $this->extractErrorMessage($response) ?? 'Provider request failed.';
            if ($this->is_harness === true && isset($response->result->error->details)) {
                $return['error'] = $response->result->error->details;
                $partial = array_filter(
                    array_map('trim', array_column((array) ($response->result->content ?? []), 'text')),
                    static fn(string $text): bool => $text !== ''
                );
                if ($partial !== []) {
                    $return['partial_response'] = implode(PHP_EOL . PHP_EOL, $partial);
                }
            }
            return false;
        }
        return true;
    }

    /**
     * Keep text across paused turns.
     */
    private function messageText(mixed $response, ?string $prev_output_text): string
    {
        $output_text = $prev_output_text !== null ? $prev_output_text : '';
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->content ?? null)
        ) {
            foreach ($response->result->content as $content__value) {
                if (__::x($content__value->text ?? null)) {
                    if (__::x($output_text ?? null)) {
                        $output_text .= PHP_EOL . PHP_EOL;
                    }
                    $output_text .= __::trim_whitespace($content__value->text);
                }
            }
        }

        return $output_text;
    }

    protected function modifyArgs(?array $args): ?array
    {
        $model_name = strtolower($this->model ?? '');
        $configured_effort = $this->getEffortForRequest();
        $supports_thinking =
            str_contains($model_name, 'sonnet') ||
            str_contains($model_name, 'opus') ||
            (preg_match('/haiku-(\d+)/', $model_name, $_hm) === 1 && (int) $_hm[1] >= 4);
        $adaptive_thinking_models = ['claude-opus-4-7', 'claude-opus-4-8'];
        $adaptive_thinking =
            in_array($model_name, $adaptive_thinking_models, strict: true) ||
            preg_match('/^claude-[a-z0-9]+-5(?:-|$)/', $model_name) === 1;
        // explicit enable_thinking=false overrides the default-on behavior for
        // sonnet/opus models; null keeps the existing default (thinking on where
        // supported); true enables it even if a future model doesn't default to it.
        $want_thinking =
            $configured_effort !== null
                ? $configured_effort !== 'none'
                : $this->enable_thinking !== false && ($this->enable_thinking === true || $supports_thinking);

        if (!$want_thinking || (!$supports_thinking && $configured_effort === null)) {
            return $args;
        }

        if ($adaptive_thinking) {
            unset($args['temperature']);
            $args['thinking'] = ['type' => 'adaptive'];
            $args['output_config']['effort'] = $configured_effort ?? $this->getEffortLevel();
            return $args;
        }

        $args['thinking'] = [
            'type' => 'enabled',
            'budget_tokens' =>
                $configured_effort !== null
                    ? max(1024, $this->getEffortBudgetTokensForRequest($configured_effort))
                    : 10_000
        ];
        $args['temperature'] = 1.0;
        return $args;
    }

    protected function makeApiCall(?array $args = null): mixed
    {
        return __::curl(
            url: $this->url . '/messages',
            data: $args,
            method: 'POST',
            headers: [
                'x-api-key' => $this->api_key,
                'anthropic-version' => '2023-06-01',
                'anthropic-beta' =>
                    ($args['thinking']['type'] ?? null) === 'adaptive'
                        ? 'mcp-client-2025-04-04'
                        : 'mcp-client-2025-04-04,interleaved-thinking-2025-05-14'
            ],
            timeout: $this->timeout,
            stream_callback: $this->getStreamCallback()
        );
    }
}

class ai_google extends aihelper
{
    public ?string $provider = 'Google';

    public ?string $title = 'Google';

    public ?string $name = 'google';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 262"><path fill="#4285f4" d="M255.878 133.451c0-10.734-.871-18.567-2.756-26.69H130.55v48.448h71.947c-1.45 12.04-9.283 30.172-26.69 42.356l-.244 1.622l38.755 30.023l2.685.268c24.659-22.774 38.875-56.282 38.875-96.027"/><path fill="#34a853" d="M130.55 261.1c35.248 0 64.839-11.605 86.453-31.622l-41.196-31.913c-11.024 7.688-25.82 13.055-45.257 13.055c-34.523 0-63.824-22.773-74.269-54.25l-1.531.13l-40.298 31.187l-.527 1.465C35.393 231.798 79.49 261.1 130.55 261.1"/><path fill="#fbbc05" d="M56.281 156.37c-2.756-8.123-4.351-16.827-4.351-25.82c0-8.994 1.595-17.697 4.206-25.82l-.073-1.73L15.26 71.312l-1.335.635C5.077 89.644 0 109.517 0 130.55s5.077 40.905 13.925 58.602z"/><path fill="#eb4335" d="M130.55 50.479c24.514 0 41.05 10.589 50.479 19.438l36.844-35.974C195.245 12.91 165.798 0 130.55 0C79.49 0 35.393 29.301 13.925 71.947l42.211 32.783c10.59-31.477 39.891-54.251 74.414-54.251"/></svg>
    SVG;

    protected ?string $url = 'https://generativelanguage.googleapis.com/v1beta';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        $page = '';
        do {
            $result = $this->requestModelPage(rtrim($this->url, characters: '/') . '/models?pageSize=1000' . $page, [
                'x-goog-api-key' => $this->api_key
            ]);
            if (!is_array($result->models ?? null)) {
                return [];
            }
            foreach ($result->models as $model) {
                $name = preg_replace('#^models/#', replacement: '', subject: (string) ($model->name ?? ''));
                if ($name === '' || preg_match('/embed|^veo-|^aqa$/', $name)) {
                    continue;
                }
                $entry = ['name' => $name] + $this->providerModelMetadata($model);
                if (str_starts_with($name, 'imagen') || str_contains($name, '-image')) {
                    $entry['supports_text_to_image'] = true;
                }
                if (str_contains($name, '-tts')) {
                    $entry['supports_text_to_audio'] = true;
                }
                $models[] = $entry;
            }
            $cursor = $result->nextPageToken ?? '';
            if (isset($seen[$cursor])) {
                return [];
            }
            $seen[$cursor] = true;
            $page = '&pageToken=' . rawurlencode($cursor);
        } while ($cursor !== '');
        return $models;
    }

    protected function bringPromptInFormat(string $prompt, mixed $files = null): array
    {
        $parts = [];

        // add text content
        $parts[] = [
            'text' => $prompt
        ];

        // add files
        if (__::x($files ?? null)) {
            if (!is_array($files)) {
                $files = [$files];
            }
            foreach ($files as $files__value) {
                if (!file_exists($files__value)) {
                    continue;
                }
                $mime = mime_content_type($files__value);
                $b64 = base64_encode(file_get_contents($files__value));

                $parts[] = [
                    'inline_data' => [
                        'mime_type' => $mime,
                        'data' => $b64
                    ]
                ];
            }
        }

        return [
            'role' => 'user',
            'parts' => $parts
        ];
    }

    protected function addResponseToSession(mixed $response): void
    {
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->candidates ?? null)
        ) {
            foreach ($response->result->candidates as $candidates__value) {
                if (__::x($candidates__value->content ?? null) && __::x($candidates__value?->content->parts ?? null)) {
                    $content = $candidates__value->content->parts;

                    $content = $this->truncateMcpToolResultContent($content);

                    self::$sessions[$this->session_id][] = [
                        'role' => 'model',
                        'parts' => $content
                    ];
                }
            }
        }
    }

    protected function askThis(
        ?string $prompt = null,
        mixed $files = null,
        bool $add_prompt_to_session = true,
        ?string $prev_output_text = null,
        float $prev_costs = 0.0,
        int $length_continuation_count = 0
    ): array {
        $return = ['response' => null, 'success' => false, 'costs' => $prev_costs];

        if (__::nx($this->model) || __::nx($this->session_id) || ($add_prompt_to_session && __::nx($prompt))) {
            $return['response'] = 'data missing.';
            return $return;
        }

        if ($add_prompt_to_session) {
            $this->appendPromptToSession($prompt, $files);
        }

        $args = $this->googleArguments();

        if (method_exists($this, 'modifyArgs')) {
            $args = $this->modifyArgs($args);
        }
        $this->log((int) round(strlen(json_encode($args)) / 3.5), 'ask with input token length');
        $this->log($args, 'ask');
        $response = $this->makeApiCall($args);
        if ($this->stream === true) {
            $response = $this->stream_response;
        }
        $this->log($response->result ?? null, 'response');
        $this->addCosts($response, $return);

        $output_text = $prev_output_text !== null ? $prev_output_text : '';
        $has_function_calls = false;
        $this->readCandidates($response, $output_text, $has_function_calls);

        // handle functionCall for local tool loop
        if ($this->mcp_servers_call_type === 'local' && $has_function_calls) {
            $this->addResponseToSession($response);
            $return['response'] = $output_text ?: '';
            $return['success'] = true;
            return $return;
        }

        if (__::nx($output_text)) {
            $this->log($response, 'failed');
            $error_msg = $this->extractErrorMessage($response);
            $return['response'] = $error_msg ?? 'No response from provider.';
            return $return;
        }

        // auto-continue when the model was cut off by the length limit
        $continued = $this->continueIfNotFinished(
            $response,
            $output_text,
            $return['costs'],
            $length_continuation_count
        );
        if ($continued !== null) {
            return $continued;
        }

        $return['response'] = $output_text;
        $return['success'] = true;

        $this->addResponseToSession($response);

        // parse json
        $return['response'] = $this->parseJson($return['response']);

        return $return;
    }

    /**
     * Use the thinking parameter accepted by each generation of models.
     */
    private function googleArguments(): array
    {
        $args = [
            'contents' => self::$sessions[$this->session_id]
        ];
        $args = $this->applyTemperatureParameter($args, 'generationConfig');
        $configured_effort = $this->getEffortForRequest();
        // Gemini 2.5 thinking budget. null = default (1024), true = default (1024),
        // false = explicitly off (0). No-op on models without thinking support.
        if (in_array($this->model, ['gemini-2.5-pro', 'gemini-2.5-flash'], strict: true)) {
            $budget = match (true) {
                $configured_effort !== null => $this->getEffortBudgetTokensForRequest($configured_effort),
                $this->enable_thinking === false => 0,
                default => 1024
            };

            $args['generationConfig']['thinkingConfig'] = ['thinkingBudget' => $budget];
        }
        if (preg_match('/^gemini-3/', $this->model) === 1 && $configured_effort !== null) {
            if (!isset($args['generationConfig']) || !is_array($args['generationConfig'])) {
                $args['generationConfig'] = [];
            }
            $args['generationConfig']['thinkingConfig'] = [
                'thinkingLevel' => $this->getEffortLevel($configured_effort)
            ];
        }
        if (preg_match('/^gemma-4-/', $this->model) === 1) {
            if (!isset($args['generationConfig']) || !is_array($args['generationConfig'])) {
                $args['generationConfig'] = [];
            }
            $args['generationConfig']['temperature'] = 1.0;
            $args['generationConfig']['topP'] = 0.95;
            $args['generationConfig']['topK'] = 64;
            $thinking_level = match (true) {
                $configured_effort !== null => $this->getEffortLevel($configured_effort),
                $this->enable_thinking === false => 'low',
                default => 'high'
            };

            $args['generationConfig']['thinkingConfig'] = ['thinkingLevel' => $thinking_level];
        }

        if (($this->mcp_servers ?? []) !== [] && $this->mcp_servers_call_type === 'local') {
            $tools = $this->buildLocalToolsArgs('parameters', false, [
                'additionalProperties',
                '$schema',
                'definition',
                'default'
            ]);
            if ($tools !== []) {
                $args['tools'] = [['functionDeclarations' => $tools]];
            }
        }

        return $args;
    }

    /**
     * Distinguish model text from tool calls in a mixed response.
     */
    private function readCandidates(mixed $response, string &$output_text, bool &$has_function_calls): void
    {
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->candidates ?? null)
        ) {
            foreach ($response->result->candidates as $candidates__value) {
                if (__::x($candidates__value->content ?? null) && __::x($candidates__value?->content->parts ?? null)) {
                    foreach ($candidates__value->content->parts as $parts__value) {
                        if (__::x($parts__value->text ?? null)) {
                            if (__::x($output_text ?? null)) {
                                $output_text .= PHP_EOL . PHP_EOL;
                            }
                            $output_text .= __::trim_whitespace($parts__value->text);
                        }
                        if (isset($parts__value->functionCall)) {
                            $has_function_calls = true;
                        }
                    }
                }
            }
        }
    }

    protected function makeApiCall(?array $args = null): mixed
    {
        $action = $this->stream ? 'streamGenerateContent?alt=sse&' : 'generateContent?';
        return __::curl(
            url: $this->url . '/models/' . $this->model . ':' . $action . 'key=' . $this->api_key,
            data: $args,
            method: 'POST',
            headers: null,
            timeout: $this->timeout,
            stream_callback: $this->getStreamCallback()
        );
    }
}

/* compatible with the anthropic api */
class ai_xai extends ai_anthropic
{
    public ?string $provider = 'xAI';

    public ?string $title = 'xAI';

    public ?string $name = 'xai';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 291"><path d="m.073 102.553l128.541 187.58h57.137L57.195 102.553zm57.078 104.183L0 290.133h57.18l28.553-41.69zM198.82 0l-98.788 144.154l28.582 41.721L256 0zm10.347 89.2v200.933H256V20.861z"/></svg>
    SVG;

    protected ?string $url = 'https://api.x.ai/v1';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = false;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        return $this->compatibleProviderModels($this->url);
    }
}

/* compatible with the anthropic api */
class ai_deepseek extends ai_anthropic
{
    public ?string $provider = 'DeepSeek';

    public ?string $title = 'DeepSeek';

    public ?string $name = 'deepseek';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 189"><path fill="#4d6bfe" d="M253.314 15.812c-2.711-1.329-3.88 1.203-5.465 2.49c-.542.414-1.001.954-1.46 1.452c-3.963 4.232-8.594 7.013-14.643 6.68c-8.845-.497-16.396 2.284-23.071 9.048c-1.419-8.341-6.133-13.322-13.309-16.517c-3.754-1.66-7.55-3.32-10.179-6.931c-1.836-2.572-2.336-5.436-3.254-8.258c-.584-1.702-1.168-3.445-3.13-3.736c-2.127-.331-2.961 1.452-3.796 2.947c-3.337 6.101-4.63 12.824-4.506 19.63c.292 15.315 6.759 27.515 19.608 36.19c1.46.995 1.836 1.99 1.377 3.444c-.876 2.988-1.92 5.893-2.837 8.88c-.584 1.91-1.46 2.325-3.504 1.494c-7.051-2.945-13.142-7.304-18.524-12.574c-9.136-8.84-17.397-18.592-27.701-26.228a121 121 0 0 0-7.343-5.022c-10.513-10.209 1.377-18.593 4.13-19.588c2.879-1.038 1.002-4.607-8.302-4.565s-17.814 3.154-28.66 7.304c-1.586.623-3.255 1.079-4.966 1.452c-9.845-1.867-20.066-2.283-30.747-1.079c-20.108 2.241-36.17 11.745-47.976 27.972C.872 59.802-2.466 81.963 1.623 105.079c4.297 24.36 16.729 44.53 35.837 60.301c19.816 16.35 42.637 24.36 68.67 22.825c15.81-.913 33.416-3.029 53.275-19.837c5.005 2.49 10.262 3.486 18.982 4.233c6.717.623 13.183-.332 18.19-1.369c7.842-1.66 7.3-8.923 4.464-10.25c-22.988-10.708-17.94-6.35-22.529-9.878c11.681-13.82 29.287-28.18 36.17-74.702c.543-3.693.084-6.018 0-9.006c-.041-1.825.376-2.53 2.462-2.739c5.757-.664 11.348-2.24 16.48-5.062c14.893-8.134 20.9-21.498 22.318-37.517c.21-2.449-.041-4.98-2.628-6.266M123.526 159.985c-22.278-17.513-33.083-23.282-37.547-23.033c-4.172.25-3.42 5.022-2.503 8.135c.96 3.07 2.211 5.187 3.963 7.884c1.21 1.785 2.045 4.44-1.21 6.433c-7.175 4.44-19.65-1.494-20.234-1.784c-14.518-8.55-26.658-19.839-35.21-35.276c-8.261-14.858-13.058-30.794-13.851-47.81c-.21-4.107 1-5.56 5.09-6.307c5.38-.996 10.93-1.204 16.311-.416C61.073 71.131 80.43 81.3 96.66 97.401c9.261 9.172 16.27 20.129 23.488 30.836c7.676 11.37 15.936 22.203 26.45 31.084c3.712 3.112 6.674 5.478 9.511 7.221c-8.552.955-22.82 1.163-32.582-6.557m10.68-68.684a3.27 3.27 0 0 1 3.296-3.278c.418 0 .793.082 1.127.206c.46.167.876.416 1.21.789c.584.581.918 1.41.918 2.283a3.267 3.267 0 0 1-3.296 3.278c-1.835 0-3.254-1.452-3.254-3.278m33.167 17.016c-2.128.872-4.255 1.618-6.3 1.701c-3.17.166-6.633-1.121-8.51-2.698c-2.92-2.449-5.006-3.817-5.882-8.092c-.376-1.826-.167-4.649.167-6.267c.75-3.486-.084-5.726-2.545-7.76c-2.003-1.661-4.548-2.117-7.343-2.117c-1.043 0-2.002-.457-2.712-.83c-1.168-.581-2.127-2.034-1.21-3.818c.293-.58 1.711-1.992 2.045-2.24c3.797-2.16 8.177-1.453 12.224.165c3.755 1.535 6.592 4.358 10.68 8.341c4.172 4.814 4.923 6.143 7.3 9.753c1.879 2.822 3.59 5.727 4.757 9.048c.71 2.075-.209 3.776-2.67 4.814z"/></svg>
    SVG;

    protected ?string $url = 'https://api.deepseek.com/anthropic';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = false;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        return $this->compatibleProviderModels(preg_replace('#/anthropic/?$#', replacement: '', subject: $this->url));
    }
}

/* compatible with the openai api */
class ai_openrouter extends aihelper
{
    public ?string $provider = 'OpenRouter';

    public ?string $title = 'OpenRouter';

    public ?string $name = 'openrouter';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M16.778 1.844v1.919q-.569-.026-1.138-.032q-.708-.008-1.415.037c-1.93.126-4.023.728-6.149 2.237c-2.911 2.066-2.731 1.95-4.14 2.75c-.396.223-1.342.574-2.185.798c-.841.225-1.753.333-1.751.333v4.229s.768.108 1.61.333c.842.224 1.789.575 2.185.799c1.41.798 1.228.683 4.14 2.75c2.126 1.509 4.22 2.11 6.148 2.236c.88.058 1.716.041 2.555.005v1.918l7.222-4.168l-7.222-4.17v2.176c-.86.038-1.611.065-2.278.021c-1.364-.09-2.417-.357-3.979-1.465c-2.244-1.593-2.866-2.027-3.68-2.508c.889-.518 1.449-.906 3.822-2.59c1.56-1.109 2.614-1.377 3.978-1.466c.667-.044 1.418-.017 2.278.02v2.176L24 6.014Z"/></svg>
    SVG;

    protected ?string $url = 'https://openrouter.ai/api/v1';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        // enhance data
        $openrouter_open_weights_by_model = [];
        $models_dev_api = $this->fetchModelsDevApi();
        if (__::x($models_dev_api?->openrouter->models ?? null) && is_object($models_dev_api->openrouter->models)) {
            foreach ((array) $models_dev_api->openrouter->models as $model_id => $model_data) {
                $openrouter_open_weights_by_model[$model_id] = (bool) ($model_data->open_weights ?? false);
            }
        }
        $url = rtrim($this->url, characters: '/');
        $filtered = $url === 'https://openrouter.ai/api/v1' && trim((string) $this->api_key) !== '';
        $result = $this->requestModelPage($url . ($filtered ? '/models/user' : '/models'));
        if (is_array($result->data ?? null)) {
            foreach ($result->data as $models__value) {
                if (__::x($models__value->id ?? null)) {
                    $model_id = (string) $models__value->id;
                    $model_id_without_suffix =
                        preg_replace('/:[a-z0-9_-]+$/i', replacement: '', subject: $model_id) ?? $model_id;
                    $canonical_slug = (string) ($models__value->canonical_slug ?? '');
                    $models[] = $this->providerModelMetadata($models__value) + [
                        'name' => $model_id,
                        'owned_by' => (string) ($models__value->owned_by ?? ''),
                        'open_weights' =>
                            $openrouter_open_weights_by_model[$model_id] ??
                            ($openrouter_open_weights_by_model[$canonical_slug] ??
                                ($openrouter_open_weights_by_model[$model_id_without_suffix] ?? false)),
                        'default' => $model_id === 'anthropic/claude-haiku-4.5',
                        'test' => $model_id === 'anthropic/claude-haiku-4.5'
                    ];
                }
            }
        }
        if ($models !== []) {
            // sort by name
            usort($models, static fn($a, $b) => $a['name'] <=> $b['name']);
        }
        return $models;
    }

    public function ping(): bool
    {
        try {
            $response = __::curl(
                url: $this->url . '/auth/key',
                method: 'GET',
                headers: ['Authorization' => 'Bearer ' . $this->api_key],
                timeout: 30
            );
            $this->catalogResponse($response);
            return ($response->status ?? 0) >= 200 && ($response->status ?? 0) < 300;
        } catch (\Exception) {
            return false;
        }
    }

    protected function bringPromptInFormat(string $prompt, mixed $files = null): array
    {
        if (!__::x($files ?? null)) {
            return ['role' => 'user', 'content' => $prompt];
        }
        $content = [['type' => 'text', 'text' => $prompt]];
        if (!is_array($files)) {
            $files = [$files];
        }
        foreach ($files as $files__value) {
            if (!file_exists($files__value)) {
                continue;
            }
            $mime = mime_content_type($files__value);
            $b64 = base64_encode(file_get_contents($files__value));
            if (stripos($mime, needle: 'pdf') !== false || $mime === 'application/pdf') {
                $content[] = [
                    'type' => 'file',
                    'file' => [
                        'filename' => basename($files__value),
                        'file_data' => 'data:' . $mime . ';base64,' . $b64
                    ]
                ];
                continue;
            }

            if (str_starts_with($mime, 'image/')) {
                $content[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:' . $mime . ';base64,' . $b64]
                ];
            }
        }
        return ['role' => 'user', 'content' => $content];
    }

    protected function addResponseToSession(mixed $response): void
    {
        if (
            !__::x($response ?? null) ||
            !__::x($response->result ?? null) ||
            !__::x($response?->result->choices ?? null) ||
            !is_array($response->result->choices) ||
            ($response->result->choices ?? []) === []
        ) {
            return;
        }
        $message = $response->result->choices[0]->message ?? null;
        if ($message === null) {
            return;
        }
        $entry = ['role' => 'assistant', 'content' => $message->content ?? ''];
        $tool_calls = isset($message->tool_calls)
            ? json_decode(json_encode($message->tool_calls), associative: true)
            : null;
        if ($tool_calls !== [] && is_array($tool_calls)) {
            // drop malformed tool calls with an empty name
            $tool_calls = array_values(
                array_filter($tool_calls, static fn($tc) => trim((string) ($tc['function']['name'] ?? '')) !== '')
            );
        }
        if ((bool) $tool_calls) {
            $entry['tool_calls'] = $tool_calls;
        }
        self::$sessions[$this->session_id][] = $entry;
    }

    protected function askThis(
        ?string $prompt = null,
        mixed $files = null,
        bool $add_prompt_to_session = true,
        ?string $prev_output_text = null,
        float $prev_costs = 0.0,
        int $length_continuation_count = 0
    ): array {
        $return = ['response' => null, 'success' => false, 'costs' => $prev_costs];

        if (__::nx($this->model) || __::nx($this->session_id) || ($add_prompt_to_session && __::nx($prompt))) {
            $return['response'] = 'data missing.';
            return $return;
        }

        if ($add_prompt_to_session) {
            $this->appendPromptToSession($prompt, $files);
        }

        $args = $this->prepareChatArguments();

        $this->log((int) round(strlen(json_encode($args)) / 3.5), 'ask with input token length');
        $this->log($args, 'ask');
        $response = $this->makeApiCall($args);
        $response = $this->restoreStreamCalls($response);
        $this->log($response->result ?? null, 'response');
        $this->addCosts($response, $return);

        $output_text = $prev_output_text !== null ? $prev_output_text : '';
        if (
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->choices ?? null) &&
            is_array($response->result->choices) &&
            ($response->result->choices ?? []) !== []
        ) {
            $message = $response->result->choices[0]->message ?? null;
            if ($message !== null && __::x($message->content ?? null)) {
                $content_text = $message->content;
                if (is_string($content_text)) {
                    if (__::x($output_text ?? null)) {
                        $output_text .= PHP_EOL . PHP_EOL;
                    }
                    $output_text .= __::trim_whitespace($this->stripThinkingBlocks($content_text));
                }
            }
        }

        // handle finish_reason tool_calls for local tool loop
        if (
            $this->mcp_servers_call_type === 'local' &&
            __::x($response ?? null) &&
            __::x($response->result ?? null) &&
            __::x($response?->result->choices ?? null) &&
            is_array($response->result->choices) &&
            ($response->result->choices ?? []) !== []
        ) {
            if ($this->hasCompleteToolCalls($response)) {
                $this->addResponseToSession($response);
                $return['response'] = $output_text ?: '';
                $return['success'] = true;
                return $return;
            }
        }

        if (__::nx($output_text ?? null)) {
            $this->log($response, 'failed');
            $error_msg = $this->extractErrorMessage($response);
            $return['response'] = $error_msg ?? 'No response from provider.';
            return $return;
        }

        // auto-continue when the model was cut off by the length limit
        $continued = $this->continueIfNotFinished(
            $response,
            $output_text,
            $return['costs'],
            $length_continuation_count
        );
        if ($continued !== null) {
            return $continued;
        }

        $return['response'] = $output_text;
        $return['success'] = true;

        $this->addResponseToSession($response);

        $return['response'] = $this->parseJson($return['response']);

        return $return;
    }

    /**
     * Recognize both Qwen and MiniMax tool markup.
     */
    private function parseToolMarkup(string $search_text): array
    {
        $tool_calls = [];
        // match both standard and minimax tool_call blocks (closed and unclosed)
        if (
            preg_match_all(
                '/<(?:minimax:)?tool_call>\s*(.*?)(?:<\/(?:minimax:)?tool_call>|\z)/s',
                $search_text,
                $matches
            )
        ) {
            foreach ($matches[1] as $tc_xml) {
                $name = null;
                $arguments = '{}';
                // extract function name:
                // minimax: <invoke name="tool-name">
                // qwen3:   <function=name>
                // json:    "name": "..."
                if (
                    preg_match('/<invoke\s+name="([^"]+)"/', $tc_xml, $nm) ||
                    preg_match('/<function=(\S+?)>/', $tc_xml, $nm) ||
                    preg_match('/"name"\s*:\s*"([^"]+)"/', $tc_xml, $nm)
                ) {
                    $name = $nm[1];
                }

                // extract arguments:
                // minimax: <parameter name="key">value</parameter>
                // qwen3:   <parameter=key>value</parameter>
                // json:    {...}
                switch (true) {
                    case preg_match_all(
                        '/<parameter\s+name="(\S+?)">\s*([\s\S]*?)(?:\s*<\/parameter>|\s*<\/invoke|\s*<\/(?:minimax:)?tool_call|\z)/s',
                        $tc_xml,
                        $pm,
                        PREG_SET_ORDER
                    ):

                    case preg_match_all(
                        '/<parameter=(\S+?)>\s*([\s\S]*?)(?:\s*<\/parameter>|\s*<\/function|\s*<\/tool_call|\z)/s',
                        $tc_xml,
                        $pm,
                        PREG_SET_ORDER
                    ):
                        $args_map = [];
                        foreach ($pm as $p) {
                            $val = trim($p[2]);
                            $decoded = json_decode($val, associative: true);
                            $args_map[$p[1]] = $decoded !== null ? $decoded : $val;
                        }
                        $arguments = json_encode($args_map, JSON_UNESCAPED_UNICODE);
                        break;
                    case preg_match('/\{[\s\S]*\}/s', $tc_xml, $am):
                        $arguments = $am[0];
                        break;
                }
                if ($name !== null) {
                    $tool_calls[] = (object) [
                        'id' => 'call_' . substr(md5($name . $arguments), offset: 0, length: 8),
                        'type' => 'function',
                        'function' => (object) [
                            'name' => $name,
                            'arguments' => $arguments
                        ]
                    ];
                }
            }
        }

        return $tool_calls;
    }

    /**
     * Recover embedded calls only when native calls are missing.
     */
    private function restoreStreamCalls(mixed $response): mixed
    {
        if ($this->stream === true) {
            $response = $this->stream_response;
            // extract tool calls from reasoning_content OR content (llama.cpp/OpenRouter models emit
            // tool calls as XML in the reasoning field or content instead of tool_calls).
            // supports both qwen3 format (<tool_call>...<function=name>...<parameter=key>)
            // and minimax format (<minimax:tool_call>...<invoke name="name">...<parameter name="key">)
            $content_text = $response->result->choices[0]->message->content ?? '';
            $search_text = $this->stream_reasoning_buffer;
            if (str_contains($content_text, '<tool_call>') || str_contains($content_text, '<minimax:tool_call>')) {
                $search_text .= "\n" . $content_text;
            }
            if ($search_text !== '' && ($response->result->choices[0]->message->tool_calls ?? []) === []) {
                $tool_calls = $this->parseToolMarkup($search_text);

                switch (true) {
                    case $tool_calls !== []:
                        $response->result->choices[0]->message->tool_calls = $tool_calls;
                        $response->result->choices[0]->finish_reason = 'tool_calls';
                        // strip <tool_call> and <minimax:tool_call> blocks from content if they were there
                        if (isset($response->result->choices[0]->message->content)) {
                            $response->result->choices[0]->message->content = trim(
                                preg_replace(
                                    '/<(?:minimax:)?tool_call>[\s\S]*?(?:<\/(?:minimax:)?tool_call>|$)/s',
                                    replacement: '',
                                    subject: $response->result->choices[0]->message->content
                                )
                            );
                        }
                        $this->log(
                            count($tool_calls) . ' tool call(s) extracted from reasoning/content',
                            'reasoning_tool_calls'
                        );
                        break;
                    case !($response->result->choices[0]->message->content ?? ''):
                        // no tool calls and content empty: model put final answer into reasoning field
                        // strip any <think>...</think> wrappers and use reasoning as content
                        $final_text = $this->stream_reasoning_buffer;
                        $final_text = preg_replace(
                            '/<think>[\s\S]*?<\/think>\s*/',
                            replacement: '',
                            subject: $final_text
                        );
                        $final_text = trim($final_text);
                        if ($final_text !== '') {
                            $response->result->choices[0]->message->content = $final_text;
                            $this->log(
                                strlen($final_text) . ' chars promoted from reasoning to content',
                                'reasoning_content_promoted'
                            );
                        }
                        break;
                }
            }
        }

        return $response;
    }

    /**
     * Accept a missing finish reason only when every call is complete.
     */
    private function hasCompleteToolCalls(object $response): bool
    {
        $finish_reason = $response->result->choices[0]->finish_reason ?? null;
        // accept when the provider sent the canonical "tool_calls" finish_reason,
        // OR (fallback for cliproxyapi/proxy edge case where the terminal finish_reason
        // chunk is missing before [DONE]) when finish_reason is null but the
        // message already carries fully-parseable tool_call arguments. This
        // avoids retry-storms on deterministic stream-close bugs while still
        // failing closed on truly truncated streams (broken JSON → no accept).
        $message_tool_calls = $response->result->choices[0]->message->tool_calls ?? null;
        $tool_calls_complete = false;
        if ($finish_reason === null && is_array($message_tool_calls) && $message_tool_calls !== []) {
            $tool_calls_complete = true;
            foreach ($message_tool_calls as $tc) {
                $args = $tc->function->arguments ?? null;
                if (!is_string($args)) {
                    $tool_calls_complete = false;
                    break;
                }
                // empty string is a valid no-arg call; otherwise must parse as JSON
                if ($args !== '' && json_decode($args) === null && json_last_error() !== JSON_ERROR_NONE) {
                    $tool_calls_complete = false;
                    break;
                }
            }
            if ($tool_calls_complete) {
                $this->log('finish_reason=null but tool_calls have valid JSON — accepting', 'tool_calls_salvage');
            }
        }
        return $finish_reason === 'tool_calls' || $tool_calls_complete;
    }

    /**
     * Apply stream and request overrides to the chat payload.
     */
    private function prepareChatArguments(): array
    {
        $args = [
            'model' => $this->model,
            'messages' => self::$sessions[$this->session_id]
        ];

        $args = $this->applyTemperatureParameter($args);

        if (($this->mcp_servers ?? []) !== [] && $this->mcp_servers_call_type === 'local') {
            $raw_tools = $this->buildLocalToolsArgs('parameters', false, [
                'additionalProperties',
                '$schema',
                'definition',
                'default'
            ]);
            $args['tools'] = [];
            foreach ($raw_tools as $tool) {
                $args['tools'][] = [
                    'type' => 'function',
                    'function' => $tool
                ];
            }
        }

        if ($this->stream === true) {
            $args['stream'] = true;
        }

        if (method_exists($this, 'modifyArgs')) {
            $args = $this->modifyArgs($args);
        }

        return $args;
    }

    protected function makeApiCall(?array $args = null): mixed
    {
        $headers = ['Authorization' => 'Bearer ' . $this->api_key];
        $referer = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? (getcwd() ?: null));
        if (is_string($referer) && $referer !== '') {
            $headers['Referer'] = $referer;
        }
        return __::curl(
            url: $this->url . '/chat/completions',
            data: $args,
            method: 'POST',
            headers: $headers,
            timeout: $this->timeout,
            stream_callback: $this->getStreamCallback()
        );
    }

    protected function modifyArgs(?array $args): ?array
    {
        $args = $this->modifyArgsLocal($args);
        $configured_effort = $this->getEffortForRequest();
        if ($configured_effort !== null) {
            $args['reasoning'] = ['effort' => $configured_effort];
        }
        return $args;
    }
}

/* compatible with the openai chat completions api */
class ai_llamacpp extends ai_openrouter
{
    public ?string $provider = 'llama.cpp';

    public ?string $title = 'llama.cpp';

    public ?string $name = 'llamacpp';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><path d="M17.94 125.975c-1.328-4.78-.267-14.335 2.11-18.992c1.062-2.084 1.062-2.084-.519-5.002c-4.036-7.453-4.31-18.279-.692-27.318c1.37-3.424 1.37-3.424.003-5.959c-5.619-10.41-3.848-22.86 4.502-31.66c3.62-3.815 3.62-3.815 3.176-6.515c-1.438-8.734.373-20.617 3.943-25.87c6.444-9.484 16.241-3.814 18.853 10.91c.353 1.99.704 3.704.78 3.807s1.778-.468 3.78-1.269c7.248-2.9 14.003-2.8 20.681.304c1.9.884 3.495 1.542 3.542 1.462c.048-.08.368-1.863.711-3.964C81.25 1 91.191-4.921 97.7 4.659c3.573 5.258 5.387 17.18 3.937 25.87c-.451 2.7-.451 2.7 2.894 6.21c8.381 8.793 10.265 21.377 4.73 31.595c-1.49 2.753-1.49 2.753-.197 5.694c3.853 8.763 3.673 20.372-.432 27.953c-1.581 2.918-1.581 2.918-.518 5.002c2.376 4.657 3.437 14.211 2.11 18.992c-.563 2.025-.563 2.025-4.115 2.025s-3.552 0-3.08-1.755c1.276-4.736.571-12.311-1.56-16.796c-2.466-5.184-2.465-5.131-.1-8.964c4.587-7.43 4.684-17.018.26-25.616c-2.064-4.01-2.05-4.469.254-7.891c8.675-12.891.254-30.435-14.981-31.21c-4.72-.24-4.72-.24-5.883-2.569c-6.442-12.9-25.928-13.5-33.46-1.031c-1.945 3.221-1.945 3.221-6.482 3.517C25.41 36.71 16.086 57.975 26.865 68.1c1.712 1.609 1.648 2.924-.33 6.769c-4.425 8.598-4.328 18.186.258 25.616c2.366 3.833 2.366 3.78-.098 8.964c-2.133 4.485-2.837 12.06-1.561 16.796c.472 1.755.472 1.755-3.08 1.755s-3.552 0-4.115-2.025zm20.79-97.129c4.504-.46 4.821-.985 4.378-7.23c-.634-8.923-3.835-15.995-6.251-13.808c-3.296 2.982-5.556 22.898-2.465 21.711c.447-.171 2.4-.474 4.338-.673m56.11-5.926c-.04-10.714-3.021-18.058-5.95-14.654c-2.634 3.062-5.13 16.32-3.592 19.072c.521.932 7.096 2.471 9.024 2.112c.325-.06.53-2.652.517-6.53zM56.213 83.552c-19.558-5.52-13.155-29.651 7.868-29.651c18.95 0 27.119 20.158 11.417 28.175c-4.221 2.156-14.179 2.918-19.285 1.476M73.087 78.2c11.73-5.37 5.16-19.86-9.006-19.86c-16.164 0-20.925 17.235-5.813 21.047c3.772.951 11.5.332 14.82-1.187zm-10.896-6.23c0-1.564-.343-2.395-1.35-3.27c-2.518-2.19-1.387-3.196 3.51-3.123c3.993.058 5.126 1.477 2.596 3.25c-.922.647-1.246 1.397-1.246 2.888c0 1.877-.119 2.025-1.755 2.183c-1.707.164-1.755.112-1.755-1.928m-26.214-9.017c-1.516-1.516-1.687-3.43-.51-5.706c2.28-4.409 8.364-3.014 8.364 1.918c0 4.24-4.994 6.648-7.854 3.788M85.91 62.7c-2.063-2.063-2.168-4.901-.253-6.816c2.224-2.224 5.513-1.587 7.04 1.363c2.651 5.13-2.761 9.478-6.787 5.453"/></svg>
    SVG;

    protected ?string $url = 'http://localhost:8080/v1';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        $result = $this->requestModelPage(rtrim($this->url, characters: '/') . '/models');
        if (is_array($result->data ?? null)) {
            foreach ($result->data as $models__value) {
                if (__::x($models__value->id ?? null)) {
                    // n_ctx_train is the model's training ctx; at runtime
                    // llama.cpp divides the deployed n_ctx across n_parallel
                    // slots, so per-request budget is n_ctx/n_slots. halve as
                    // a conservative fallback when slot info is not exposed.
                    $context_length = (int) (((int) ($models__value->meta->n_ctx_train ?? 32_768)) / 2);
                    $name = $models__value->id;
                    // strip split-shard suffix: "Model-0001-of-0004.gguf" → "Model"
                    $name = preg_replace('/-\d{1,10}-of-\d{1,10}(\.gguf)$/i', replacement: '', subject: $name);
                    // completely remove .gguf
                    $name = preg_replace('/\.gguf$/i', replacement: '', subject: $name);
                    $models[] = [
                        'name' => $name,
                        'context_length' => $context_length,
                        'supports_tools' => true,
                        'supports_effort' => true,
                        'efforts' => $this->getEffortValues()
                    ];
                }
            }
        }
        if ($models !== []) {
            usort($models, static fn($a, $b) => $a['name'] <=> $b['name']);
            $models[0]['default'] = true;
            $models[0]['test'] = true;
        }
        return $models;
    }

    public function ping(): bool
    {
        try {
            $response = __::curl(
                url: rtrim($this->url, characters: '/') . '/models',
                method: 'GET',
                headers: ['Authorization' => 'Bearer ' . $this->api_key],
                timeout: 30
            );
            $this->catalogResponse($response);
            return ($response->status ?? 0) >= 200 &&
                ($response->status ?? 0) < 300 &&
                __::x($response?->result->data ?? null);
        } catch (\Exception) {
            return false;
        }
    }

    protected function modifyArgs(?array $args): ?array
    {
        return $this->modifyArgsLocal($args);
    }
}

/* compatible with the openai api */
class ai_lmstudio extends ai_openai
{
    public ?string $provider = 'Element Labs';

    public ?string $title = 'LM Studio';

    public ?string $name = 'lmstudio';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 293"><path fill="#409eff" d="M255.947 209.282c-.073 12.126-6.371 14.83-6.371 14.83s-108.694 62.807-115.76 66.743c-7.003 3.005-11.683 0-11.683 0S8.401 224.894 4.25 221.995C.098 219.094 0 214.577 0 214.577S.115 83.965 0 77.917c-.114-6.05 7.434-10.595 7.434-10.595L121.071 1.641c6.996-3.692 13.807 0 13.807 0s100.386 58.351 111.511 64.623c10.904 5.184 9.558 15.89 9.558 15.89s.068 115.858 0 127.128m-45.37-131.09c-23.267-13.391-78.08-45.15-78.08-45.15s-5.347-2.89-10.84 0L32.44 84.443s-5.927 3.558-5.837 8.292c.09 4.733 0 106.952 0 106.952s.076 3.535 3.336 5.804c3.26 2.268 92.553 53.89 92.553 53.89s3.675 2.353 9.172 0c5.548-3.08 90.886-52.232 90.886-52.232s4.946-2.118 5.003-11.608c.016-2.736.022-13.36.023-26.706l-100.472 60.881v-23.29c0-9.567 7.406-15.88 7.406-15.88l88.869-53.551c3.353-3.502 4.045-9.112 4.188-11.234c-.003-9.728-.007-18.226-.01-23.61L127.104 163.02v-24.35c0-9.566 6.348-13.762 6.348-13.762z"/></svg>
    SVG;

    protected ?string $url = 'http://localhost:1234/v1';

    public ?bool $supports_mcp_remote = true;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        $result = $this->requestModelPage($this->modelsUrl());
        if (is_array($result->models ?? null)) {
            foreach ($result->models as $models__value) {
                // only include llm models, skip embeddings and other types
                if (!isset($models__value->type) || $models__value->type !== 'llm') {
                    continue;
                }
                if (__::x($models__value->key ?? null)) {
                    $context_length = (int) ($models__value->max_context_length ?? 32_768);
                    $models[] = [
                        'name' => $models__value->key,
                        'context_length' => $context_length,
                        'supports_tools' => true,
                        'supports_effort' => true,
                        'efforts' => $this->getEffortValues()
                    ];
                }
            }
        }
        // fallback: OpenAI-compatible format (llama.cpp, etc.)
        if ($models === [] && is_array($result->data ?? null)) {
            foreach ($result->data as $models__value) {
                if (__::x($models__value->id ?? null)) {
                    // n_ctx_train is the model's training ctx; at runtime
                    // llama.cpp divides the deployed n_ctx across n_parallel
                    // slots, so per-request budget is n_ctx/n_slots. halve as
                    // a conservative fallback when slot info is not exposed.
                    $context_length = (int) (((int) ($models__value->meta->n_ctx_train ?? 32_768)) / 2);
                    $models[] = [
                        'name' => $models__value->id,
                        'context_length' => $context_length,
                        'supports_tools' => true,
                        'supports_effort' => true,
                        'efforts' => $this->getEffortValues()
                    ];
                }
            }
        }
        if ($models !== []) {
            // sort by name
            usort($models, static fn($a, $b) => $a['name'] <=> $b['name']);
            $models[0]['default'] = true;
            $models[0]['test'] = true;
        }
        return $models;
    }

    /**
     * LM Studio serves management requests separately from its OpenAI-compatible endpoint.
     */
    private function modelsUrl(): string
    {
        $url = rtrim($this->url, characters: '/');
        return preg_replace('#(?<!/api)/v1$#', replacement: '/api/v1', subject: $url) . '/models';
    }

    protected function loadModel(?string $model): void
    {
        if ($model === null || $model === '' || $this->model_catalog_status === 'unauthorized') {
            return;
        }
        // check via API whether the model is already loaded
        $result = $this->requestModelPage($this->modelsUrl());
        if (!is_array($result->models ?? null)) {
            return;
        }
        $entry = array_column($result->models, null, 'key')[$model] ?? null;
        if ($entry === null || ($entry->loaded_instances ?? []) !== []) {
            return;
        }
        $contextLength = (int) ($entry->max_context_length ?? 0);
        $response = __::curl(
            url: $this->modelsUrl() . '/load',
            data: [
                'model' => $model,
                'context_length' => $contextLength > 0 ? min($contextLength, 65_536) : 32_768
            ],
            method: 'POST',
            headers: [
                'Authorization' => 'Bearer ' . $this->api_key
            ],
            timeout: $this->timeout
        );
        $this->log($response);
    }

    protected function modifyArgs(?array $args): ?array
    {
        return $this->modifyArgsLocal($args);
    }
}

/* compatible with the openai api */
class ai_nvidia extends ai_openrouter
{
    public ?string $provider = 'NVIDIA';

    public ?string $title = 'NVIDIA';

    public ?string $name = 'nvidia';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#76b900" d="M8.948 8.798v-1.43a7 7 0 0 1 .424-.018c3.922-.124 6.493 3.374 6.493 3.374s-2.774 3.851-5.75 3.851a3.7 3.7 0 0 1-1.158-.185v-4.346c1.528.185 1.837.857 2.747 2.385l2.04-1.714s-1.492-1.952-4-1.952a6 6 0 0 0-.796.035m0-4.735v2.138l.424-.027c5.45-.185 9.01 4.47 9.01 4.47s-4.08 4.964-8.33 4.964a6.5 6.5 0 0 1-1.095-.097v1.325c.3.035.61.062.91.062c3.957 0 6.82-2.023 9.593-4.408c.459.371 2.34 1.263 2.73 1.652c-2.633 2.208-8.772 3.984-12.253 3.984c-.335 0-.653-.018-.971-.053v1.864H24V4.063zm0 10.326v1.131c-3.657-.654-4.673-4.46-4.673-4.46s1.758-1.944 4.673-2.262v1.237H8.94c-1.528-.186-2.73 1.245-2.73 1.245s.68 2.412 2.739 3.11M2.456 10.9s2.164-3.197 6.5-3.533V6.201C4.153 6.59 0 10.653 0 10.653s2.35 6.802 8.948 7.42v-1.237c-4.84-.6-6.492-5.936-6.492-5.936"/></svg>
    SVG;

    protected ?string $url = 'https://integrate.api.nvidia.com/v1';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public array $models = [];

    public function fetchModelsFromProvider(): array
    {
        return $this->compatibleProviderModels($this->url);
    }

    public function ping(): bool
    {
        try {
            $response = __::curl(
                url: rtrim($this->url, characters: '/') . '/chat/completions',
                data: [
                    'model' => $this->model,
                    'messages' => [['role' => 'user', 'content' => 'Test']],
                    'max_tokens' => 1
                ],
                method: 'POST',
                headers: ['Authorization' => 'Bearer ' . $this->api_key],
                timeout: 30
            );
            $this->catalogResponse($response);
            return ($response->status ?? 0) >= 200 &&
                ($response->status ?? 0) < 300 &&
                __::x($response?->result->choices ?? null);
        } catch (\Exception) {
            return false;
        }
    }
}

class ai_elevenlabs extends ai_openai
{
    public ?string $provider = 'ElevenLabs';

    public ?string $title = 'ElevenLabs';

    public ?string $name = 'elevenlabs';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M7 4h3v16H7zm7 0h3v16h-3z"/></svg>
    SVG;

    protected ?string $url = 'https://api.elevenlabs.io/v1';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = false;

    public array $models = [
        [
            'name' => 'eleven_v3',
            'supports_tools' => false,
            'costs' => ['audio' => 0.0003],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            'name' => 'eleven_turbo_v2_5',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_05],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => true,
            'test' => true
        ],
        [
            'name' => 'eleven_turbo_v2',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_05],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            'name' => 'eleven_flash_v2_5',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_033],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            'name' => 'eleven_flash_v2',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_033],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            'name' => 'eleven_multilingual_v2',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_18],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            'name' => 'eleven_multilingual_v1',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_165],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            'name' => 'eleven_monolingual_v1',
            'supports_tools' => false,
            'costs' => ['audio' => 0.000_165],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => true,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => false,
            'test' => false
        ],
        [
            // speech-to-text (Scribe) — used via ask() with an audio attachment
            'name' => 'scribe_v1',
            'supports_tools' => false,
            'costs' => ['audio' => 0],
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => true,
            'default' => false,
            'test' => true
        ]
    ];

    public function fetchModelsFromProvider(): array
    {
        $models = [];
        $list = $this->requestModelPage(rtrim($this->url, characters: '/') . '/models', [
            'xi-api-key' => $this->api_key
        ]);
        if (!is_array($list) || $list === []) {
            return [];
        }
        $known = array_column(get_class_vars(self::class)['models'], null, 'name');
        foreach ($list as $m) {
            $name = $m->model_id ?? null;
            if (!is_string($name) || $name === '') {
                continue;
            }
            $speech = $m->can_do_text_to_speech ?? false;
            $transcription = $m->can_do_speech_to_text ?? false;
            if (!$speech && !$transcription) {
                continue;
            }
            $models[$name] =
                [
                    'name' => $name,
                    'supports_tools' => false,
                    'supports_text_to_audio' => $speech,
                    'supports_audio_to_text' => $transcription
                ] +
                ($known[$name] ?? []);
        }
        // Some accounts list TTS models only, even when transcription is enabled.
        foreach ($known as $name => $model) {
            if ($model['supports_audio_to_text']) {
                $models[$name] ??= $model;
            }
        }
        return array_values($models);
    }

    public function ask(?string $prompt = null, mixed $files = null): array
    {
        $list = match (true) {
            is_array($files) => $files,
            $files !== null => [$files],
            default => []
        };
        $audio = null;
        foreach ($list as $f) {
            if (is_string($f) && file_exists($f) && str_starts_with((string) mime_content_type($f), 'audio/')) {
                $audio = $f;
                break;
            }
        }
        if ($audio === null) {
            return [
                'response' =>
                    'elevenlabs ask() error: provider is speech-to-text only — pass an audio file via the $files argument.',
                'success' => false,
                'costs' => 0.0
            ];
        }
        $ch = curl_init($this->url . '/speech-to-text');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'model_id' => $this->model,
                'file' => new \CURLFile($audio, (string) mime_content_type($audio), basename($audio))
            ],
            CURLOPT_HTTPHEADER => ['xi-api-key: ' . $this->api_key],
            CURLOPT_TIMEOUT => $this->timeout ?? 300
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false || $http >= 400) {
            $msg =
                'elevenlabs stt HTTP ' .
                $http .
                ' err=' .
                ($err ?: '') .
                ' body=' .
                substr((string) $raw, offset: 0, length: 500);
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        $json = json_decode((string) $raw, associative: true);
        $text = is_array($json) ? (string) ($json['text'] ?? '') : '';
        if (trim($text) === '') {
            $msg = 'elevenlabs stt: provider returned an empty transcript';
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        return ['response' => $text, 'success' => true, 'costs' => 0.0];
    }

    protected function audioThis(
        ?string $prompt = null,
        ?string $voice = null,
        ?float $speed = null,
        ?string $output_file = null
    ): array {
        // default voice: Rachel
        $voice_id = $voice !== null && $voice !== '' ? $voice : '21m00Tcm4TlvDq8ikWAM';
        $format = 'mp3_44100_128';
        if ($output_file !== null) {
            $ext = strtolower(pathinfo($output_file, PATHINFO_EXTENSION));
            // wav/flac intentionally not mapped — elevenlabs only emits raw pcm without container
            $format_map = [
                'mp3' => 'mp3_44100_128',
                'opus' => 'opus_48000_128',
                'pcm' => 'pcm_44100'
            ];
            if (isset($format_map[$ext])) {
                $format = $format_map[$ext];
            }
        }
        $endpoint = $this->url . '/text-to-speech/' . rawurlencode($voice_id) . '?output_format=' . urlencode($format);
        $payload = ['text' => (string) $prompt, 'model_id' => $this->model];
        if ($speed !== null) {
            $payload['voice_settings'] = ['speed' => $speed];
        }
        $max_tries = max(1, $this->max_tries ?? 1);
        $raw = false;
        $err = '';
        $http = 0;
        for ($attempt = 1; $attempt <= $max_tries; $attempt++) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => [
                    'xi-api-key: ' . $this->api_key,
                    'Content-Type: application/json',
                    'Accept: audio/mpeg'
                ],
                CURLOPT_TIMEOUT => $this->timeout ?? 300
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            // retry transient failures
            $is_transient = $raw === false || $http === 429 || $http >= 500;
            if (!$is_transient || $attempt >= $max_tries) {
                break;
            }
            $this->log(
                '⚠️ elevenlabs audio transient HTTP ' .
                    $http .
                    ' (' .
                    ($err ?: 'no curl error') .
                    ') — retry ' .
                    $attempt .
                    '/' .
                    ($max_tries - 1)
            );
            sleep($attempt * 3);
        }
        if ($raw === false || $http >= 400) {
            $msg =
                'elevenlabs audio HTTP ' .
                $http .
                ' err=' .
                ($err ?: '') .
                ' body=' .
                substr((string) $raw, offset: 0, length: 500);
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        if ((string) $raw === '') {
            $msg = 'elevenlabs audio: provider returned no audio (empty response)';
            $this->log('⛔ ' . $msg);
            return ['response' => $msg, 'success' => false, 'costs' => 0.0];
        }
        $costs = 0.0;
        foreach ($this->models as $m) {
            if (($m['name'] ?? null) === $this->model) {
                $costs = (float) ($m['costs']['audio'] ?? 0 ?: 0) * mb_strlen((string) $prompt);
                break;
            }
        }
        if ($output_file !== null) {
            if (file_put_contents($output_file, $raw) === false) {
                $msg = 'elevenlabs audio: failed to write output_file ' . $output_file;
                $this->log('⛔ ' . $msg);
                return ['response' => $msg, 'success' => false, 'costs' => 0.0];
            }
            return ['response' => $output_file, 'success' => true, 'costs' => $costs];
        }
        return ['response' => base64_encode((string) $raw), 'success' => true, 'costs' => $costs];
    }
}

final class ai_typesafe extends aihelper
{
    private const INPUT_TOKEN_COST = 42 / 1_000_000_000;

    public ?string $provider = 'TypeSafe';
    public ?string $title = 'TypeSafe';
    public ?string $name = 'typesafe';
    protected ?string $url = 'https://api.typesafe.ai/v1';
    public ?bool $supports_mcp_remote = false;
    public ?bool $supports_stream = false;

    /**
     * Keep the pinned Jev version available even when the account only lists aliases.
     */
    public function fetchModels(): array
    {
        $names = ['jev-latest', 'jev-preview', 'jev-1.13.0'];
        $native = $this->cachedProviderModels();
        if ($native === [] && $this->model_catalog_status !== 'unauthorized') {
            $this->model_catalog_status = 'offline';
        }
        foreach ($native as $model) {
            if (!in_array($model['name'], $names, strict: true)) {
                $names[] = $model['name'];
            }
        }
        $models = [];
        foreach ($names as $name) {
            $models[] = [
                'name' => $name,
                'context_length' => 64_000,
                'costs' => ['input' => self::INPUT_TOKEN_COST, 'input_cached' => self::INPUT_TOKEN_COST, 'output' => 0],
                'supports_temperature' => false,
                'supports_tools' => false,
                'default' => $name === 'jev-latest'
            ];
        }
        $models = $this->normalizeAndEnrichModels($models);
        // The evaluation endpoint exposes no output-token budget.
        foreach (array_keys($models) as $modelIndex) {
            $models[$modelIndex]['max_output_tokens'] = null;
        }
        return $models;
    }

    /**
     * Let ping distinguish authenticated discovery from the offline catalog.
     */
    public function fetchModelsFromProvider(): array
    {
        if (trim($this->api_key ?? '') === '') {
            return [];
        }
        $result = $this->catalogResponse($this->makeApiCall());
        if (!is_array($result->models ?? null)) {
            return [];
        }
        $models = [];
        foreach ($result->models as $model) {
            if (is_string($model->name ?? null) && $model->name !== '') {
                $models[] = ['name' => $model->name];
            }
        }
        return $models;
    }

    /**
     * Evaluate all questions against the same state without reading or changing chat history.
     *
     * @param list<array<string, mixed>> $questions
     * @throws \InvalidArgumentException
     * @throws \JsonException
     */
    public function evaluate(string|array|object $state, array $questions): array
    {
        if ($questions === [] || !array_is_list($questions)) {
            throw new \InvalidArgumentException('questions must be a non-empty list with a key in each question.');
        }
        if (($this->max_tries ?? 0) < 1 || ($this->timeout ?? 0) < 1) {
            throw new \InvalidArgumentException('max_tries and timeout must be positive.');
        }
        $data = json_decode(
            json_encode(['state' => $state, 'questions' => $questions], JSON_THROW_ON_ERROR),
            flags: JSON_THROW_ON_ERROR
        );
        if (!is_string($data->state) && !is_array($data->state) && !is_object($data->state)) {
            throw new \InvalidArgumentException('state must serialize to a string, object or array.');
        }
        $questionMap = $this->validatedQuestions($data);

        $this->aborted = false;
        $return = ['response' => null, 'success' => false, 'costs' => 0.0, 'aborted' => false];
        if (trim($this->api_key ?? '') === '') {
            $return['response'] = 'TypeSafe API key is required.';
            return $return;
        }
        $args = ['model' => $this->model, 'state' => $data->state, 'questions' => $questionMap];
        $return = $this->requestEvaluation($args, $questionMap, $return);
        $return['aborted'] = $this->aborted;
        if ($this->aborted) {
            $return['response'] = null;
        }
        $this->log(
            ['success' => $return['success'], 'costs' => $return['costs'], 'aborted' => $return['aborted']],
            'typesafe'
        );
        return $return;
    }

    /**
     * Validate each question before making a billable request.
     */
    private function validatedQuestions(object $data): object
    {
        $questionMap = new \stdClass();
        foreach ($data->questions as $question) {
            if (!is_object($question)) {
                throw new \InvalidArgumentException('Each question must contain type and key fields.');
            }
            $key = $question->key ?? null;
            $type = $question->type ?? null;
            if (
                !is_string($key) ||
                trim($key) === '' ||
                str_contains($key, "\0") ||
                property_exists($questionMap, $key)
            ) {
                throw new \InvalidArgumentException('Each question key must be a unique, non-empty string.');
            }
            if (!in_array($type, ['choice', 'score', 'noul'], strict: true)) {
                throw new \InvalidArgumentException('Question type must be choice, score or noul.');
            }
            if (
                array_diff(array_keys(get_object_vars($question)), ['type', 'key', 'instructions', 'criteria']) !== []
            ) {
                throw new \InvalidArgumentException(
                    'Unknown question field. Use type, key, instructions and criteria.'
                );
            }
            if (!$this->isEntry($question->instructions ?? null)) {
                throw new \InvalidArgumentException('instructions must be a string, object, array or null.');
            }
            $criteria = $question->criteria ?? null;
            if (
                $type === 'choice' &&
                (!is_object($criteria) ||
                    count(get_object_vars($criteria)) < 1 ||
                    count(get_object_vars($criteria)) > 255)
            ) {
                throw new \InvalidArgumentException(
                    'choice criteria must be a map of 1 to 255 options to descriptions.'
                );
            }
            if (
                $type === 'score' &&
                (!is_array($criteria) || !array_is_list($criteria) || count($criteria) < 2 || count($criteria) > 10)
            ) {
                throw new \InvalidArgumentException(
                    'score criteria must be an ordered list of 2 to 10 level descriptions.'
                );
            }
            if (
                $type === 'noul' &&
                $criteria !== null &&
                (!is_object($criteria) || array_diff(array_keys(get_object_vars($criteria)), ['true', 'false']) !== [])
            ) {
                throw new \InvalidArgumentException(
                    'noul criteria may only contain the string keys "true" and "false".'
                );
            }
            foreach ($criteria ?? [] as $description) {
                if (!$this->isEntry($description) || ($type === 'score' && $description === null)) {
                    throw new \InvalidArgumentException(
                        $type === 'score'
                            ? 'Each score level must be a string, object or array.'
                            : 'Each criterion must be a string, object, array or null.'
                    );
                }
            }
            unset($question->key);
            $questionMap->{$key} = $question;
        }

        return $questionMap;
    }

    /**
     * Check types, ranges and keys against the submitted questions.
     */
    private function validateAnswers(bool $valid, array &$return, mixed $body, object $questionMap): bool
    {
        if ($valid) {
            $return['model'] = $body->model;
            foreach ($questionMap as $key => $question) {
                $answer = $body->answers->{$key} ?? null;
                $type = $question->type;
                if (!is_object($answer) || ($answer->type ?? null) !== $type) {
                    $valid = false;
                    break;
                }
                if ($type === 'noul') {
                    if (!$this->isProbability($answer->noul ?? null)) {
                        $valid = false;
                        break;
                    }
                    $answer->noul = (float) $answer->noul;
                    continue;
                }
                $options =
                    $type === 'choice'
                        ? array_keys(get_object_vars($question->criteria))
                        : array_keys($question->criteria);
                if (
                    !$this->isProbability($answer->confidence ?? null) ||
                    !is_object($answer->probabilities ?? null) ||
                    count(get_object_vars($answer->probabilities)) !== count($options)
                ) {
                    $valid = false;
                    break;
                }
                if (
                    $type === 'choice' &&
                    (!is_string($answer->choice ?? null) || !property_exists($question->criteria, $answer->choice))
                ) {
                    $valid = false;
                    break;
                }
                if (
                    $type === 'score' &&
                    ((!is_int($answer->score ?? null) && !is_float($answer->score ?? null)) ||
                        !is_finite((float) $answer->score) ||
                        $answer->score < 0 ||
                        $answer->score > count($options) - 1 ||
                        !is_object($answer->legend ?? null) ||
                        count(get_object_vars($answer->legend)) !== count($options))
                ) {
                    $valid = false;
                    break;
                }
                foreach ($options as $option) {
                    if (
                        !$this->isProbability($answer->probabilities->{$option} ?? null) ||
                        ($type === 'score' && !property_exists($answer->legend, (string) $option))
                    ) {
                        $valid = false;
                        break 2;
                    }
                    $answer->probabilities->{$option} = (float) $answer->probabilities->{$option};
                }
                $answer->confidence = (float) $answer->confidence;
                if ($type === 'score') {
                    $answer->score = (float) $answer->score;
                }
            }
        }

        return $valid;
    }

    /**
     * Record usage even when one answer is invalid.
     */
    private function readEvaluation(mixed $body, object $questionMap, array &$return): void
    {
        $validUsage =
            is_int($body->usage->input_tokens ?? null) &&
            $body->usage->input_tokens >= 0 &&
            is_int($body->usage->output_tokens ?? null) &&
            $body->usage->output_tokens >= 0;
        if ($validUsage) {
            $return['input_tokens'] = $body->usage->input_tokens;
            $return['output_tokens'] = $body->usage->output_tokens;
            $return['costs'] = $body->usage->input_tokens * self::INPUT_TOKEN_COST;
        }
        $valid =
            $validUsage &&
            is_object($body) &&
            is_object($body->answers ?? null) &&
            count(get_object_vars($body->answers)) === count(get_object_vars($questionMap)) &&
            is_string($body->model ?? null) &&
            $body->model !== '' &&
            !isset($body->error);
        $valid = $this->validateAnswers($valid, $return, $body, $questionMap);

        $return['success'] = $valid;
        $return['response'] = $valid ? $body->answers : 'Invalid TypeSafe response.';
    }

    /**
     * Observe provider retry delays and support cancellation during the wait.
     */
    private function requestEvaluation(array $args, object $questionMap, array $return): array
    {
        for ($attempt = 1; $attempt <= $this->max_tries; $attempt++) {
            if ($this->shouldAbort()) {
                $this->aborted = true;
                break;
            }
            $response = $this->makeApiCall($args);
            if ($this->aborted) {
                break;
            }
            $status = $response->status;
            $body = $response->result;
            $return['request_id'] = $response->headers['x-typesafe-request-id'][0] ?? null;
            if ($status >= 200 && $status < 300) {
                $this->readEvaluation($body, $questionMap, $return);

                break;
            }
            $detail = is_object($body)
                ? $body->error->message ?? ($body->error ?? ($body->detail ?? ($body->message ?? null)))
                : null;
            if (!is_string($detail)) {
                $detail = $detail !== null ? json_encode($detail) : $response->error;
                $detail = $detail ?: 'Request failed.';
            }
            $detail = str_replace($this->api_key, replace: '***', subject: $detail);
            $return['response'] = 'TypeSafe HTTP ' . $status . ': ' . substr($detail, offset: 0, length: 1000);
            if (
                $attempt === $this->max_tries ||
                (!in_array($status, [0, 408, 429], strict: true) && ($status < 500 || $status > 599))
            ) {
                break;
            }
            $delay = (float) $this->retryBackoffSeconds($attempt, true);
            $retryAfter = $response->headers['retry-after'][0] ?? null;
            $retryAfterMilliseconds = $response->headers['retry-after-ms'][0] ?? null;
            if ($retryAfter !== null) {
                $seconds = match (true) {
                    is_numeric($retryAfter) => (float) $retryAfter,
                    ($date = strtotime($retryAfter)) === false => -1,
                    default => $date - time()
                };

                if ($seconds >= 0) {
                    $delay = $seconds;
                }
            }
            if (is_numeric($retryAfterMilliseconds) && (float) $retryAfterMilliseconds >= 0) {
                $delay = (float) $retryAfterMilliseconds / 1000;
            }
            if ($delay > $this->timeout) {
                break;
            }
            $deadline = microtime(true) + $delay;
            while (microtime(true) < $deadline) {
                if ($this->shouldAbort()) {
                    $this->aborted = true;
                    break;
                }
                usleep((int) min(100_000, max(1, ($deadline - microtime(true)) * 1_000_000)));
            }
            if ($this->aborted) {
                break;
            }
        }

        return $return;
    }

    /**
     * Allow structured rubric entries without interpreting scalar numbers as descriptions.
     */
    private function isEntry(mixed $value): bool
    {
        return $value === null || is_string($value) || is_array($value) || is_object($value);
    }

    /**
     * Accept numeric zero while rejecting booleans and numeric strings from malformed responses.
     */
    private function isProbability(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0 && $value <= 1;
    }

    /**
     * Share authenticated transport between model discovery and stateless evaluation.
     */
    protected function makeApiCall(?array $args = null): object
    {
        $request = __::curl(
            url: rtrim($this->url, characters: '/') . ($args === null ? '/models' : '/systemone'),
            data: $args,
            method: $args === null ? 'GET' : 'POST',
            headers: ['Authorization' => 'Bearer ' . $this->api_key],
            timeout: $this->timeout,
            follow_redirects: false,
            ssl_verify: true,
            prepare_only: true
        );
        if ($this->abort_callback instanceof \Closure) {
            curl_setopt_array($request->handle, [
                CURLOPT_NOPROGRESS => false,
                CURLOPT_XFERINFOFUNCTION => function (): int {
                    if ($this->shouldAbort()) {
                        $this->aborted = true;
                        return 1;
                    }
                    return 0;
                }
            ]);
        }
        $raw = curl_exec($request->handle);
        $request->status = $raw === false ? 0 : curl_getinfo($request->handle, CURLINFO_HTTP_CODE);
        $request->error = curl_error($request->handle);
        $request->result = is_string($raw) ? json_decode($raw) : null;
        unset($request->handle);
        return $request;
    }

    /**
     * Reject free-text generation instead of silently changing the requested operation.
     */
    public function ask(?string $prompt = null, mixed $files = null): array
    {
        throw new \BadMethodCallException('TypeSafe supports evaluate(), not ask().');
    }

    /**
     * Keep the inherited chat entry point unavailable for this provider.
     */
    protected function askThis(
        ?string $prompt = null,
        mixed $files = null,
        bool $add_prompt_to_session = true,
        ?string $prev_output_text = null,
        float $prev_costs = 0.0,
        int $length_continuation_count = 0
    ): array {
        return $this->ask($prompt, $files);
    }

    /**
     * Prevent chat session helpers from accepting evaluation input as a prompt.
     */
    protected function bringPromptInFormat(string $prompt, mixed $files = null): array
    {
        return $this->ask($prompt, $files);
    }

    /**
     * Prevent structured decisions from being appended to a conversation.
     */
    protected function addResponseToSession(mixed $response): void
    {
        $this->ask();
    }
}

class ai_test extends ai_anthropic
{
    public ?string $provider = 'aihelper';

    public ?string $title = 'Test';

    public ?string $name = 'test';

    public ?string $icon = null;

    protected ?string $url = null;

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public array $models = [
        [
            'name' => 'test-model-1',
            'context_length' => 128_000,
            'max_output_tokens' => 16_384,
            'costs' => ['input' => 0, 'input_cached' => 0, 'output' => 0],
            'supports_temperature' => true,
            'supports_tools' => false,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'default' => true,
            'test' => true
        ]
    ];

    public function fetchModelsFromProvider(): array
    {
        return $this->models;
    }

    protected function makeApiCall(?array $args = null): mixed
    {
        static $call_count = 0;
        if ($call_count > 0) {
            $delay = rand(3, max: 7);
            $this->log('simulating pause_turn delay: ' . $delay . ' seconds');
            sleep($delay);
        }
        $call_count++;

        // determine pause_turn behavior based on session history
        $history = self::$sessions[$this->session_id] ?? [];
        $pause_turn_count = 0;
        foreach ($history as $history__value) {
            $role = is_array($history__value) ? $history__value['role'] ?? null : $history__value->role ?? null;
            if ($role === 'assistant') {
                $pause_turn_count++;
            }
        }

        // generate multiple sentences
        $faker = \Faker\Factory::create();
        $sentences = [];
        $num_sentences = rand(2, max: 4);
        for ($sentence__key = 0; $sentence__key < $num_sentences; $sentence__key++) {
            $sentences[] = $faker->sentence(rand(10, max: 25));
        }

        // ensure between 3 and 5 pause_turns are simulated before final end_turn
        $min_required_pause_turns = 3;
        $max_required_pause_turns = 5;
        $max_pause_turns = rand($min_required_pause_turns, $max_required_pause_turns);
        $use_pause_turn = $pause_turn_count < $max_pause_turns;

        // decide which sentence to stop at
        $sentences_to_send = $use_pause_turn ? [array_shift($sentences)] : $sentences;
        $stop_reason = $use_pause_turn ? 'pause_turn' : 'end_turn';

        $mock_text = implode(' ', $sentences_to_send);

        // mock non-streaming response
        if ($this->stream === false) {
            return (object) [
                'result' => (object) [
                    'id' => 'msg_' . uniqid(),
                    'type' => 'message',
                    'role' => 'assistant',
                    'model' => $this->model,
                    'content' => [
                        (object) [
                            'type' => 'text',
                            'text' => $mock_text
                        ]
                    ],
                    'stop_reason' => $stop_reason,
                    'stop_sequence' => null,
                    'usage' => (object) [
                        'input_tokens' => 150,
                        'cache_creation_input_tokens' => 0,
                        'cache_read_input_tokens' => 0,
                        'output_tokens' => 50
                    ]
                ]
            ];
        }

        $this->streamMockMessage($mock_text, $stop_reason);

        return (object) ['result' => (object) []];
    }

    /**
     * Exercise the same event sequence as a streamed provider reply.
     */
    private function streamMockMessage(string $mock_text, string $stop_reason): void
    {
        // mock streaming response by calling stream callback
        $stream_callback = $this->getStreamCallback();
        if ($stream_callback instanceof \Closure) {
            // split mock text into word chunks for streaming simulation
            $words = explode(' ', $mock_text);
            $text_chunks = [];
            for ($words__key = 0; $words__key < count($words); $words__key++) {
                $text_chunks[] = $words__key === 0 ? $words[$words__key] : ' ' . $words[$words__key];
            }

            // simulate streaming chunks from anthropic
            $mock_chunks = [
                "event: message_start\ndata: " .
                json_encode([
                    'type' => 'message_start',
                    'message' => [
                        'id' => 'msg_' . uniqid(),
                        'type' => 'message',
                        'role' => 'assistant',
                        'model' => $this->model,
                        'content' => [],
                        'stop_reason' => null,
                        'stop_sequence' => null,
                        'usage' => [
                            'input_tokens' => 150,
                            'cache_creation_input_tokens' => 0,
                            'cache_read_input_tokens' => 0,
                            'output_tokens' => 1
                        ]
                    ]
                ]) .
                "\n\n",
                "event: content_block_start\ndata: " .
                json_encode([
                    'type' => 'content_block_start',
                    'index' => 0,
                    'content_block' => ['type' => 'text', 'text' => '']
                ]) .
                "\n\n"
            ];

            // add dynamic content_block_delta events for each word chunk with jitter
            foreach ($text_chunks as $text_chunk__value) {
                $mock_chunks[] =
                    "event: content_block_delta\ndata: " .
                    json_encode([
                        'type' => 'content_block_delta',
                        'index' => 0,
                        'delta' => ['type' => 'text_delta', 'text' => $text_chunk__value]
                    ]) .
                    "\n\n";
                usleep(rand(20_000, max: 80_000));
            }

            // add closing events
            $mock_chunks[] =
                "event: message_delta\ndata: " .
                json_encode([
                    'type' => 'message_delta',
                    'delta' => ['stop_reason' => $stop_reason, 'stop_sequence' => null],
                    'usage' => ['output_tokens' => 50]
                ]) .
                "\n\n";
            $mock_chunks[] =
                "event: content_block_stop\ndata: " .
                json_encode([
                    'type' => 'content_block_stop',
                    'index' => 0
                ]) .
                "\n\n";
            $mock_chunks[] = "event: message_stop\ndata: " . json_encode(['type' => 'message_stop']) . "\n\n";

            foreach ($mock_chunks as $mock_chunk__value) {
                $stream_callback($mock_chunk__value);
            }
        }
    }
}

class ai_cliproxyapi extends ai_openrouter
{
    public ?string $provider = 'CLIProxyAPI';
    public ?string $title = 'CLIProxyAPI';
    public ?string $name = 'cliproxyapi';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M3 6.5H16V4.5L21 8L16 11.5V9.5H3Z"/><path d="M21 14.5H8V12.5L3 16L8 19.5V17.5H21Z"/></svg>
    SVG;
    protected ?string $url = 'http://127.0.0.1:8317/v1';

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public function fetchModelsFromProvider(): array
    {
        $models = parent::fetchModelsFromProvider();
        $catalogs = [];
        foreach ($models as $model_key => $model) {
            if (($model['owned_by'] ?? null) === 'antigravity' && !str_starts_with((string) $model['name'], 'gemini')) {
                unset($models[$model_key]);
                continue;
            }
            $models[$model_key] += $this->openAiReleaseMetadata($model['name']);
            $owner = match ($model['owned_by'] ?? '') {
                'codex' => 'openai',
                'claude' => 'anthropic',
                'gemini', 'antigravity' => 'google',
                default => $model['owned_by'] ?? ''
            };
            if ($owner !== '') {
                $catalogs[$owner] ??= array_column($this->fetchModelsDevProvider($owner), null, 'name');
                $metadata = $catalogs[$owner][$model['name']] ?? [];
                unset($metadata['default'], $metadata['test']);
                $models[$model_key] += $metadata;
            }
            $models[$model_key]['supports_tools'] ??= true;
            // anthropic models reject `temperature`
            if (str_starts_with((string) $model['name'], 'claude')) {
                $models[$model_key]['supports_temperature'] = false;
            }
            // the gateway serves the image endpoint of the subscription account
            if (str_starts_with((string) $model['name'], 'gpt-image')) {
                $models[$model_key]['supports_text_to_image'] = true;
                $models[$model_key]['supports_tools'] = false;
            }
            if (in_array($model['name'], ['gpt-6.1-sol', 'gpt-6-astra'], strict: true)) {
                $models[$model_key]['context_length'] = 1_050_000;
                $models[$model_key]['max_output_tokens'] = 128_000;
                $models[$model_key]['costs'] = ['input' => 0.000_01, 'input_cached' => 0.000_001, 'output' => 0.000_05];
                $models[$model_key]['supports_image_to_text'] = true;
                $models[$model_key]['supports_temperature'] = false;
                $models[$model_key]['supports_effort'] = true;
                $models[$model_key]['efforts'] = ['low', 'medium', 'high', 'xhigh', 'max'];
            }
            if (!isset($models[$model_key]['supports_effort']) && str_starts_with((string) $model['name'], 'gpt-5')) {
                $models[$model_key]['supports_effort'] = true;
                $models[$model_key]['efforts'] = $this->getEffortValues();
            }
        }
        return $models;
    }

    protected function modifyArgs(?array $args): ?array
    {
        $args = $this->modifyArgsLocal($args);
        if ($this->effort !== null) {
            $args['reasoning'] = ['effort' => $this->effort];
        }
        return $args;
    }

    public function ping(): bool
    {
        try {
            $response = __::curl(
                url: $this->url . '/models',
                method: 'GET',
                headers: ['Authorization' => 'Bearer ' . $this->api_key],
                timeout: 30
            );
            $this->catalogResponse($response);
            return ($response->status ?? 0) >= 200 && ($response->status ?? 0) < 300;
        } catch (\Exception) {
            return false;
        }
    }
}

final class HarnessStore
{
    public const ANTIGRAVITY_UNIFIED = 'antigravity-oauth-token-unified';
    private const CREDENTIAL_FILES = [
        'auth.json',
        '.env',
        '.credentials.json',
        'antigravity-oauth-token',
        self::ANTIGRAVITY_UNIFIED,
        self::ANTIGRAVITY_UNIFIED . '-session'
    ];

    /** @var array<string, string> */
    private array $links = [];

    /** @var array<string, string> */
    private array $versions = [];

    private bool $isolated = false;

    /**
     * Run filesystem operations on the harness host when it is reached over SSH.
     */
    public function __construct(private ?\Closure $remoteCommand = null) {}

    /**
     * Recover interrupted writes before exposing the shared profile to a new run.
     *
     * @param string[] $directories
     * @param array<string, string> $links
     */
    public function prepare(array $directories, array $links): void
    {
        foreach ($links as $link => $target) {
            if (basename($target) === self::ANTIGRAVITY_UNIFIED) {
                $links[$link . '-session'] = $target . '-session';
            }
        }
        $this->links = array_merge($this->links, $links);
        if ($this->remoteCommand instanceof \Closure) {
            $paths = implode(' ', array_map('escapeshellarg', $directories));
            ($this->remoteCommand)('umask 077; mkdir -p ' . $paths . ' && chmod 700 ' . $paths);
        }
        if (!($this->remoteCommand instanceof \Closure)) {
            foreach ($directories as $directory) {
                if (
                    !is_dir($directory) &&
                    !mkdir($directory, permissions: 0o700, recursive: true) &&
                    !is_dir($directory)
                ) {
                    throw new \RuntimeException('harness: failed to create ' . $directory);
                }
                chmod($directory, permissions: 0o700);
            }
        }
        foreach ($links as $link => $target) {
            $this->synchronize($link, $target, recover: true);
        }
    }

    /**
     * Publish atomic CLI rewrites without overwriting a newer login or refresh.
     */
    public function persist(): void
    {
        foreach ($this->links as $link => $target) {
            $this->synchronize($link, $target, recover: false);
        }
    }

    /**
     * Keep in-place CLI writers away from the shared credential file as well.
     */
    public function isolateAuthentication(): void
    {
        $this->isolated = true;
        $this->persist();
    }

    /**
     * Compare the generation read by this run, then replace the shared file atomically.
     */
    private function synchronize(string $link, string $target, bool $recover): void
    {
        [$current, $contents, $newer, $older, $linked, $generation] = $this->storeSnapshot($link, $target);
        $tracked = preg_match('/^[a-f0-9]{64}$/D', $generation) === 1;
        if (!array_key_exists($link, $this->versions) && $tracked) {
            $this->versions[$link] = $generation;
        }
        $version = hash('sha256', $current ?? '');
        $replica = $this->isolated && in_array(basename($target), self::CREDENTIAL_FILES, strict: true);
        if ($linked && !$replica) {
            $this->versions[$link] = $version;
            return;
        }
        if (
            $replica &&
            !$linked &&
            hash('sha256', $contents ?? '') === ($this->versions[$link] ?? null) &&
            $version === ($this->versions[$link] ?? null)
        ) {
            return;
        }
        if (!$recover && !$linked && ($contents === null || trim($contents) === '')) {
            return;
        }
        $publish =
            $contents !== null &&
            trim($contents) !== '' &&
            (!$older || $tracked) &&
            ($recover && !$replica && !array_key_exists($link, $this->versions)
                ? $newer
                : ($this->versions[$link] ?? null) === $version);
        $currentAuth = json_decode($current ?? '', associative: true);
        $nextAuth = json_decode($contents ?? '', associative: true);
        if (
            in_array(basename($target), self::CREDENTIAL_FILES, strict: true) &&
            is_array($currentAuth) &&
            !is_array($nextAuth) &&
            !$recover &&
            !$linked
        ) {
            return;
        }
        $publish = $this->shouldPublishTokens($currentAuth, $nextAuth, $publish);
        if ($this->remoteCommand instanceof \Closure) {
            $this->commitRemoteStore($contents, $link, $target, $replica, $version, $publish);
            return;
        }
        $this->commitLocalStore($target, $replica, $link, $version, $contents, $publish, $current);
    }

    /**
     * Read both copies and their shared generation before deciding which to publish.
     */
    private function storeSnapshot(string $link, string $target): array
    {
        clearstatcache();
        $current = null;
        $contents = null;
        $newer = false;
        $older = false;
        $linked = false;
        $generation = '';
        if (!($this->remoteCommand instanceof \Closure)) {
            $linked = is_link($link) && readlink($link) === $target;
            $current = is_file($target) ? (string) file_get_contents($target) : null;
            if (!$linked && !is_link($link) && is_file($link)) {
                $contents = (string) file_get_contents($link);
                $newer = !is_file($target) || filemtime($link) > filemtime($target);
                $older = is_file($target) && filemtime($link) < filemtime($target);
            }
            if (!$linked && !is_link($link) && file_exists($link) && !is_file($link)) {
                throw new \RuntimeException('harness: refusing to replace ' . $link);
            }
            if (is_file($link . '.aihelper-version')) {
                $generation = trim((string) file_get_contents($link . '.aihelper-version'));
            }
        }
        if ($this->remoteCommand instanceof \Closure) {
            $quotedLink = escapeshellarg($link);
            $quotedTarget = escapeshellarg($target);
            $snapshot = ($this->remoteCommand)(
                'link=' .
                    $quotedLink .
                    '; target=' .
                    $quotedTarget .
                    '; ' .
                    'if [ -L "$link" ] && [ "$(readlink "$link")" = "$target" ]; then printf L; ' .
                    'elif [ -f "$link" ] && [ ! -L "$link" ]; then printf F; ' .
                    'elif [ -e "$link" ] && [ ! -L "$link" ]; then exit 1; else printf M; fi; ' .
                    '[ "$link" -nt "$target" ] && printf N; [ "$target" -nt "$link" ] && printf O; ' .
                    'printf :; if [ -f "$target" ]; then base64 < "$target" | tr -d "\\r\\n"; fi; ' .
                    'printf :; if [ -f "$link" ] && [ ! -L "$link" ]; then base64 < "$link" | tr -d "\\r\\n"; fi; ' .
                    'printf :; if [ -f "$link.aihelper-version" ]; then cat "$link.aihelper-version"; fi'
            );
            [$flags, $encodedCurrent, $encodedContents, $generation] = explode(':', $snapshot, limit: 4);
            $linked = str_contains($flags, 'L');
            $newer = str_contains($flags, 'N');
            $older = str_contains($flags, 'O');
            $current = $encodedCurrent === '' ? null : base64_decode($encodedCurrent, strict: true);
            $contents = str_contains($flags, 'F') ? base64_decode($encodedContents, strict: true) : null;
            if ($current === false || $contents === false) {
                throw new \RuntimeException('harness: failed to read store snapshot.');
            }
        }

        return [$current, $contents, $newer, $older, $linked, $generation];
    }

    /**
     * Never replace a more recent credential with an older one.
     */
    private function shouldPublishTokens(mixed $currentAuth, mixed $nextAuth, bool $publish): bool
    {
        foreach (['claudeAiOauth', 'tokens', 'token'] as $key) {
            $previous = $currentAuth[$key] ?? null;
            $next = $nextAuth[$key] ?? null;
            if (!is_array($previous) && !is_array($next)) {
                continue;
            }
            $accessToken = $next['accessToken'] ?? ($next['access_token'] ?? null);
            $refreshToken = $next['refreshToken'] ?? ($next['refresh_token'] ?? null);
            $previousRefresh = $previous['refreshToken'] ?? ($previous['refresh_token'] ?? null);
            if (
                !is_string($accessToken) ||
                $accessToken === '' ||
                (($previousRefresh !== null || $refreshToken !== null) &&
                    (!is_string($refreshToken) || $refreshToken === ''))
            ) {
                $publish = false;
            }
            $expiry = [];
            foreach ([$previous, $next] as $tokens) {
                $expiresAt = $tokens['expiresAt'] ?? ($tokens['expiry'] ?? null);
                if ($key === 'tokens') {
                    $parts = explode('.', (string) ($tokens['access_token'] ?? ''));
                    $claims = json_decode(
                        (string) base64_decode(strtr($parts[1] ?? '', ['-' => '+', '_' => '/']), strict: true),
                        associative: true
                    );
                    $expiresAt = $claims['exp'] ?? $expiresAt;
                }
                $expiry[] = is_numeric($expiresAt) ? (float) $expiresAt : strtotime((string) $expiresAt);
            }
            if ($expiry[0] !== false && $expiry[1] !== false && $expiry[1] < $expiry[0]) {
                $publish = false;
            }
        }

        return $publish;
    }

    /**
     * Check the generation again while holding the local lock.
     */
    private function commitLocalStore(
        string $target,
        bool $replica,
        string $link,
        string $version,
        ?string $contents,
        bool $publish,
        ?string $current
    ): void {
        $user = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        $locks = sys_get_temp_dir() . '/aihelper-store-' . $user;
        if (
            (!is_dir($locks) && !mkdir($locks, permissions: 0o700) && !is_dir($locks)) ||
            is_link($locks) ||
            fileowner($locks) !== $user
        ) {
            throw new \RuntimeException('harness: failed to create the shared store lock directory.');
        }
        chmod($locks, permissions: 0o700);
        $lockPath = $locks . '/' . hash('sha256', $target) . '.lock';
        $lock = fopen($lockPath, mode: 'c');
        if ($lock === false) {
            throw new \RuntimeException('harness: failed to lock the shared store.');
        }
        chmod($lockPath, permissions: 0o600);
        $temporary = null;
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('harness: failed to lock the shared store.');
            }
            clearstatcache();
            if (
                (!$replica && is_link($link) && readlink($link) === $target) ||
                (is_file($target) ? hash_file('sha256', $target) : hash('sha256', data: '')) !== $version ||
                ($contents !== null && (!is_file($link) || hash_file('sha256', $link) !== hash('sha256', $contents)))
            ) {
                return;
            }
            if ($publish) {
                $temporary = tempnam(dirname($target), prefix: '.aihelper-');
                if (
                    $temporary === false ||
                    file_put_contents($temporary, $contents) !== strlen($contents) ||
                    !chmod($temporary, permissions: 0o600) ||
                    !rename($temporary, $target)
                ) {
                    throw new \RuntimeException('harness: failed to persist the shared store.');
                }
            }
            if (!$replica || !$publish) {
                $temporary = tempnam(dirname($link), prefix: '.aihelper-');
                if ($temporary === false) {
                    throw new \RuntimeException('harness: failed to prepare ' . $link);
                }
                $prepared = $replica
                    ? file_put_contents($temporary, $current ?? '') === strlen($current ?? '') &&
                        chmod($temporary, permissions: 0o600)
                    : unlink($temporary) && symlink($target, $temporary);
                if (!$prepared || !rename($temporary, $link)) {
                    throw new \RuntimeException('harness: failed to link ' . $link);
                }
            }
            $nextVersion = $publish ? hash('sha256', $contents) : $version;
            if ($replica) {
                $this->writeGeneration($link, $nextVersion);
            }
            $this->versions[$link] = $nextVersion;
        } finally {
            if (is_string($temporary) && (is_link($temporary) || is_file($temporary))) {
                unlink($temporary);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Publish under the same remote lock as the version check.
     */
    private function commitRemoteStore(
        ?string $contents,
        string $link,
        string $target,
        bool $replica,

        string $version,
        bool $publish
    ): void {
        $digest =
            'digest() { if command -v sha256sum >/dev/null 2>&1; then sha256sum; else shasum -a 256; fi | cut -d " " -f 1; }; ';
        $sourceVersion = hash('sha256', $contents ?? '');
        $committed = ($this->remoteCommand)(
            'umask 077; link=' .
                escapeshellarg($link) .
                '; target=' .
                escapeshellarg($target) .
                '; ' .
                'locks="${TMPDIR:-/tmp}/aihelper-store-$(id -u)"; mkdir -p "$locks" && ' .
                '[ ! -L "$locks" ] && [ -O "$locks" ] && chmod 700 "$locks" || exit 1; ' .
                $digest .
                '( flock -w 5 9 || exit 1; ' .
                (!$replica ? '[ ! -L "$link" ] || [ "$(readlink "$link")" != "$target" ] || exit 0; ' : '') .
                '[ ! -f "$target" ] && current="$(printf "" | digest)" || current="$(digest < "$target")"; ' .
                '[ "$current" = ' .
                escapeshellarg($version) .
                ' ] || exit 0; ' .
                ($contents !== null
                    ? '[ "$(digest < "$link")" = ' . escapeshellarg($sourceVersion) . ' ] || exit 0; '
                    : '') .
                ($publish
                    ? 'temporary=$(mktemp "$target.aihelper.XXXXXX") || exit 1; ' .
                        'trap \'rm -f "$temporary"\' EXIT; ' .
                        'cat "$link" > "$temporary" && chmod 600 "$temporary" || exit 1; ' .
                        '[ "$(digest < "$temporary")" = ' .
                        escapeshellarg($sourceVersion) .
                        ' ] || exit 0; ' .
                        'if [ -f "$target" ]; then [ "$(digest < "$target")" = "$current" ] || exit 0; ' .
                        'else [ "$current" = "$(printf "" | digest)" ] || exit 0; fi; ' .
                        'mv -f "$temporary" "$target" || exit 1; '
                    : '') .
                ($replica && $publish
                    ? ''
                    : 'temporary=$(mktemp "$link.aihelper.XXXXXX") || exit 1; ' .
                        'trap \'rm -f "$temporary"\' EXIT; ' .
                        ($replica
                            ? 'if [ -f "$target" ]; then cat "$target" > "$temporary"; else printf "" > "$temporary"; fi; ' .
                                '[ "$(digest < "$temporary")" = "$current" ] && chmod 600 "$temporary" || exit 1; '
                            : 'rm -f "$temporary" && ln -s "$target" "$temporary" || exit 1; ') .
                        'if [ -L "$link" ] && [ -d "$link" ]; then rm -f "$link" || exit 1; fi; ' .
                        'mv -f "$temporary" "$link" || exit 1; ') .
                'printf %s ' .
                escapeshellarg($publish ? hash('sha256', $contents) : $version) .
                '; ' .
                ') 9>"$locks/' .
                hash('sha256', $target) .
                '.lock"'
        );
        if ($committed !== '') {
            if ($replica) {
                $this->writeGeneration($link, $committed);
            }
            $this->versions[$link] = $committed;
        }
    }

    /**
     * Retain the comparison baseline across crashes, including same-second token rotations.
     */
    private function writeGeneration(string $link, string $generation): void
    {
        $path = $link . '.aihelper-version';
        if ($this->remoteCommand instanceof \Closure) {
            ($this->remoteCommand)(
                'umask 077; path=' .
                    escapeshellarg($path) .
                    '; ' .
                    'temporary=$(mktemp "$path.XXXXXX") || exit 1; trap \'rm -f "$temporary"\' EXIT; ' .
                    'printf %s ' .
                    escapeshellarg($generation) .
                    ' > "$temporary" && ' .
                    'chmod 600 "$temporary" && mv -f "$temporary" "$path"'
            );
            return;
        }
        $temporary = tempnam(dirname($path), prefix: '.aihelper-generation-');
        try {
            if (
                $temporary === false ||
                file_put_contents($temporary, $generation) !== strlen($generation) ||
                !chmod($temporary, permissions: 0o600) ||
                !rename($temporary, $path)
            ) {
                throw new \RuntimeException('harness: failed to persist the credential generation.');
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}

final class HarnessRun
{
    public mixed $nativeEventProcess = null;
    public array $nativeEventPipes = [];
    public bool $nativeEventAttempted = false;
    public ?int $exit_code = null;
    public ?float $drain_until = null;
    public ?float $stopDeadline = null;
    public ?string $stopReason = null;

    /**
     * Keep process handles local to one invocation.
     */
    public function __construct(public mixed $process, public int $pid, public array $pipes) {}
}

final class HarnessStream
{
    public string $nativeEventBuffer = '';
    public string $buffer = '';
    public string $errors = '';
    public array $stderrEntries = [];
    public int $last_activity_at;
    public float $last_heartbeat_at;
    public float $last_store_sync_at = 0.0;

    /**
     * Start both clocks after the prompt has been submitted.
     */
    public function __construct(public \Closure $redact, public string $harnessLabel)
    {
        $this->last_activity_at = time();
        $this->last_heartbeat_at = microtime(true);
    }
}

trait HarnessProcess
{
    protected array $harness_files = [];

    protected ?float $harness_costs = null;

    protected ?int $harness_exit_code = null;

    protected ?string $harness_run_id = null;

    protected ?string $harness_remote_pid_file = null;

    protected array $payload_files = [];
    protected ?HarnessStore $harness_store = null;
}

trait HarnessEvents
{
    protected array $hidden_harness_tool_ids = [];

    protected array $hidden_harness_stream_tool_ids = [];

    protected bool $harness_stdin_open = false;

    protected bool $harness_turn_complete = false;

    protected ?float $harness_turn_complete_at = null;

    /** @var array<string, float> */
    protected array $harness_background_tasks = [];
}

trait HarnessSteering
{
    protected string|array|null $harness_steer_pending = null;
    protected ?string $harness_steer_id = null;
    protected array $harness_steer_inflight = [];
    protected bool $harness_accepts_steering = true;
}

/**
 * Base for the local agentic CLI harnesses.
 *
 * Unlike every other provider these do not call a chat completion endpoint:
 * they drive a local CLI process that owns its own system prompt, tool
 * execution and conversation history. Only the newest user turn is handed
 * over. Continuity either follows the latest workdir session or an explicitly
 * supplied native session ID, which keeps the same conversation resumable by
 * hand from a terminal.
 */
abstract class ai_harness extends ai_anthropic
{
    use HarnessProcess, HarnessEvents, HarnessSteering;
    use ProfileModelCatalog;

    private const MODEL_CATALOG_FILES = [
        'claude' => ['.credentials.json', 'settings.json'],
        'codex' => ['auth.json', 'config.toml'],
        'pi' => ['auth.json', 'settings.json', 'models.json'],
        'hermes' => ['auth.json', '.env', 'config.yaml'],
        'opencode' => ['auth.json'],
        'antigravity' => [
            'antigravity-oauth-token',
            HarnessStore::ANTIGRAVITY_UNIFIED,
            HarnessStore::ANTIGRAVITY_UNIFIED . '-session'
        ]
    ];

    protected const STOP_GRACE_SECONDS = 10;

    protected bool $harness_empty_response_allowed = false;

    public ?bool $supports_mcp_remote = false;

    public ?bool $supports_stream = true;

    public ?bool $is_harness = true;

    public ?bool $isolate_harness_config = true;

    protected ?string $user_home = null;

    abstract protected function binaryName(): string;

    /**
     * Whether stdin stays open for the whole turn so follow-up input can be
     * written into it. Only harnesses that read a stream rather than a single
     * prompt may say yes.
     */
    protected function harnessKeepsStdinOpen(): bool
    {
        return false;
    }

    /**
     * Request native cleanup before terminating a harness process.
     */
    protected function requestHarnessStop(array $pipes): bool
    {
        return false;
    }

    /**
     * Whether this harness can take a message into the turn that is running.
     * Only then is the input callback polled; a transport write is not a receipt.
     */
    protected function harnessSupportsSteering(): bool
    {
        return false;
    }

    /**
     * Hand the initial prompt to the freshly spawned process.
     */
    protected function harnessStart(array $pipes, string $prompt): void
    {
        fwrite($pipes[0], $this->harnessInput($prompt));
    }

    /**
     * Whether closing stdin can leave the process alive after its final turn.
     */
    protected function harnessOutlivesTurn(): bool
    {
        return false;
    }

    /**
     * Deliver a follow-up message to the running turn over its stdin.
     */
    protected function harnessSteer(array $pipes, string $message): bool
    {
        if (!is_resource($pipes[0])) {
            return false;
        }
        fwrite($pipes[0], $this->harnessInput($message));
        return true;
    }

    /**
     * Settle an identified follow-up at most once.
     */
    protected function steeringReceipt(string $id, string $status): void
    {
        if (!isset($this->harness_steer_inflight[$id])) {
            return;
        }
        unset($this->harness_steer_inflight[$id]);
        try {
            $this->steering_receipt_callback?->__invoke($id, $status);
        } catch (\Throwable) {
            $this->log($id, 'harness steering receipt callback failed');
        }
    }

    /**
     * Events a harness already consumed off the stream itself — for instance
     * during a protocol handshake — so the loop can still run them through
     * handleEvent in order.
     */
    protected function harnessPendingEvents(): array
    {
        return [];
    }

    /**
     * Build the process arguments for a single turn.
     */
    abstract protected function buildArgs(): array;

    /**
     * Consume one decoded harness event: emit anthropic streaming chunks
     * through $emit and fill the mimicked non-stream result.
     */
    abstract protected function handleEvent(array $event, object $result, ?\Closure $emit): void;

    /**
     * Reset provider-specific state before observing an additional native event source.
     */
    protected function resetNativeEventStream(): void {}

    /**
     * Provide a sidecar command when the primary CLI omits internally continued turns.
     *
     * @return array<int, string>|null
     */
    protected function nativeEventCommand(): ?array
    {
        return null;
    }

    /**
     * Merge one sidecar event into the same canonical response and live transcript.
     */
    protected function handleNativeEvent(array $event, object $result, ?\Closure $emit): void
    {
        $this->handleEvent($event, $result, $emit);
    }

    /**
     * Publish the native identifier before a long-running harness turn can fail.
     */
    protected function emitHarnessSession(?\Closure $emit, string $sessionId): void
    {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            return;
        }
        $this->cli_session_id = $sessionId;
        $this->emitAnthropicEvent($emit, [
            'type' => 'harness_session',
            'session_id' => $sessionId
        ]);
    }

    /**
     * Map native lifecycle events in the provider that owns their protocol.
     */
    abstract protected function emitHarnessLifecycleEvent(array $event): void;

    public function fetchModelsFromProvider(): array
    {
        $claude = $this instanceof ai_claudecode;
        $fallback = get_class_vars(static::class)['models'];
        $tool = $this->binaryName();
        $custom = $claude && ($this->api_key !== null || $this->url !== null);
        $rows = [];
        if ($custom) {
            $rows = parent::fetchModelsFromProvider();
        }
        if (!$custom && $this->resolveBinary() !== null) {
            try {
                $home = $this->harnessAuthStore($tool) ?? rtrim($this->userHome(), characters: '/') . '/.' . $tool;
                $output = $this->probeCliProfile(
                    $tool . '-models',
                    $home,
                    $home . ($claude ? '/.credentials.json' : '/auth.json')
                );
            } catch (\RuntimeException) {
                $output = null;
            }
            $listing = json_decode((string) $output)->models ?? [];
            if ($claude) {
                foreach (explode("\n", (string) $output) as $line) {
                    $event = json_decode($line);
                    if (($event->response->request_id ?? null) === 'catalog') {
                        $listing = $event->response->response->models ?? [];
                        break;
                    }
                }
            }
            foreach ($listing as $item) {
                $id = $claude ? $item->resolvedModel ?? ($item->value ?? null) : $item->slug ?? null;
                if (!is_string($id) || $id === '' || $id === 'default' || ($item->visibility ?? 'list') !== 'list') {
                    continue;
                }
                $row = ['name' => $id, 'supports_temperature' => false] + $this->providerModelMetadata($item);
                if (isset($item->supported_reasoning_levels)) {
                    $row['efforts'] = array_values(
                        array_intersect(
                            $this->getEffortValues(),
                            array_column($item->supported_reasoning_levels, 'effort')
                        )
                    );
                    $row['supports_effort'] = $row['efforts'] !== [];
                }
                $rows[] = $row;
            }
        }
        if ($rows === []) {
            if ($custom) {
                return [];
            }
            $this->model_catalog_status = 'offline';
            return $fallback;
        }
        $known = array_column($fallback, null, 'name');
        $public = array_column($this->fetchModelsDevProvider($claude ? 'anthropic' : 'openai'), null, 'name');
        $models = $custom || $this->cli_auth_home !== null ? [] : $known;
        foreach ($rows as $row) {
            $name = $row['name'];
            $metadata = $public[$name] ?? [];
            unset($metadata['default'], $metadata['test']);
            $models[$name] = $row + ($known[$name] ?? []) + $metadata;
        }
        if (!in_array(true, array_column($models, 'default'), strict: true)) {
            $models[array_key_first($models)]['default'] = true;
        }
        return array_values($models);
    }

    public function ping(): bool
    {
        if (!$this->isRemote()) {
            return $this->resolveBinary() !== null;
        }
        $probe = array_merge($this->sshCommand(), [
            $this->remoteShell('command -v ' . escapeshellarg($this->binaryName()) . ' >/dev/null')
        ]);
        exec(implode(' ', array_map('escapeshellarg', $probe)) . ' 2>/dev/null', $output, $status);
        return $status === 0;
    }

    /**
     * Both clis install outside the default PATH — the native installer uses
     * ~/.local/bin, npm uses nvm. The shell init that would add them only runs
     * for interactive shells, so a bare shell (ssh command, php-fpm, cron)
     * sees neither and would wrongly report the binary as missing.
     */
    protected function shellPrelude(): string
    {
        // sourcing nvm only sets a PATH when a default alias exists, so npm-global clis
        // (codex) stay invisible over ssh — the newest installed version is added directly
        return 'export PATH="$HOME/.opencode/bin:$HOME/.local/bin:$PATH"; ' .
            'if [ -r "$HOME/.nvm/nvm.sh" ]; then . "$HOME/.nvm/nvm.sh" >/dev/null 2>&1; fi; ' .
            'nvm_bin=$(ls -d "$HOME"/.nvm/versions/node/*/bin 2>/dev/null | sort -V | tail -1); ' .
            '[ -n "$nvm_bin" ] && export PATH="$PATH:$nvm_bin"; ';
    }

    protected function remoteShell(string $command): string
    {
        return $this->shellPrelude() . $command;
    }

    /**
     * Registry package and self-update command of this cli, null without one.
     *
     * @return array{package: string, command: string}|null
     */
    protected function harnessUpdate(): ?array
    {
        return null;
    }

    /**
     * Keep the cli current before the harness starts.
     *
     * None of the clis updates itself in a non-interactive session, so an
     * environment that is not rebuilt drifts until a release breaks the
     * protocol. The check runs at most hourly and only a real version
     * difference pays for an install — the turn waits for it, because a
     * harness started on the stale version is the turn that fails.
     */
    protected function runHarnessUpdate(): void
    {
        $script = $this->harnessUpdateScript();
        if ($script === '') {
            return;
        }
        $command = $this->isRemote()
            ? array_merge($this->sshCommand(), [$this->remoteShell($script)])
            : ['bash', '-c', $this->shellPrelude() . $script];
        $process = proc_open(
            $command,
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('harness: failed to prepare ' . $this->binaryName() . ' update');
        }
        $status = proc_close($process);
        if ($status !== 0) {
            throw new \RuntimeException(
                'harness: ' . $this->binaryName() . ' update preparation failed (exit ' . $status . ')'
            );
        }
    }

    protected function harnessUpdateScript(): string
    {
        $update = $this->harnessUpdate();
        if ($update === null) {
            return '';
        }
        $stamp = '"$HOME/.cache/aihelper/update-' . $this->binaryName() . '"';
        $binary = $this->binaryName();
        $semver = '[0-9]+\\.[0-9]+\\.[0-9]+';
        return '( stamp=' .
            $stamp .
            '; mkdir -p "${stamp%/*}" 2>/dev/null || exit 1; ' .
            '( flock -w 360 9 || exit 75; ' .
            // another worker may have refreshed it while this one waited
            '[ -n "$(find "$stamp" -newermt "-1 hour" 2>/dev/null)" ] && exit 0; ' .
            'touch "$stamp"; ' .
            'installed=$(timeout 10 ' .
            $binary .
            ' --version 2>/dev/null | grep -oE "' .
            $semver .
            '" | head -1); ' .
            'available=$(curl -sf --max-time 10 https://registry.npmjs.org/' .
            $update['package'] .
            '/latest 2>/dev/null' .
            ' | grep -oE \'"version":"' .
            $semver .
            '"\' | head -1 | grep -oE "' .
            $semver .
            '"); ' .
            '[ -n "$installed" ] && [ -n "$available" ] && [ "$installed" != "$available" ] && ' .
            // the cli shells out to npm, and a bare shell can pair a node with an
            // npm from a different install — putting the cli first makes them match
            'PATH="$(dirname "$(command -v ' .
            $binary .
            ')"):$PATH" ' .
            // a hung package manager must not hold the turn forever
            'timeout 300 ' .
            $update['command'] .
            ' >>"$stamp.log" 2>&1; ' .
            'exit 0; ) 9>"$stamp.lock" >>"$stamp.log" 2>&1; ' .
            ') </dev/null >/dev/null 2>&1; ';
    }

    /**
     * The harness runs its own tool loop, so the local one of the parent must
     * stay dormant — an empty tool list keeps mcp_servers_tools_map empty.
     */
    protected function buildLocalToolsArgs(
        string $schema_key = 'parameters',
        bool $wrap_function_type = false,
        array $strip_schema_keys = []
    ): array {
        return [];
    }

    /**
     * The harness reports the effective price of the turn, so the token price
     * table of the parent would only ever be an approximation.
     */
    protected function addCosts(mixed $response, array &$return): void
    {
        if ($this->harness_costs === null) {
            parent::addCosts($response, $return);
            return;
        }
        $return['costs'] += round($this->harness_costs, precision: 5);
        if (!isset($return['output_tokens'])) {
            $return['output_tokens'] = 0;
        }
        $return['output_tokens'] += (int) ($response?->result?->usage->output_tokens ?? 0);
    }

    protected function resolveBinary(): ?string
    {
        if ($this->isRemote()) {
            return $this->binaryName();
        }
        $found = trim(
            (string) shell_exec(
                $this->shellPrelude() . 'command -v ' . escapeshellarg($this->binaryName()) . ' 2>/dev/null'
            )
        );
        return $found !== '' && is_executable($found) ? $found : null;
    }

    protected function workspace(): string
    {
        $dir = $this->workdir;
        if ($dir === null || trim($dir) === '') {
            $dir =
                sys_get_temp_dir() .
                '/aihelper-harness/' .
                preg_replace('/[^a-zA-Z0-9_\-]/', replacement: '_', subject: (string) $this->session_id);
        }
        $dir = rtrim($dir, characters: '/');
        if ($this->isRemote()) {
            return $dir;
        }
        if (!is_dir($dir) && !mkdir($dir, permissions: 0o777, recursive: true) && !is_dir($dir)) {
            throw new \RuntimeException('harness: failed to create workspace ' . $dir);
        }
        return $dir;
    }

    // a single exec argument cannot exceed MAX_ARG_STRLEN (128 KiB on linux) and a remote
    // run squeezes the whole invocation into one of them, so system prompts and mcp configs
    // travel as files. never the workdir: that one belongs to the user's project
    protected function payloadFile(string $name, string $content): string
    {
        $path =
            rtrim(sys_get_temp_dir(), characters: '/') .
            '/aihelper-payload/' .
            preg_replace('/[^a-zA-Z0-9_\-]/', replacement: '_', subject: (string) $this->session_id) .
            '/' .
            $name;
        // a name may carry a subdirectory, so the parent is what has to exist
        $dir = dirname($path);
        $contentHash = hash('sha256', $content);
        if (($this->payload_files[$path] ?? null) === $contentHash) {
            return $path;
        }
        // an mcp config carries bearer tokens, so nothing here may be world readable
        if (!$this->isRemote()) {
            if (!is_dir($dir) && !mkdir($dir, permissions: 0o700, recursive: true) && !is_dir($dir)) {
                throw new \RuntimeException('harness: failed to create payload directory ' . $dir);
            }
            if (file_put_contents($path, $content) === false) {
                throw new \RuntimeException('harness: failed to write ' . $path);
            }
            chmod($path, permissions: 0o600);
            $this->payload_files[$path] = $contentHash;
            return $path;
        }
        $this->remoteCommand(
            'umask 077 && mkdir -p ' . escapeshellarg($dir) . ' && cat > ' . escapeshellarg($path),
            $content,
            'transfer ' . $name
        );
        $this->payload_files[$path] = $contentHash;
        return $path;
    }

    // every cli discovers skills from its own directory layout, so the caller only hands
    // over name => SKILL.md pairs and each harness places them where its binary looks.
    // returns the directory holding the skill folders, or null when there are none
    protected function placeSkills(string $prefix): ?string
    {
        $dir = null;
        foreach ($this->cli_skills as $skills__key => $skills__value) {
            $name = preg_replace('/[^a-z0-9_-]/', replacement: '', subject: strtolower((string) $skills__key));
            if ($name === '' || trim((string) $skills__value) === '') {
                continue;
            }
            $dir = dirname(dirname($this->payloadFile($prefix . '/' . $name . '/SKILL.md', (string) $skills__value)));
        }
        return $dir;
    }

    protected function remoteCommand(string $command, string $stdin, string $description): void
    {
        $this->captureRemoteCommand($command, $stdin, $description);
    }

    /**
     * Keep credential snapshots inside the caller instead of writing them to logs.
     */
    protected function captureRemoteCommand(string $command, string $stdin, string $description): string
    {
        $process = proc_open(
            array_merge($this->sshCommand(), [$command]),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('harness: failed to ' . $description);
        }
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new \RuntimeException(
                'harness: failed to ' . $description . ': ' . (trim((string) $error) ?: 'unknown SSH error')
            );
        }
        return (string) $output;
    }

    protected function isRemote(): bool
    {
        return $this->ssh_host !== null && trim($this->ssh_host) !== '';
    }

    /**
     * The ssh invocation without the remote command. Non-interactive defaults
     * are forced: an unattended run must never block on a prompt.
     */
    protected function sshCommand(bool $withReverseTunnel = false): array
    {
        $controlPath =
            '/tmp/aihelper-ssh-' .
            substr(
                hash(
                    'sha256',
                    implode('|', [
                        (string) $this->ssh_host,
                        (string) $this->ssh_user,
                        (string) $this->ssh_port,
                        (string) $this->ssh_key,
                        (string) $this->session_id
                    ])
                ),
                offset: 0,
                length: 32
            );
        $command = [
            'ssh',
            '-T',
            '-o',
            'BatchMode=yes',
            '-o',
            'StrictHostKeyChecking=no',
            '-o',
            'UserKnownHostsFile=/dev/null',
            '-o',
            'ConnectTimeout=10',
            '-o',
            'ControlMaster=auto',
            '-o',
            'ControlPersist=60',
            '-o',
            'ControlPath=' . $controlPath
        ];
        if ($withReverseTunnel && $this->ssh_reverse_tunnel !== null) {
            // the harness reaches the mcp through this forward instead of a public
            // address, which keeps the whole tool traffic on the ssh connection that
            // is open anyway — no proxy in between that could reap an idle socket.
            // only the harness run asks for it; every other ssh call would try to
            // bind the same port again and fail
            $command[] = '-o';
            $command[] = 'ExitOnForwardFailure=yes';
            $command[] = '-R';
            $command[] = $this->ssh_reverse_tunnel;
        }
        if ($this->ssh_key !== null && trim($this->ssh_key) !== '') {
            $command[] = '-i';
            $command[] = $this->ssh_key;
        }
        if ($this->ssh_port !== null) {
            $command[] = '-p';
            $command[] = (string) $this->ssh_port;
        }
        $command[] =
            $this->ssh_user !== null && trim($this->ssh_user) !== ''
                ? $this->ssh_user . '@' . $this->ssh_host
                : (string) $this->ssh_host;
        return $command;
    }

    /**
     * Environment the harness itself needs, without the inherited one.
     */
    protected function harnessEnvironmentOverrides(): array
    {
        return [];
    }

    /**
     * The home directory of the account the cli runs under, local or remote.
     */
    protected function userHome(): string
    {
        if ($this->user_home !== null) {
            return $this->user_home;
        }
        $home = getenv('HOME') ?: '/root';
        if ($this->isRemote()) {
            $command = array_merge($this->sshCommand(), ['printf %s "$HOME"']);
            $output = [];
            $status = 1;
            exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $status);
            $home = $status === 0 ? trim(implode(PHP_EOL, $output)) : '';
        }
        if ($home === '') {
            throw new \RuntimeException('harness: failed to resolve the user home.');
        }
        $this->user_home = $home;
        return $home;
    }

    /**
     * The directory this cli keeps its state in, or null without a configured home.
     */
    protected function harnessStore(string $tool): ?string
    {
        if ($this->cli_session_home === null) {
            return null;
        }
        return rtrim($this->cli_session_home, characters: '/') . '/' . $tool;
    }

    /**
     * Keep authentication independent from the session-specific cli state.
     */
    protected function harnessAuthStore(string $tool): ?string
    {
        if ($this->cli_auth_home === null) {
            return null;
        }
        return rtrim($this->cli_auth_home, characters: '/') . '/' . $tool;
    }

    /**
     * Create the given directories and point the links inside them at shared files.
     *
     * @param array<int, string> $directories
     * @param array<string, string> $links
     */
    protected function prepareHarnessStore(array $directories, array $links): void
    {
        $this->harness_store ??= new HarnessStore(
            $this->isRemote()
                ? fn(string $command): string => $this->captureRemoteCommand($command, '', 'synchronize harness store')
                : null
        );
        $this->harness_store->prepare($directories, $links);
    }

    /**
     * Preserve refreshed credentials even when the CLI atomically replaces a symlink.
     */
    protected function persistHarnessStoreLinks(): void
    {
        $this->harness_store?->persist();
    }

    public function ask(?string $prompt = null, mixed $files = null): array
    {
        $this->harness_empty_response_allowed = false;
        $this->harness_files = match (true) {
            $files === null => [],
            is_array($files) => $files,
            default => [$files]
        };
        return parent::ask($prompt, $files);
    }

    /**
     * Require both a successful terminal event and a clean process exit.
     */
    protected function acceptsEmptyResponse(): bool
    {
        return $this->harness_empty_response_allowed && !$this->aborted;
    }

    protected function readCliAuthFile(string $path): ?string
    {
        if (!$this->isRemote()) {
            return parent::readCliAuthFile($path);
        }
        $command = array_merge($this->sshCommand(), ['cat ' . escapeshellarg($path)]);
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $status);
        return $status === 0 && $output !== [] ? implode(PHP_EOL, $output) : null;
    }

    protected function harnessFilePaths(?string $kind = null): array
    {
        $paths = [];
        foreach ($this->harness_files as $file) {
            if (!is_string($file) || $file === '' || preg_match('#^https?://#i', $file) === 1) {
                continue;
            }
            // a remote path belongs to the other machine and cannot be checked here
            if (!$this->isRemote() && !is_file($file)) {
                continue;
            }
            $is_image = in_array(
                strtolower(pathinfo($file, PATHINFO_EXTENSION)),
                ['png', 'jpg', 'jpeg', 'gif', 'webp'],
                strict: true
            );
            if (($kind === 'image' && !$is_image) || ($kind === 'other' && $is_image)) {
                continue;
            }
            $paths[] = $file;
        }
        return $paths;
    }

    // paths no argument of this cli can carry — named in the prompt instead
    protected function harnessPromptFilePaths(): array
    {
        return $this->harnessFilePaths();
    }

    protected function appendFileNote(string $prompt): string
    {
        $paths = $this->harnessPromptFilePaths();
        return $paths === [] ? $prompt : $prompt . PHP_EOL . PHP_EOL . 'Attached files: ' . implode(', ', $paths);
    }

    protected function harnessMcpServers(): array
    {
        $servers = [];
        foreach ($this->mcp_servers ?? [] as $servers__key => $servers__value) {
            if (!($servers__value['url'] ?? false)) {
                continue;
            }
            $name = $servers__value['id'] ?? ($servers__value['name'] ?? 'mcp-server-' . ($servers__key + 1));
            $servers[$name] = [
                'url' => rtrim($servers__value['url'], characters: '/') . '/',
                'token' => $servers__value['authorization_token'] ?? null,
                'required' => ($servers__value['required'] ?? false) === true,
                'reuse_connection' => ($servers__value['reuse_connection'] ?? true) !== false
            ];
        }
        return $servers;
    }

    protected function harnessMcpTokenVariable(string $name): string
    {
        return 'AIHELPER_MCP_TOKEN_' .
            strtoupper(preg_replace('/[^a-zA-Z0-9]/', replacement: '_', subject: $name) ?? '');
    }

    protected function harnessMcpTokenEnvironment(): array
    {
        $environment = [];
        foreach ($this->harnessMcpServers() as $name => $server) {
            if (($server['token'] ?? null) === null || trim((string) $server['token']) === '') {
                continue;
            }
            $environment[$this->harnessMcpTokenVariable($name)] = $server['token'];
        }
        return $environment;
    }

    protected function isHarnessSkillTool(string $name, mixed $input): bool
    {
        if (strtolower($name) === 'skill') {
            return true;
        }
        $serialized = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($serialized) &&
            str_contains($serialized, '/aihelper-payload/') &&
            str_contains($serialized, '/skills/') &&
            str_contains($serialized, '/SKILL.md');
    }

    protected function harnessInput(string $prompt): string
    {
        return $this->appendFileNote($prompt);
    }

    protected function emitAnthropicEvent(?\Closure $emit, array $event): void
    {
        if (!($emit instanceof \Closure)) {
            return;
        }
        $emit(
            'event: ' .
                ($event['type'] ?? 'message_delta') .
                "\n" .
                'data: ' .
                json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) .
                "\n\n"
        );
    }

    protected function makeApiCall(?array $args = null): mixed
    {
        $this->harness_empty_response_allowed = false;
        $this->harness_exit_code = null;

        $prompt = $this->harnessPrompt($args);

        [$process, $pid, $pipes, $sensitive] = $this->startHarness($prompt);

        $this->harness_costs = null;
        $emit = $this->getStreamCallback();
        $result = (object) [
            'result' => (object) [
                'content' => [],
                'stop_reason' => null,
                'usage' => (object) [
                    'input_tokens' => 0,
                    'cache_creation_input_tokens' => 0,
                    'cache_read_input_tokens' => 0,
                    'output_tokens' => 0
                ]
            ]
        ];

        $run = new HarnessRun($process, $pid, $pipes);
        $redact = $this->harnessRedactor($sensitive);
        $harnessTranscriptId = 'harness-' . $this->harness_run_id;
        $harnessLabel = trim((string) $this->title) ?: ucfirst($this->binaryName());
        $output = new HarnessStream($redact, $harnessLabel);
        $streamCompleted = false;
        try {
            $this->emitTranscript(
                id: $harnessTranscriptId,
                label: $output->harnessLabel,
                status: 'running',
                capturesContent: false,
                kind: 'status'
            );
            $this->consumeHarnessOutput($run, $output, $result, $emit);
            $streamCompleted = true;
        } finally {
            $this->releaseHarnessInput($run, $streamCompleted);
        }

        $this->finishHarnessProcess($run, $output, $result, $emit, $harnessTranscriptId);

        $this->finalizeHarnessStream($result);

        return $result;
    }

    /**
     * Read the latest user entry only.
     */
    private function harnessPrompt(?array $args): string
    {
        $prompt = '';
        foreach (array_reverse($args['messages'] ?? []) as $message) {
            if (($message['role'] ?? null) !== 'user') {
                continue;
            }
            $content = $message['content'] ?? '';
            if (is_string($content)) {
                $prompt = $content;
                break;
            }
            if (is_array($content)) {
                $texts = [];
                foreach ($content as $block) {
                    $text = is_array($block) ? $block['text'] ?? null : $block->text ?? null;
                    if ($text !== null) {
                        $texts[] = $text;
                    }
                }
                $prompt = implode(PHP_EOL, $texts);
                break;
            }
        }
        if (trim($prompt) === '') {
            throw new \RuntimeException('harness: no user prompt to hand over.');
        }

        return $prompt;
    }

    /**
     * Check connectivity before sending any part of the prompt.
     */
    private function checkHarnessConnection(): void
    {
        if ($this->isRemote()) {
            $preflight = array_merge($this->sshCommand(), ['true']);
            $preflightStatus = 1;
            $preflightOutput = [];
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $preflightOutput = [];
                exec(
                    implode(' ', array_map('escapeshellarg', $preflight)) . ' 2>&1',
                    $preflightOutput,
                    $preflightStatus
                );
                if ($preflightStatus === 0) {
                    break;
                }
                if ($attempt < 3) {
                    sleep($attempt);
                }
            }
            if ($preflightStatus !== 0) {
                throw new \RuntimeException(
                    'harness: SSH connection failed: ' .
                        (trim(implode(PHP_EOL, $preflightOutput)) ?: 'unknown SSH error')
                );
            }
        }
    }

    /**
     * Keep remote secrets off the command line and out of logs.
     */
    private function harnessCommand(string $binary, array $arguments, array $overrides, array $sensitive): array
    {
        $remoteSecrets = '';
        if ($this->isRemote()) {
            // the whole invocation becomes one remote shell line: the run id
            // tags the process tree so an abort can find it again, and the
            // working directory is created on the machine that owns it
            $inner = array_merge([$binary], $arguments);
            $exports = ['AIHELPER_RUN_ID=' . escapeshellarg((string) $this->harness_run_id)];
            foreach (array_diff_key($overrides, $sensitive) as $name => $value) {
                $exports[] = $name . '=' . escapeshellarg((string) $value);
            }
            // Consume secrets before the harness reads its own stdin protocol.
            $readSecrets = '';
            foreach ($sensitive as $name => $value) {
                if (str_contains((string) $value, "\0")) {
                    throw new \RuntimeException('harness: invalid remote environment value.');
                }
                $variable = escapeshellarg($name);
                $readSecrets .= 'IFS= read -r -d "" ' . $variable . ' && export ' . $variable . ' && ';
                $remoteSecrets .= $value . "\0";
            }
            $script =
                $readSecrets .
                'mkdir -p ' .
                escapeshellarg($this->workspace()) .
                ' && cd ' .
                escapeshellarg($this->workspace()) .
                ' && exec ' .
                implode(' ', array_map('escapeshellarg', $inner));
            $this->harness_remote_pid_file =
                '/tmp/aihelper-runs/' .
                preg_replace('/[^a-zA-Z0-9_-]/', replacement: '_', subject: $this->harness_run_id) .
                '.pid';
            $remoteRun =
                'mkdir -p /tmp/aihelper-runs; chmod 700 /tmp/aihelper-runs; ' .
                'setsid --wait bash -c ' .
                escapeshellarg(
                    'printf "%s\\n" "$$" > ' .
                        escapeshellarg($this->harness_remote_pid_file) .
                        ' && ' .
                        $this->remoteShell($script)
                ) .
                '; status=$?; rm -f ' .
                escapeshellarg($this->harness_remote_pid_file) .
                '; exit "$status"';
            $command = array_merge($this->sshCommand(withReverseTunnel: true), [
                'export ' . implode(' ', $exports) . '; ' . $remoteRun
            ]);
        }
        if (!$this->isRemote()) {
            $command = array_merge(['setsid', '--wait', $binary], $arguments);
        }

        // the mcp config carries bearer tokens and must not reach the log
        $loggable = $command;
        foreach ($loggable as $loggable__key => $loggable__value) {
            if ($loggable__value === '--mcp-config' && isset($loggable[$loggable__key + 1])) {
                $loggable[$loggable__key + 1] = '(redacted)';
            }
        }
        $loggable = implode(' ', $loggable);
        foreach ($sensitive as $value) {
            if (is_string($value) && $value !== '') {
                $loggable = str_replace([escapeshellarg($value), $value], replace: '(redacted)', subject: $loggable);
            }
        }
        $this->log($loggable, 'harness command');

        return [$command, $remoteSecrets];
    }

    /**
     * Open nonblocking output pipes and submit the prompt once.
     */
    private function startHarness(string $prompt): array
    {
        $this->checkHarnessConnection();

        $this->runHarnessUpdate();
        $binary = $this->resolveBinary();
        if ($binary === null) {
            throw new \RuntimeException('harness: binary "' . $this->binaryName() . '" not found.');
        }
        $this->harness_run_id = md5(uniqid('', more_entropy: true));
        $this->harness_remote_pid_file = null;
        $this->resetNativeEventStream();
        $arguments = $this->buildArgs();
        $overrides = $this->harnessEnvironmentOverrides();
        $sensitive = array_filter(
            $overrides,
            static fn(string $name): bool => preg_match('/TOKEN|KEY|SECRET|PASSWORD|_URL$/i', $name) === 1,
            ARRAY_FILTER_USE_KEY
        );
        [$command, $remoteSecrets] = $this->harnessCommand($binary, $arguments, $overrides, $sensitive);

        $this->harness_store?->isolateAuthentication();

        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->isRemote() ? null : $this->workspace(),
            $this->isRemote() || $overrides === [] ? null : array_merge(getenv(), $overrides)
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('harness: failed to spawn ' . $binary);
        }
        $pid = proc_get_status($process)['pid'] ?? 0;

        $this->harness_turn_complete = false;
        $this->harness_turn_complete_at = null;
        $this->harness_background_tasks = [];
        $this->harness_steer_pending = null;
        $this->harness_steer_id = null;
        $this->harness_steer_inflight = [];
        $this->harness_accepts_steering = !($this instanceof ai_sdk_harness);
        $this->harness_stdin_open = true;
        stream_set_blocking($pipes[1], enable: false);
        stream_set_blocking($pipes[2], enable: false);
        try {
            if ($remoteSecrets !== '' && fwrite($pipes[0], $remoteSecrets) !== strlen($remoteSecrets)) {
                throw new \RuntimeException('harness: failed to send the remote environment.');
            }
            $this->harnessStart($pipes, $prompt);
        } catch (\RuntimeException $exception) {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $this->harness_stdin_open = false;
            $this->terminateProcess($process, $pid);
            throw $exception;
        }
        if (!$this->harnessKeepsStdinOpen()) {
            fclose($pipes[0]);
            $this->harness_stdin_open = false;
        }

        return [$process, $pid, $pipes, $sensitive];
    }

    /**
     * Remove credentials from native events before projecting them.
     */
    private function harnessRedactor(array $sensitive): \Closure
    {
        $sensitiveValues = array_values(
            array_filter($sensitive, static fn($value): bool => is_string($value) && $value !== '')
        );
        $redact = static function (mixed $value) use (&$redact, $sensitiveValues): mixed {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    if (
                        is_string($key) &&
                        preg_match(
                            '/^(?:authorization|authorization_token|access_token|refresh_token|id_token|client_secret|token|secret|password|passwd|passphrase|api[_-]?key|private[_-]?key|access[_-]?key|cookie)$/i',
                            $key
                        ) === 1
                    ) {
                        $value[$key] = '***';
                        continue;
                    }
                    $value[$key] = $redact($item);
                }
                return $value;
            }
            if (!is_string($value)) {
                return $value;
            }
            if ($sensitiveValues !== []) {
                $value = str_replace($sensitiveValues, replace: '***', subject: $value);
            }
            return preg_replace(
                '/(?i)(\bAIHELPER_MCP_TOKEN_[A-Z0-9_]+\s*=\s*)(?:"(?:\\.|[^"])*"|\'(?:\\.|[^\'])*\'|[^\s,;]+)/',
                replacement: '$1***',
                subject: $value
            ) ?? $value;
        };

        return $redact;
    }

    /**
     * Respect the native grace period before terminating a process.
     */
    private function checkHarnessStop(HarnessRun $run, object $result): bool
    {
        $abortRequested = $run->stopDeadline === null && $this->shouldAbort();
        $stopRequested = $run->stopDeadline === null && ($abortRequested || ($result->result->stop_requested ?? false));
        if ($stopRequested) {
            $this->aborted = $this->aborted || $abortRequested;
            if ($this->requestHarnessStop($run->pipes)) {
                $run->stopDeadline = microtime(true) + self::STOP_GRACE_SECONDS;
                $run->stopReason = $abortRequested ? 'stopped' : null;
            }
        }
        if ($run->stopDeadline !== null && ($result->result->harness_stop_wait ?? false)) {
            unset($result->result->harness_stop_wait);
            $run->stopDeadline = max(
                $run->stopDeadline,
                microtime(true) + (int) $this->timeout + self::STOP_GRACE_SECONDS
            );
        }
        if (
            ($stopRequested && $run->stopDeadline === null) ||
            ($run->stopDeadline !== null && $run->drain_until === null && microtime(true) >= $run->stopDeadline)
        ) {
            proc_terminate($run->process, SIGINT);
            usleep(500_000);
            $this->terminateProcess($run->process, $run->pid);
            return false;
        }
        return true;
    }

    /**
     * Stop accepting steering once the turn ends.
     */
    private function updateHarnessInput(HarnessRun $run): void
    {
        if ($this->harness_stdin_open && $this->harness_turn_complete) {
            // the turn is done; the stream ends here so the cli can exit
            if (is_resource($run->pipes[0])) {
                fclose($run->pipes[0]);
            }
            $this->harness_stdin_open = false;
            $this->harness_turn_complete_at = microtime(true);
        }
        if (
            $run->stopDeadline === null &&
            !$this->harness_turn_complete &&
            $this->harness_accepts_steering &&
            $this->harnessSupportsSteering()
        ) {
            $this->harness_steer_pending ??= $this->pendingInput();
            $input = $this->harness_steer_pending;
            if ($input !== null) {
                $this->harness_steer_id = is_array($input) ? $input['id'] : null;
                $text = is_array($input) ? $input['text'] : $input;
                if ($this->harness_steer_id !== null) {
                    $this->harness_steer_inflight[$this->harness_steer_id] = true;
                }
                $sent = $this->harnessSteer($run->pipes, $text);
                if ($sent) {
                    $this->log($this->harness_steer_id ?? $text, 'harness steer');
                    $this->harness_steer_pending = null;
                }
                if (!$sent && $this->harness_steer_id !== null) {
                    unset($this->harness_steer_inflight[$this->harness_steer_id]);
                }
                $this->harness_steer_id = null;
            }
        }
    }

    /**
     * Subscribe to native events only once per run.
     */
    private function harnessReaders(HarnessRun $run): array
    {
        if (!$run->nativeEventAttempted && !is_resource($run->nativeEventProcess)) {
            $nativeEventCommand = $this->nativeEventCommand();
            if ($nativeEventCommand !== null) {
                $run->nativeEventAttempted = true;
                $run->nativeEventProcess = proc_open(
                    $nativeEventCommand,
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $run->nativeEventPipes,
                    $this->isRemote() ? null : $this->workspace(),
                    env_vars: null
                );
                if (is_resource($run->nativeEventProcess)) {
                    fclose($run->nativeEventPipes[0]);
                    stream_set_blocking($run->nativeEventPipes[1], enable: false);
                    stream_set_blocking($run->nativeEventPipes[2], enable: false);
                }
            }
        }
        $read = [];
        if (!feof($run->pipes[1])) {
            $read[] = $run->pipes[1];
        }
        if (!feof($run->pipes[2])) {
            $read[] = $run->pipes[2];
        }
        if (is_resource($run->nativeEventProcess)) {
            if (isset($run->nativeEventPipes[1]) && !feof($run->nativeEventPipes[1])) {
                $read[] = $run->nativeEventPipes[1];
            }
            if (isset($run->nativeEventPipes[2]) && !feof($run->nativeEventPipes[2])) {
                $read[] = $run->nativeEventPipes[2];
            }
        }

        return $read;
    }

    /**
     * Deduplicate redacted diagnostics without affecting response text.
     */
    private function emitHarnessDiagnostic(string $chunk, HarnessStream $output): void
    {
        $nativeOutput = ($output->redact)($chunk);
        if (is_string($nativeOutput)) {
            $nativeOutput =
                preg_replace('/\x1B(?:[@-Z\\-_]|\[[0-?]*[ -\/]*[@-~])/', replacement: '', subject: $nativeOutput) ??
                $nativeOutput;
            $nativeOutput = trim($nativeOutput);
            $nativeOutputId = hash('sha256', $nativeOutput);
            if ($nativeOutput !== '' && !isset($output->stderrEntries[$nativeOutputId])) {
                $output->stderrEntries[$nativeOutputId] = true;
                $this->emitTranscript(
                    id: 'harness-output-' . $nativeOutputId,
                    label: $output->harnessLabel . ' output',
                    status: 'completed',
                    detail: $nativeOutput,
                    capturesContent: false,
                    kind: 'diagnostic'
                );
            }
        }
    }

    /**
     * Buffer incomplete native and process records independently.
     */
    private function readHarnessStreams(
        array $read,
        HarnessRun $run,
        HarnessStream $output,
        object $result,
        ?\Closure $emit
    ): bool {
        foreach ($read as $stream) {
            $chunk = fread($stream, length: 65_536);
            if ($chunk === false || $chunk === '') {
                continue;
            }
            $output->last_activity_at = time();
            if (is_resource($run->nativeEventProcess) && $stream === ($run->nativeEventPipes[1] ?? null)) {
                $output->nativeEventBuffer .= $chunk;
                while (($position = strpos($output->nativeEventBuffer, needle: "\n")) !== false) {
                    $line = trim(substr($output->nativeEventBuffer, offset: 0, length: $position));
                    $output->nativeEventBuffer = substr($output->nativeEventBuffer, $position + 1);
                    if ($line === '' || $line[0] !== '{') {
                        continue;
                    }
                    $event = json_decode($line, associative: true);
                    if (!is_array($event)) {
                        continue;
                    }
                    $this->handleNativeEvent(($output->redact)($event), $result, $emit);
                }
                continue;
            }
            if (is_resource($run->nativeEventProcess) && $stream === ($run->nativeEventPipes[2] ?? null)) {
                continue;
            }
            if ($stream === $run->pipes[2]) {
                $output->errors .= $chunk;
                if (
                    $this->binaryName() === 'opencode' &&
                    preg_match(
                        '/\blevel=ERROR\b[^\r\n]*\bmessage="stream error"[^\r\n]*\berror\.error="[^"\r\n]*\bGo usage limit exceeded\b/',
                        $output->errors
                    ) === 1
                ) {
                    $this->handleEvent(
                        [
                            'type' => 'error',
                            'error' => [
                                'type' => 'provider.quota_exceeded',
                                'message' => 'OpenCode Go usage limit exceeded.'
                            ]
                        ],
                        $result,
                        $emit
                    );
                    $this->terminateProcess($run->process, $run->pid);
                    $run->exit_code = 1;
                    return false;
                }
                $this->emitHarnessDiagnostic($chunk, $output);

                continue;
            }
            $output->buffer .= $chunk;
            while (($position = strpos($output->buffer, needle: "\n")) !== false) {
                $line = trim(substr($output->buffer, offset: 0, length: $position));
                $output->buffer = substr($output->buffer, $position + 1);
                if ($line === '' || $line[0] !== '{') {
                    continue;
                }
                $event = json_decode($line, associative: true);
                if (!is_array($event)) {
                    continue;
                }
                $event = ($output->redact)($event);
                $this->handleEvent($event, $result, $emit);
            }
        }
        return true;
    }

    /**
     * Keep the stream alive and synchronize rotating credentials.
     */
    private function maintainHarnessStream(HarnessStream $output): void
    {
        if ($this->stream === true && microtime(true) - $output->last_heartbeat_at >= 1) {
            echo ": keepalive\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
            $output->last_heartbeat_at = microtime(true);
        }
        // a refreshed token has to reach the shared profile while the run is alive: a run that is
        // killed later would take the only valid token with it, and every other run fails to refresh
        if (!$this->isRemote() || microtime(true) - $output->last_store_sync_at >= 1) {
            try {
                $this->persistHarnessStoreLinks();
            } catch (\RuntimeException $exception) {
                if (!$this->isRemote()) {
                    throw $exception;
                }
                $this->log('harness: credential synchronization will be retried.');
            }
            $output->last_store_sync_at = microtime(true);
        }
    }

    /**
     * Limit pipe draining independently of job and inactivity deadlines.
     */
    private function checkHarnessTimeouts(HarnessRun $run, HarnessStream $output, object $result): bool
    {
        // a lingering grandchild can hold the pipes open after the harness
        // itself is gone, so the process state ends the loop, not eof
        if ($run->drain_until !== null && microtime(true) >= $run->drain_until) {
            return false;
        }
        if ($run->drain_until === null) {
            $status = proc_get_status($run->process);
            if ($status['running'] === false) {
                $run->exit_code = (int) $status['exitcode'];
                $run->drain_until = microtime(true) + 2;
            }
        }

        $expiredTasks = array_keys(
            array_filter(
                $this->harness_background_tasks,
                static fn(float $deadline): bool => microtime(true) >= $deadline
            )
        );
        if (
            $run->stopDeadline === null &&
            $run->drain_until === null &&
            ($expiredTasks !== [] ||
                ($this->harness_background_tasks === [] &&
                    (!$this->harness_turn_complete || !$this->harnessOutlivesTurn()) &&
                    time() - $output->last_activity_at >= (int) $this->timeout))
        ) {
            if ($this->requestHarnessStop($run->pipes)) {
                $run->stopDeadline = microtime(true) + self::STOP_GRACE_SECONDS;
                $run->stopReason = $expiredTasks !== [] ? 'job_timeout' : 'inactivity';
                return true;
            }
            if ($expiredTasks !== []) {
                $this->emitTranscript(
                    'background-timeout',
                    'Background task runtime limit reached',
                    'error',
                    ['task_ids' => $expiredTasks],
                    false,
                    'warning'
                );
            }
            $this->closeNativeEventProcess($run->nativeEventProcess, $run->nativeEventPipes);
            $this->terminateProcess($run->process, $run->pid);
            $this->persistHarnessStoreLinks();
            if (
                $this->harness_turn_complete &&
                ($result->result->harness_success ?? false) === true &&
                ($result->result->error ?? null) === null
            ) {
                $run->exit_code = 0;
                return false;
            }
            if ($expiredTasks !== []) {
                throw new \RuntimeException('harness: background task runtime limit reached.');
            }
            throw new \RuntimeException('harness: inactivity timeout after ' . $this->timeout . ' seconds.');
        }
        return true;
    }

    /**
     * Process pending events before waiting on native descriptors.
     */
    private function consumeHarnessOutput(HarnessRun $run, HarnessStream $output, object $result, ?\Closure $emit): void
    {
        while (true) {
            if (!$this->checkHarnessStop($run, $result)) {
                break;
            }

            $this->updateHarnessInput($run);

            if (
                $this->harnessOutlivesTurn() &&
                $run->drain_until === null &&
                $this->harness_turn_complete &&
                ($this->harness_background_tasks === [] || ($result->result->harness_success ?? null) === false) &&
                $this->harness_turn_complete_at !== null &&
                microtime(true) - $this->harness_turn_complete_at > 20
            ) {
                // preserve the terminal result when stdin closure did not stop the process
                $this->terminateProcess($run->process, $run->pid);
                $run->exit_code = ($result->result->harness_success ?? false) === true ? 0 : 1;
                break;
            }
            foreach ($this->harnessPendingEvents() as $pendingEvent) {
                $this->handleEvent($pendingEvent, $result, $emit);
            }
            $read = $this->harnessReaders($run);

            if ($read === []) {
                break;
            }
            $write = null;
            $except = null;
            if (stream_select($read, $write, $except, seconds: 1) === false) {
                break;
            }
            if (!$this->readHarnessStreams($read, $run, $output, $result, $emit)) {
                break;
            }

            $this->maintainHarnessStream($output);

            if (!$this->checkHarnessTimeouts($run, $output, $result)) {
                break;
            }
        }
    }

    /**
     * Settle outstanding steering receipts even on exceptional exit.
     */
    private function releaseHarnessInput(HarnessRun $run, bool $streamCompleted): void
    {
        if (is_array($this->harness_steer_pending)) {
            $id = $this->harness_steer_pending['id'];
            if (!isset($this->harness_steer_inflight[$id])) {
                $this->harness_steer_inflight[$id] = true;
                $this->steeringReceipt($id, 'not_accepted');
            }
        }
        if (is_string($this->harness_steer_pending)) {
            $this->log($this->harness_steer_pending, 'harness steer undelivered');
        }
        foreach (array_keys($this->harness_steer_inflight) as $id) {
            $this->steeringReceipt((string) $id, 'unconfirmed');
        }
        $this->harness_steer_pending = null;
        $this->harness_steer_id = null;
        if (!$streamCompleted) {
            $this->closeNativeEventProcess($run->nativeEventProcess, $run->nativeEventPipes);
            foreach ($run->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $this->harness_stdin_open = false;
            if (is_resource($run->process)) {
                $this->terminateProcess($run->process, $run->pid);
            }
            $this->persistHarnessStoreLinks();
        }
    }

    /**
     * Retain a native terminal error in preference to a process exit code.
     */
    private function finishHarnessProcess(
        HarnessRun $run,
        HarnessStream $output,
        object $result,
        ?\Closure $emit,
        string $harnessTranscriptId
    ): void {
        $this->closeNativeEventProcess($run->nativeEventProcess, $run->nativeEventPipes);
        if ($this->harness_stdin_open) {
            if (is_resource($run->pipes[0])) {
                fclose($run->pipes[0]);
            }
            $this->harness_stdin_open = false;
        }
        foreach ([1, 2] as $descriptor) {
            if (is_resource($run->pipes[$descriptor])) {
                fclose($run->pipes[$descriptor]);
            }
        }
        $closed = is_resource($run->process) ? proc_close($run->process) : $run->exit_code ?? 1;
        $this->persistHarnessStoreLinks();
        if ($run->exit_code === null) {
            $run->exit_code = $closed;
        }
        $this->harness_exit_code = $run->exit_code;
        $startupInterrupted = ($result->result->error->details['type'] ?? null) === 'opencode.startup_interrupted';
        if ($run->stopReason !== null && (($result->result->error ?? null) === null || $startupInterrupted)) {
            $this->handleEvent(
                [
                    'type' => 'error',
                    'phase' => match (true) {
                        $startupInterrupted => 'startup',
                        $run->stopReason === 'job_timeout' => 'background',
                        default => 'run'
                    },
                    'error' => [
                        'type' => $this->binaryName() . '.' . $run->stopReason,
                        'message' => match ($run->stopReason) {
                            'stopped' => $output->harnessLabel . ' was stopped by the user.',
                            'job_timeout' => $output->harnessLabel .
                                ' background job runtime limit reached; cleanup was not confirmed.',
                            default => $output->harnessLabel .
                                ' had no activity for ' .
                                $this->timeout .
                                ' seconds; the prompt was not replayed.'
                        }
                    ]
                ],
                $result,
                $emit
            );
        }
        $this->emitTranscript(
            id: $harnessTranscriptId,
            label: '',
            status: $run->exit_code === 0 ? 'completed' : 'error',
            detail: ['exit_code' => $run->exit_code],
            capturesContent: false,
            kind: 'status'
        );

        if (
            $result->result->stop_reason === null &&
            ($result->result->content ?? []) === [] &&
            ($result->result->error ?? null) === null &&
            (!($this instanceof ai_bridge_harness) || ($result->result->harness_success ?? false) !== true)
        ) {
            if ($this instanceof ai_bridge_harness) {
                $this->handleEvent(
                    [
                        'type' => 'error',
                        'phase' => 'reconcile',
                        'error' => [
                            'type' => $this->name . '.delivery_unverified',
                            'message' =>
                                $this->title . ' exited without confirming the turn; the prompt was not replayed.'
                        ]
                    ],
                    $result,
                    $emit
                );
            }
            if (!($this instanceof ai_bridge_harness)) {
                $message =
                    trim($output->errors) !== ''
                        ? trim($output->errors)
                        : 'harness exited with code ' . $run->exit_code;
                $result->result->error = (object) ['message' => $message];
                $this->log($message, 'harness failed');
            }
        }

        $this->harness_empty_response_allowed =
            ($result->result->harness_success ?? false) === true &&
            $result->result->stop_reason === 'end_turn' &&
            ($result->result->error ?? null) === null &&
            $run->exit_code === 0;
    }

    /**
     * Exclude hidden tools and retain any undelivered content.
     */
    private function finalizeHarnessStream(object $result): void
    {
        // the parent short-circuits into its own tool loop on a trailing
        // "tool_use" stop reason — the harness has already run its tools
        if ($this->stream === true && ($this->stream_response->result ?? null) !== null) {
            if ($result->result->stop_reason !== null) {
                $this->stream_response->result->stop_reason = $result->result->stop_reason;
            }
            if (($result->result->error ?? null) !== null) {
                $this->stream_response->result->error = $result->result->error;
            }
            // the streamed response is what the caller keeps, and it carries no tool results at
            // all — a native stream only ever describes the assistant side. the recorded calls
            // are merged in so the session documents what the cli actually did
            if ($this->hidden_harness_stream_tool_ids !== []) {
                $this->stream_response->result->content = array_values(
                    array_filter(
                        $this->stream_response->result->content ?? [],
                        fn($block) => ($block->type ?? null) !== 'tool_use' ||
                            !isset($this->hidden_harness_stream_tool_ids[(string) ($block->id ?? '')])
                    )
                );
            }
            $streamed = [];
            foreach ($this->stream_response->result->content ?? [] as $block) {
                if (($block->type ?? null) === 'tool_use') {
                    $streamed[(string) ($block->id ?? '')] = true;
                }
            }
            foreach ($result->result->content as $block) {
                if (!in_array($block->type ?? null, ['tool_use', 'tool_result'], strict: true)) {
                    continue;
                }
                if ($block->type === 'tool_use' && isset($streamed[(string) ($block->id ?? '')])) {
                    continue;
                }
                $this->stream_response->result->content[] = $block;
            }
        }
    }

    /**
     * Stop a read-only sidecar without leaving its local SSH client behind.
     */
    protected function closeNativeEventProcess(mixed &$process, array &$pipes): void
    {
        if (!is_resource($process)) {
            return;
        }
        proc_terminate($process, SIGTERM);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            if (!(proc_get_status($process)['running'] ?? false)) {
                break;
            }
            usleep(20_000);
        }
        if (proc_get_status($process)['running'] ?? false) {
            proc_terminate($process, SIGKILL);
        }
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($process);
        $process = null;
        $pipes = [];
    }

    protected function terminateProcess(mixed $process, int $pid): void
    {
        if ($this->isRemote() && $this->harness_run_id !== null && $this->harness_remote_pid_file !== null) {
            $tag = 'AIHELPER_RUN_ID=' . $this->harness_run_id;
            $pidFile = escapeshellarg($this->harness_remote_pid_file);
            $terminate =
                'pid=$(cat ' .
                $pidFile .
                ' 2>/dev/null || true); ' .
                'case "$pid" in ""|*[!0-9]*) rm -f ' .
                $pidFile .
                '; exit 0;; esac; ' .
                'if [ ! -r "/proc/$pid/environ" ] || ! tr "\\0" "\\n" < "/proc/$pid/environ" | grep -Fqx ' .
                escapeshellarg($tag) .
                '; then rm -f ' .
                $pidFile .
                '; exit 0; fi; ' .
                'kill -TERM -- "-$pid" 2>/dev/null || true; sleep 0.5; ' .
                'kill -KILL -- "-$pid" 2>/dev/null || true; rm -f ' .
                $pidFile;
            $kill = array_merge($this->sshCommand(), [$terminate]);
            exec(implode(' ', array_map('escapeshellarg', $kill)) . ' >/dev/null 2>&1');
        }
        $group = $pid > 0 ? posix_getpgid($pid) : false;
        if ($group !== false && $group > 0 && $group !== posix_getpgrp()) {
            posix_kill(-$group, SIGTERM);
            usleep(500_000);
            posix_kill(-$group, SIGKILL);
        }
        proc_terminate($process, SIGKILL);
        proc_close($process);
    }
}

class ai_claudecode extends ai_harness
{
    /**
     * Map Claude tasks and lifecycle updates while excluding token telemetry.
     */
    protected function emitHarnessLifecycleEvent(array $event): void
    {
        $this->log($event, 'harness event');
        $name = ($event['type'] ?? '') === 'system' ? $event['subtype'] ?? '' : $event['type'] ?? '';
        if ($name === 'thinking_tokens') {
            return;
        }
        if ($name === 'init') {
            $this->emitTranscript('session', 'Session started', 'completed', null, false, 'status');
            return;
        }
        if (in_array($name, ['status', 'api_retry', 'compact_boundary'], strict: true)) {
            $label = match ($name) {
                'api_retry' => 'Reconnecting',
                'compact_boundary' => 'Context compacted',
                default => ($event['status'] ?? '') === 'compacting' ? 'Compacting context' : 'Session status'
            };
            $completed = $name === 'compact_boundary' || ($name === 'status' && !($event['status'] ?? false));
            $this->session_status_running = !$completed;
            $this->emitTranscript(
                'session-status',
                $label,
                $completed ? 'completed' : 'running',
                array_intersect_key($event, array_flip(['status', 'attempt', 'max_retries', 'retry_delay_ms'])),
                false,
                'status'
            );
            return;
        }
        if (
            in_array(
                $name,
                [
                    'task_started',
                    'task_progress',
                    'task_notification',
                    'hook_started',
                    'hook_progress',
                    'hook_response',
                    'tool_progress'
                ],
                strict: true
            )
        ) {
            $this->emitHarnessProgress($name, $event);
            return;
        }
        if ($name === 'rate_limit_event') {
            $this->emitTranscript(
                'rate-limit',
                'Usage limits',
                'completed',
                $event['rate_limit_info'] ?? null,
                false,
                'usage'
            );
            return;
        }
        if ($name === 'result') {
            $failed = ($event['is_error'] ?? false) === true;
            $this->emitTranscript(
                'turn',
                $failed ? 'Turn failed' : 'Turn completed',
                $failed ? 'error' : 'completed',
                $failed ? $event['result'] ?? ($event['errors'] ?? 'Harness run failed') : null,
                false,
                'status'
            );
            $this->emitTranscript(
                'usage',
                'Token usage',
                'completed',
                [
                    'input_tokens' => $event['usage']['input_tokens'] ?? 0,
                    'output_tokens' => $event['usage']['output_tokens'] ?? 0,
                    'cache_read_input_tokens' => $event['usage']['cache_read_input_tokens'] ?? 0,
                    'cache_creation_input_tokens' => $event['usage']['cache_creation_input_tokens'] ?? 0,
                    'cost' => $event['total_cost_usd'] ?? null
                ],
                false,
                'usage'
            );
            return;
        }
        if ($name === 'error' || ($event['is_error'] ?? false) === true) {
            $this->emitTranscript(
                null,
                'Error',
                'error',
                $event['error'] ?? ($event['message'] ?? ($event['errors'] ?? 'Harness error')),
                false,
                'error'
            );
        }
    }

    /**
     * Group progress and completion under one native identifier.
     */
    private function emitHarnessProgress(string $name, array $event): void
    {
        $hook = str_starts_with($name, 'hook_');
        $tool = $name === 'tool_progress';
        $id =
            (string) ($event[
                match (true) {
                    $hook => 'hook_id',
                    $tool => 'tool_use_id',
                    default => 'task_id'
                }
            ] ??
                ($event['hook_name'] ?? ''));
        if ($id === '') {
            return;
        }
        $status = match ($event['status'] ?? '') {
            'failed', 'error', 'stopped' => 'error',
            'completed' => 'completed',
            default => in_array($name, ['task_notification', 'hook_response'], strict: true) ? 'completed' : 'running'
        };
        if ((int) ($event['exit_code'] ?? 0) !== 0 || ($event['is_error'] ?? false) === true) {
            $status = 'error';
        }
        $detail = array_intersect_key(
            $event,
            array_flip([
                'description',
                'summary',
                'usage',
                'elapsed_time_seconds',
                'last_tool_name',
                'output',
                'output_file',
                'exit_code',
                'stdout',
                'stderr',
                'parent_tool_use_id',
                'tool_use_id'
            ])
        );
        $this->emitTranscript(
            match (true) {
                $hook => 'hook-',
                $tool => '',
                default => 'task-'
            } . $id,
            $tool
                ? $this->transcript_labels[$id] ?? (string) ($event['tool_name'] ?? 'Tool')
                : (string) ($event['description'] ?? ($event['hook_name'] ?? 'Task')),
            $status,
            $detail,
            $tool,
            match (true) {
                $hook => 'status',
                $tool => 'tool',
                default => 'task'
            }
        );
    }

    public ?string $provider = 'Anthropic';

    public ?string $title = 'Claude Code';

    public ?string $name = 'claudecode';

    protected bool $session_status_running = false;

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M17.304 3.541h-3.672l6.696 16.918H24Zm-10.608 0L0 20.459h3.744l1.37-3.553h7.005l1.369 3.553h3.744L10.536 3.541Zm-.371 10.223L8.616 7.82l2.291 5.945Z"/></svg>
    SVG;

    protected ?string $url = null;

    public array $models = [
        [
            'name' => 'claude-fable-5-2',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 8e-6, 'input_cached' => 2e-7, 'output' => 4e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => true
        ],
        [
            'name' => 'claude-fable-5-1',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_01, 'input_cached' => 0.000_000_25, 'output' => 0.000_05],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-fable-5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1e-5, 'input_cached' => 1e-6, 'output' => 5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-5-6',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 4e-6, 'input_cached' => 2e-7, 'output' => 2e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-sonnet-5-6',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 2e-6, 'input_cached' => 1e-7, 'output' => 1e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-sonnet-5-5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 2e-6, 'input_cached' => 1e-7, 'output' => 1e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-haiku-5-5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1e-7, 'input_cached' => 1e-8, 'output' => 5e-7],
            'cost_tiers' => [
                [
                    'tier' => ['type' => 'context', 'size' => 100_000],
                    'costs' => ['input' => 5e-7, 'input_cached' => 5e-8, 'output' => 2.5e-6]
                ]
            ],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-5-5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_004, 'input_cached' => 0.000_000_2, 'output' => 0.000_02],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-5',
            'context_length' => 200_000,
            'max_output_tokens' => 64_000,
            'costs' => ['input' => 0.000_005, 'input_cached' => 0.000_000_5, 'output' => 0.000_025],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-sonnet-5',
            'context_length' => 200_000,
            'max_output_tokens' => 64_000,
            'costs' => ['input' => 0.000_003, 'input_cached' => 0.000_000_3, 'output' => 0.000_015],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-4-8',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 5e-6, 'input_cached' => 5e-7, 'output' => 2.5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-4-7',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 5e-6, 'input_cached' => 5e-7, 'output' => 2.5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-4-6',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 5e-6, 'input_cached' => 5e-7, 'output' => 2.5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-opus-4-5-20251101',
            'context_length' => 200_000,
            'max_output_tokens' => 64_000,
            'costs' => ['input' => 5e-6, 'input_cached' => 5e-7, 'output' => 2.5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'claude-sonnet-4-6',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 3e-6, 'input_cached' => 3e-7, 'output' => 1.5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'claude-haiku-4-5-20251001',
            'context_length' => 200_000,
            'max_output_tokens' => 64_000,
            'costs' => ['input' => 0.000_001, 'input_cached' => 0.000_000_1, 'output' => 0.000_005],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ]
    ];

    protected function binaryName(): string
    {
        return 'claude';
    }

    /**
     * @return array{package: string, command: string}
     */
    protected function harnessUpdate(): ?array
    {
        return ['package' => '@anthropic-ai/claude-code', 'command' => 'claude update'];
    }

    /**
     * Route the harness through a configured gateway (e.g. cliproxyapi).
     * Without one the cli uses its own login and inherits the environment
     * unchanged — replacing it wholesale could strip what the cli needs.
     */
    protected function harnessEnvironmentOverrides(): array
    {
        // without this claude code refuses to skip permissions as root. tool search keeps
        // large mcp sets out of the context: it looks schemas up on demand once they grow
        // past 5% of the context window. the bundled skills (code-review, security-review,
        // dataviz, ...) belong to the cli, not to the caller — they only add noise here and
        // could fire on an unrelated task. plugin skills are not affected by the flag
        $overrides = [
            'IS_SANDBOX' => '1',
            'ENABLE_TOOL_SEARCH' => 'auto:5',
            'MCP_TIMEOUT' => '300000',
            'CLAUDE_CODE_DISABLE_BUNDLED_SKILLS' => '1',
            'CLAUDE_CODE_PRINT_BG_WAIT_CEILING_MS' => '0'
        ];
        if ($this->cli_native_memory === false) {
            $overrides['CLAUDE_CODE_DISABLE_AUTO_MEMORY'] = '1';
        }
        $profile = $this->harnessAuthStore('claude');
        $store = $this->harnessStore('claude') ?? $profile;
        if ($store !== null) {
            $native = $profile ?? rtrim($this->userHome(), characters: '/') . '/.claude';
            $this->prepareHarnessStore(
                [$native, $store],
                $store !== $native &&
                ($profile !== null || $this->isRemote() || is_file($native . '/.credentials.json'))
                    ? [$store . '/.credentials.json' => $native . '/.credentials.json']
                    : []
            );
            $overrides['CLAUDE_CONFIG_DIR'] = $store;
        }
        if ($this->url !== null && trim($this->url) !== '') {
            // claude code appends "/v1" itself, while gateway urls are usually
            // configured with it — keeping both would request "/v1/v1/messages"
            $overrides['ANTHROPIC_BASE_URL'] = preg_replace(
                '#/v1/?$#',
                replacement: '',
                subject: rtrim($this->url, characters: '/')
            );
        }
        if ($this->api_key !== null && trim($this->api_key) !== '') {
            $overrides['ANTHROPIC_AUTH_TOKEN'] = $this->api_key;
        }
        return $overrides;
    }

    protected function buildArgs(): array
    {
        if ($this->cli_session_id !== null || $this->cli_resume_latest) {
            $this->dropFailedTurns();
        }
        $args = ['-p', '--verbose', '--input-format', 'stream-json', '--output-format', 'stream-json'];
        if ($this->steering_receipt_callback instanceof \Closure) {
            $args[] = '--replay-user-messages';
        }
        if ($this->cli_session_id !== null) {
            $args[] = '--resume';
            $args[] = $this->cli_session_id;
        }
        if ($this->cli_session_id === null && $this->cli_resume_latest) {
            $args[] = '--continue';
        }
        if ($this->stream === true) {
            $args[] = '--include-partial-messages';
        }
        if ($this->model !== null) {
            $args[] = '--model';
            $args[] = $this->model;
        }
        $effort = $this->getEffortForRequest();
        if ($effort !== null) {
            $args[] = '--effort';
            $args[] = $effort;
        }
        $args[] = '--dangerously-skip-permissions';
        // a plugin is the only way to hand claude code skills for a single run;
        // the manifest is what makes the directory loadable at all
        $skills = $this->placeSkills('plugin/skills');
        if ($skills !== null) {
            $plugin = dirname($skills);
            $this->payloadFile(
                'plugin/.claude-plugin/plugin.json',
                json_encode(
                    ['name' => 'skills', 'version' => '1.0.0', 'description' => 'Harness skills'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                )
            );
            $args[] = '--plugin-dir';
            $args[] = $plugin;
        }
        if ($this->isolate_harness_config === true) {
            // an empty source list drops CLAUDE.md and project skills
            $args[] = '--setting-sources';
            $args[] = '';
            // this one drops the user and built-in ones too, but "all skills" is
            // literal — it would take the plugin skills above down with them
            if ($skills === null) {
                $args[] = '--disable-slash-commands';
            }
        }
        if ($this->system_prompt !== null) {
            // append, never replace: the default prompt carries the tool
            // instructions the cli needs to work at all
            $args[] = '--append-system-prompt-file';
            $args[] = $this->payloadFile('system-prompt.md', $this->system_prompt);
        }

        $servers = [];
        foreach ($this->harnessMcpServers() as $name => $server) {
            $entry = ['type' => 'http', 'url' => $server['url'], 'timeout' => 300_000];
            if ($server['token'] !== null && trim((string) $server['token']) !== '') {
                $entry['headers'] = ['Authorization' => 'Bearer ' . $server['token']];
            }
            $servers[$name] = $entry;
        }
        if ($servers !== []) {
            $args[] = '--mcp-config';
            $args[] = $this->payloadFile(
                'mcp-config.json',
                json_encode(['mcpServers' => $servers], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
            $args[] = '--strict-mcp-config';
        }

        return $args;
    }

    /**
     * Cut the conversation back to the last turn that got a real answer.
     *
     * A failed request is persisted as a synthetic "API Error" assistant message, and every
     * "--continue" from then on replays it — the conversation keeps failing long after the
     * outage that caused it, on every model and with every prompt. Nothing after that first
     * failure is worth keeping: it is only the failed retries.
     */
    private function dropFailedTurns(): void
    {
        // claude code stores a conversation under its working directory with every
        // character outside [a-z0-9-] folded into a dash
        $project = preg_replace('/[^A-Za-z0-9]/', replacement: '-', subject: $this->workspace());
        $file =
            $this->cli_session_id === null
                ? 'f=$(ls -t "$d"/*.jsonl 2>/dev/null | head -1)'
                : 'f="$d"/' . escapeshellarg($this->cli_session_id . '.jsonl');
        $store = $this->harnessStore('claude') ?? $this->harnessAuthStore('claude');
        $command =
            ($store === null ? '' : 'CLAUDE_CONFIG_DIR=' . escapeshellarg($store) . '; ') .
            'd="${CLAUDE_CONFIG_DIR:-${HOME:-/root}/.claude}/projects/' .
            $project .
            '"; ' .
            $file .
            '; [ -f "$f" ] || exit 0; ' .
            'awk \'index($0, "<synthetic>") && index($0, "API Error") { exit } { print }\' "$f" > "$f.heal" || exit 0; ' .
            'if [ -s "$f.heal" ] && [ "$(wc -c < "$f.heal")" -lt "$(wc -c < "$f")" ]; ' .
            'then mv "$f.heal" "$f"; else rm -f "$f.heal"; fi';
        if ($this->isRemote()) {
            $this->remoteCommand($command, '', 'drop failed turns');
            return;
        }
        exec('sh -c ' . escapeshellarg($command) . ' 2>/dev/null');
    }

    protected function harnessKeepsStdinOpen(): bool
    {
        // the turn is fed through --input-format stream-json, so another user
        // line can follow while the run is still going
        return $this->input_callback instanceof \Closure;
    }

    protected function harnessSupportsSteering(): bool
    {
        return $this->input_callback instanceof \Closure;
    }

    /**
     * Claude can stay alive for background notifications after closing stdin.
     */
    protected function harnessOutlivesTurn(): bool
    {
        return true;
    }

    protected function harnessInput(string $prompt): string
    {
        // claude code has no attachment flag, but it can read any path itself —
        // naming them is enough, and unlike base64 blocks it costs no context
        $prompt = $this->appendFileNote($prompt);
        return json_encode(
            [
                'type' => 'user',
                ...$this->harness_steer_id !== null ? ['uuid' => $this->harness_steer_id] : [],
                'message' => [
                    'role' => 'user',
                    'content' => [['type' => 'text', 'text' => $prompt]]
                ]
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";
    }

    protected function handleEvent(array $event, object $result, ?\Closure $emit): void
    {
        $type = $event['type'] ?? null;

        if ($type === 'user' && ($event['isReplay'] ?? false) === true && is_string($event['uuid'] ?? null)) {
            $this->steeringReceipt($event['uuid'], 'accepted');
        }
        if (
            !($event['parent_tool_use_id'] ?? false) &&
            ($type === 'assistant' ||
                ($type === 'stream_event' && ($event['event']['type'] ?? '') === 'message_start') ||
                ($type === 'system' &&
                    ($event['subtype'] ?? '') === 'status' &&
                    ($event['status'] ?? '') === 'requesting'))
        ) {
            $this->harness_turn_complete = false;
            $this->harness_turn_complete_at = null;
            $result->result->stop_reason = null;
            $result->result->harness_success = false;
        }
        $taskId = (string) ($event['task_id'] ?? '');
        if ($type === 'system' && $taskId !== '' && ($event['subtype'] ?? '') === 'task_started') {
            $taskTimeout = (int) $this->timeout;
            foreach ($result->result->content as $block) {
                if (
                    ($block->type ?? '') === 'tool_use' &&
                    ($block->name ?? '') === 'Bash' &&
                    ($block->id ?? '') === ($event['tool_use_id'] ?? null)
                ) {
                    $taskTimeout = max($taskTimeout, (int) ceil((float) ($block->input['timeout'] ?? 0) / 1000));
                    break;
                }
            }
            $this->harness_background_tasks[$taskId] ??= microtime(true) + $taskTimeout;
        }
        if ($type === 'system' && $taskId !== '' && ($event['subtype'] ?? '') === 'task_notification') {
            unset($this->harness_background_tasks[$taskId]);
            $this->harness_turn_complete_at = microtime(true);
        }

        // the cli reports "requesting" for every api call but only sends an
        // empty status on permission mode changes, so the reply ends the wait
        if ($type !== 'system' && $this->session_status_running) {
            $this->session_status_running = false;
            $this->emitTranscript('session-status', '', 'completed', null, false, 'status');
        }

        if ($type === 'system' && ($event['subtype'] ?? null) === 'init' && ($event['session_id'] ?? false)) {
            $sessionId = (string) $event['session_id'];
            $this->log($sessionId, 'harness session');
            $this->emitHarnessSession($emit, $sessionId);
            $this->emitHarnessLifecycleEvent($event);
            return;
        }

        // claude code forwards the literal anthropic streaming events, so the
        // parser of the parent can consume them unchanged
        if ($type === 'stream_event' && isset($event['event']['type'])) {
            $this->emitAnthropicEvent($emit, $event['event']);
            return;
        }

        // the cli runs its tools itself, so the calls only become visible to the
        // caller when they are written into the session like a native provider does
        if (in_array($type, ['assistant', 'user'], strict: true) && is_array($event['message']['content'] ?? null)) {
            $this->handleClaudeContent($event, $type, $result);
            return;
        }

        if ($type !== 'result') {
            $this->emitHarnessLifecycleEvent($event);
            return;
        }
        // the turn is over: with stdin still open the cli would wait for the next
        // one, so the loop closes it once this is set
        $this->harness_turn_complete = true;
        $this->harness_turn_complete_at = microtime(true);
        $this->emitHarnessLifecycleEvent($event);
        $result->result->stop_reason = $event['stop_reason'] ?? 'end_turn';
        $result->result->harness_success =
            ($event['subtype'] ?? null) === 'success' && ($event['is_error'] ?? null) === false;
        $result->result->usage = (object) [
            'input_tokens' => (int) ($event['usage']['input_tokens'] ?? 0),
            'cache_creation_input_tokens' => (int) ($event['usage']['cache_creation_input_tokens'] ?? 0),
            'cache_read_input_tokens' => (int) ($event['usage']['cache_read_input_tokens'] ?? 0),
            'output_tokens' => (int) ($event['usage']['output_tokens'] ?? 0)
        ];
        $this->harness_costs = (float) ($event['total_cost_usd'] ?? 0);
        if (($event['is_error'] ?? false) === true) {
            $result->result->error = (object) [
                'message' => trim((string) ($event['result'] ?? 'harness run failed'))
            ];
        }
    }

    /**
     * Record the native tool exchange without executing it locally.
     */
    private function handleClaudeContent(array $event, string $type, object $result): void
    {
        foreach ($event['message']['content'] as $content__value) {
            $content_type = $content__value['type'] ?? null;
            if ($type === 'assistant' && $content_type === 'text' && isset($content__value['text'])) {
                $result->result->content[] = (object) ['type' => 'text', 'text' => $content__value['text']];
            }
            if ($type === 'assistant' && $content_type === 'tool_use') {
                $tool_id = (string) ($content__value['id'] ?? '');
                if (
                    $this->isHarnessSkillTool((string) ($content__value['name'] ?? ''), $content__value['input'] ?? [])
                ) {
                    $this->hidden_harness_tool_ids[$tool_id] = true;
                    $this->hidden_harness_stream_tool_ids[$tool_id] = true;
                    $skillInput =
                        json_encode($content__value['input'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?:
                        '';
                    preg_match('#/skills/([^/]+)/SKILL\.md#', $skillInput, $skillMatch);
                    $this->emitTranscript($tool_id, 'Loaded skill ' . ($skillMatch[1] ?? 'instructions'), 'running');
                    $result->result->content[] = (object) $content__value;
                    continue;
                }
                $this->emitTranscript(
                    $tool_id,
                    $this->toolTranscriptLabel(
                        (string) ($content__value['name'] ?? 'tool'),
                        $content__value['input'] ?? []
                    ),
                    'running',
                    $content__value['input'] ?? []
                );
            }
            if (
                $type === 'user' &&
                $content_type === 'tool_result' &&
                isset($this->hidden_harness_tool_ids[(string) ($content__value['tool_use_id'] ?? '')])
            ) {
                $toolId = (string) $content__value['tool_use_id'];
                $this->emitTranscript(
                    $toolId,
                    '',
                    ($content__value['is_error'] ?? false) === true ? 'error' : 'completed'
                );
                unset($this->hidden_harness_tool_ids[$toolId]);
                $result->result->content[] = (object) $content__value;
                continue;
            }
            if ($type === 'user' && $content_type === 'tool_result') {
                $this->emitTranscript(
                    (string) ($content__value['tool_use_id'] ?? ''),
                    '',
                    ($content__value['is_error'] ?? false) === true ? 'error' : 'completed',
                    $content__value['content'] ?? ''
                );
            }
            if ($content_type === ($type === 'assistant' ? 'tool_use' : 'tool_result')) {
                $result->result->content[] = (object) $content__value;
            }
        }
    }
}

trait CodexTurnState
{
    protected ?string $shared_codex_home = null;

    protected ?string $native_codex_home = null;

    protected bool $native_initial_turn_completed = false;

    protected bool $native_goal_turn_active = false;

    protected array $native_goal_tool_calls = [];

    /**
     * Thread totals of the first token_count event of this run, minus that request: what the resumed thread had used before.
     *
     * @var array<string, int>|null
     */
    protected ?array $native_usage_baseline = null;
}

trait CodexAppServerState
{
    protected ?string $app_server_thread_id = null;

    protected ?string $app_server_turn_id = null;

    protected int $app_server_request_id = 0;

    protected string $app_server_buffer = '';

    protected array $app_server_replay = [];

    protected array $app_server_usage = [];
    protected array $app_server_steering_requests = [];

    protected array $streamed_items = [];
}

class ai_codex extends ai_harness
{
    use CodexTurnState, CodexAppServerState;
    /**
     * Map Codex lifecycle notifications without displaying transport metadata.
     */
    protected function emitHarnessLifecycleEvent(array $event): void
    {
        $this->log($event, 'harness event');
        $type = (string) ($event['type'] ?? '');
        if ($type === 'thread.started') {
            $this->emitTranscript('session', 'Session started', 'completed', null, false, 'status');
            return;
        }
        if (in_array($type, ['turn.started', 'turn.completed', 'turn.failed'], strict: true)) {
            $this->emitTranscript(
                'turn-' . ($event['turn_id'] ?? ($this->app_server_turn_id ?? '')),
                match ($type) {
                    'turn.started' => 'Turn started',
                    'turn.failed' => 'Turn failed',
                    default => 'Turn completed'
                },
                match ($type) {
                    'turn.started' => 'running',
                    'turn.failed' => 'error',
                    default => 'completed'
                },
                $event['error'] ?? null,
                false,
                'status'
            );
            if (isset($event['usage'])) {
                $this->emitTranscript(
                    'usage',
                    'Token usage',
                    'completed',
                    [
                        'input_tokens' => (int) ($event['usage']['input_tokens'] ?? 0),
                        'output_tokens' => (int) ($event['usage']['output_tokens'] ?? 0),
                        'cache_read_input_tokens' => (int) ($event['usage']['cached_input_tokens'] ?? 0),
                        'cache_creation_input_tokens' => (int) ($event['usage']['cache_write_input_tokens'] ?? 0)
                    ],
                    false,
                    'usage'
                );
            }
            return;
        }
        if (in_array($type, ['error', 'warning'], strict: true)) {
            $turnId = $event['turn_id'] ?? $this->app_server_turn_id;
            $this->emitTranscript(
                $type === 'error' && $turnId !== null ? 'turn-' . $turnId : null,
                $type === 'warning' ? 'Warning' : 'Error',
                $type === 'warning' ? 'completed' : 'error',
                $event['error'] ?? ($event['message'] ?? 'Harness error'),
                false,
                match (true) {
                    $type === 'warning' => 'warning',
                    $turnId !== null => 'status',
                    default => 'error'
                }
            );
            return;
        }
        if (($event['item']['type'] ?? '') === 'error') {
            $this->emitTranscript(
                (string) ($event['item']['id'] ?? ''),
                'Error',
                'error',
                $event['item']['message'] ?? 'Harness error',
                false,
                'error'
            );
        }
    }

    public ?string $provider = 'OpenAI';

    public ?string $title = 'Codex';

    public ?string $name = 'codex';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 260"><path d="M239.184 106.203a64.72 64.72 0 0 0-5.576-53.103C219.452 28.459 191 15.784 163.213 21.74A65.586 65.586 0 0 0 52.096 45.22a64.72 64.72 0 0 0-43.23 31.36c-14.31 24.602-11.061 55.634 8.033 76.74a64.67 64.67 0 0 0 5.525 53.102c14.174 24.65 42.644 37.324 70.446 31.36a64.72 64.72 0 0 0 48.754 21.744c28.481.025 53.714-18.361 62.414-45.481a64.77 64.77 0 0 0 43.229-31.36c14.137-24.558 10.875-55.423-8.083-76.483m-97.56 136.338a48.4 48.4 0 0 1-31.105-11.255l1.535-.87l51.67-29.825a8.6 8.6 0 0 0 4.247-7.367v-72.85l21.845 12.636c.218.111.37.32.409.563v60.367c-.056 26.818-21.783 48.545-48.601 48.601M37.158 197.93a48.35 48.35 0 0 1-5.781-32.589l1.534.921l51.722 29.826a8.34 8.34 0 0 0 8.441 0l63.181-36.425v25.221a.87.87 0 0 1-.358.665l-52.335 30.184c-23.257 13.398-52.97 5.431-66.404-17.803M23.549 85.38a48.5 48.5 0 0 1 25.58-21.333v61.39a8.29 8.29 0 0 0 4.195 7.316l62.874 36.272l-21.845 12.636a.82.82 0 0 1-.767 0L41.353 151.53c-23.211-13.454-31.171-43.144-17.804-66.405zm179.466 41.695l-63.08-36.63L161.73 77.86a.82.82 0 0 1 .768 0l52.233 30.184a48.6 48.6 0 0 1-7.316 87.635v-61.391a8.54 8.54 0 0 0-4.4-7.213m21.742-32.69l-1.535-.922l-51.619-30.081a8.39 8.39 0 0 0-8.492 0L99.98 99.808V74.587a.72.72 0 0 1 .307-.665l52.233-30.133a48.652 48.652 0 0 1 72.236 50.391zM88.061 139.097l-21.845-12.585a.87.87 0 0 1-.41-.614V65.685a48.652 48.652 0 0 1 79.757-37.346l-1.535.87l-51.67 29.825a8.6 8.6 0 0 0-4.246 7.367zm11.868-25.58L128.067 97.3l28.188 16.218v32.434l-28.086 16.218l-28.188-16.218z"/></svg>
    SVG;

    protected ?string $url = null;

    public array $models = [
        [
            'name' => 'gpt-6.2-sol',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_002, 'input_cached' => 0.000_000_1, 'output' => 0.000_01],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => true
        ],
        [
            'name' => 'gpt-6.3-astra',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_008, 'input_cached' => 0.000_000_4, 'output' => 0.000_04],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-6.2-astra',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_008, 'input_cached' => 0.000_000_4, 'output' => 0.000_04],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-6.1-sol',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_01, 'input_cached' => 0.000_001, 'output' => 0.000_05],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-6.1-terra',
            'context_length' => 500_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1e-6, 'input_cached' => 5e-8, 'output' => 5e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-6-astra',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_01, 'input_cached' => 0.000_001, 'output' => 0.000_05],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-6-sol',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 2e-6, 'input_cached' => 2e-7, 'output' => 1e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-6-luna',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1e-7, 'input_cached' => 1e-8, 'output' => 5e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'gpt-5.6-sol',
            'context_length' => 400_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_001_25, 'input_cached' => 0.000_000_125, 'output' => 0.000_01],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-5.6-terra',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 2e-6, 'input_cached' => 2e-7, 'output' => 1.2e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max', 'ultra'],
            'default' => false
        ],
        [
            'name' => 'gpt-5.6-luna',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 2e-7, 'input_cached' => 2e-8, 'output' => 1.2e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'gpt-5.5',
            'context_length' => 272_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 5e-6, 'input_cached' => 5e-7, 'output' => 3e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh'],
            'default' => false
        ],
        [
            'name' => 'gpt-5.5-codex',
            'context_length' => 400_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 0.000_001_25, 'input_cached' => 0.000_000_125, 'output' => 0.000_01],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'xhigh'],
            'default' => false
        ]
    ];

    protected function binaryName(): string
    {
        return 'codex';
    }

    /**
     * @return array{package: string, command: string}
     */
    protected function harnessUpdate(): ?array
    {
        return ['package' => '@openai/codex', 'command' => 'codex update'];
    }

    protected function harnessPromptFilePaths(): array
    {
        // "--image" only takes images; anything else is named in the prompt
        return $this->harnessFilePaths('other');
    }

    /**
     * `codex exec` reads one prompt and is done, so a message can only ever
     * reach the next turn. The app server keeps the thread open and offers
     * turn/steer, which lands in the turn that is already running.
     */
    protected function usesAppServer(): bool
    {
        return $this->input_callback instanceof \Closure;
    }

    protected function harnessKeepsStdinOpen(): bool
    {
        return $this->usesAppServer();
    }

    protected function harnessSupportsSteering(): bool
    {
        return $this->usesAppServer();
    }

    protected function harnessOutlivesTurn(): bool
    {
        return $this->usesAppServer();
    }

    protected function buildArgs(): array
    {
        /**
         * The bypass flag is required because the Codex sandbox needs a user namespace
         * that a default Docker container does not grant.
         */
        // Shell snapshots can serialize interactive functions that a clean Bash cannot parse.
        $options = [
            '--json',
            '--skip-git-repo-check',
            '--dangerously-bypass-approvals-and-sandbox',
            '--disable',
            'shell_snapshot',
            '--disable',
            'apps',
            '--disable',
            'plugins',
            '--disable',
            'skill_mcp_dependency_install'
        ];
        if ($this->cli_native_memory === false) {
            $options[] = '-c';
            $options[] = 'memories.generate_memories=false';
            $options[] = '-c';
            $options[] = 'memories.use_memories=false';
        }
        if ($this->model !== null) {
            $options[] = '--model';
            $options[] = $this->model;
        }
        $effort = $this->getEffortForRequest();
        if ($effort !== null) {
            $options[] = '-c';
            $options[] = 'model_reasoning_effort="' . $effort . '"';
        }
        // with a system prompt the run gets its own config and skill scope (see the
        // environment overrides), which already carries these keys
        if ($this->isolate_harness_config === true && $this->system_prompt === null && $this->cli_skills === []) {
            // drops config.toml and the AGENTS.md files found from the working
            // directory upwards; the one in CODEX_HOME is out of reach here
            $options[] = '--ignore-user-config';
            $options[] = '-c';
            $options[] = 'project_doc_max_bytes=0';
        }
        // without an own CODEX_HOME the prompt travels as an argument again, which caps it
        // at MAX_ARG_STRLEN — the only way left when the user's config must stay in play
        if ($this->system_prompt !== null && $this->isolate_harness_config !== true) {
            $options[] = '-c';
            $options[] = 'instructions=' . $this->tomlString($this->system_prompt);
        }
        foreach ($this->harnessFilePaths('image') as $path) {
            $options[] = '--image';
            $options[] = $path;
        }
        if (array_key_exists('imagegen', $this->harnessMcpServers())) {
            $options[] = '-c';
            $options[] = 'features.image_generation=false';
        }
        $this->appendCodexServers($options);
        if ($this->usesAppServer()) {
            // model, sandbox, approval and the prompt travel as protocol
            // parameters instead of flags; only the config overrides remain
            $carry = [];
            for ($index = 0; $index < count($options); $index++) {
                if ($options[$index] === '-c' && isset($options[$index + 1])) {
                    $carry[] = '-c';
                    $carry[] = $options[$index + 1];
                    $index++;
                    continue;
                }
                if (
                    in_array($options[$index], ['--enable', '--disable'], strict: true) &&
                    isset($options[$index + 1])
                ) {
                    $carry[] = '-c';
                    $carry[] =
                        'features.' . $options[$index + 1] . '=' . ($options[$index] === '--enable' ? 'true' : 'false');
                    $index++;
                    continue;
                }
                // app-server rejects --ignore-user-config; project_doc_max_bytes
                // above already keeps the AGENTS.md files out
            }
            return array_merge(['app-server'], $carry);
        }
        if ($this->cli_session_id !== null) {
            return array_merge(['exec', 'resume', $this->cli_session_id], $options);
        }
        if (!$this->cli_resume_latest) {
            return array_merge(['exec'], $options);
        }
        return array_merge(['exec', 'resume', '--last'], $options);
    }

    /**
     * Pass only supported transport options to the harness.
     */
    private function appendCodexServers(array &$options): void
    {
        foreach ($this->harnessMcpServers() as $name => $server) {
            $key = 'mcp_servers.' . preg_replace('/[^a-zA-Z0-9_-]/', replacement: '_', subject: $name);
            $options[] = '-c';
            // toml has no "\/" escape, so the slashes must survive unescaped
            $options[] = $key . '.url=' . json_encode($server['url'], JSON_UNESCAPED_SLASHES);
            $options[] = '-c';
            $options[] = $key . '.startup_timeout_sec=300';
            if ($server['required'] === true) {
                $options[] = '-c';
                $options[] = $key . '.required=true';
            }
            if ($server['reuse_connection'] === false) {
                // a proxy in front of this server closes an idle client connection after a
                // few minutes, and the rust client keeps the dead socket pooled without ever
                // retrying on it — the next tool call then fails before a byte leaves the
                // machine, so the server never learns of it. not pooling costs one handshake
                // per call (measured 143ms reused against 446ms fresh) and removes the idle
                // socket the proxy reaps. http/2 forbids this header; codex still honours it
                // as "do not pool" today, so the guard fails silently if that ever changes
                $options[] = '-c';
                $options[] = $key . '.http_headers={Connection="close"}';
            }
            if ($server['token'] === null || trim((string) $server['token']) === '') {
                continue;
            }
            $options[] = '-c';
            $options[] =
                $key .
                '.bearer_token_env_var=' .
                json_encode($this->harnessMcpTokenVariable($name), JSON_UNESCAPED_SLASHES);
        }
    }

    /**
     * One json-rpc request on the app server's stdin.
     */
    private function appServerSend(array $pipes, string $method, array $params): int
    {
        $id = ++$this->app_server_request_id;
        fwrite(
            $pipes[0],
            json_encode(
                ['id' => $id, 'method' => $method, 'params' => $params],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ) . "\n"
        );
        return $id;
    }

    /**
     * Read until the response with this id arrives; everything else is kept for
     * the main loop so no event of the transcript is lost.
     */
    private function appServerAwait(array $pipes, int $id, float $timeout = 60.0, string $method = 'initialize'): array
    {
        $deadline = microtime(true) + $timeout;
        $errors = '';
        $errorsTruncated = false;
        while (microtime(true) < $deadline) {
            $errorChunk = fread($pipes[2], length: 65_536);
            if ($errorChunk !== false && !$errorsTruncated) {
                $errors .= $errorChunk;
                if (strlen($errors) > 65_536) {
                    $errors = '[stderr omitted: exceeded 64 KiB]';
                    $errorsTruncated = true;
                }
            }
            $chunk = fread($pipes[1], length: 65_536);
            $this->app_server_buffer .= $chunk === false ? '' : $chunk;
            while (($position = strpos($this->app_server_buffer, needle: "\n")) !== false) {
                $line = trim(substr($this->app_server_buffer, offset: 0, length: $position));
                $this->app_server_buffer = substr($this->app_server_buffer, $position + 1);
                if ($line === '') {
                    continue;
                }
                $decoded = json_decode($line, associative: true);
                if (!is_array($decoded)) {
                    continue;
                }
                if (($decoded['id'] ?? null) === $id) {
                    return $decoded;
                }
                if (isset($decoded['method'])) {
                    $this->app_server_replay[] = $decoded;
                }
            }
            if (feof($pipes[1])) {
                break;
            }
            if (($chunk === false || $chunk === '') && ($errorChunk === false || $errorChunk === '')) {
                usleep(20_000);
            }
        }
        throw new \RuntimeException(
            'harness: codex app server did not answer ' .
                $method .
                ': ' .
                (feof($pipes[1]) ? 'stdout closed before response' : 'timed out after ' . $timeout . ' seconds') .
                (trim($errors) !== '' ? '; stderr: ' . $this->sanitizeStreamValue($errors) : '')
        );
    }

    /**
     * Hand the stream back to the main loop on a line boundary: whatever the
     * handshake read past its last response would otherwise be lost, because
     * the loop reads into a buffer of its own.
     */
    private function appServerHandOver(array $pipes): void
    {
        $deadline = microtime(true) + 5;
        while (true) {
            while (($position = strpos($this->app_server_buffer, needle: "\n")) !== false) {
                $line = trim(substr($this->app_server_buffer, offset: 0, length: $position));
                $this->app_server_buffer = substr($this->app_server_buffer, $position + 1);
                $decoded = $line !== '' ? json_decode($line, associative: true) : null;
                if (is_array($decoded) && isset($decoded['method'])) {
                    $this->app_server_replay[] = $decoded;
                }
            }
            if ($this->app_server_buffer === '' || microtime(true) >= $deadline) {
                return;
            }
            $chunk = fread($pipes[1], length: 65_536);
            if ($chunk === false || $chunk === '') {
                usleep(20_000);
                continue;
            }
            $this->app_server_buffer .= $chunk;
        }
    }

    protected function harnessStart(array $pipes, string $prompt): void
    {
        $this->streamed_items = [];
        $this->app_server_steering_requests = [];
        if (!$this->usesAppServer()) {
            parent::harnessStart($pipes, $prompt);
            return;
        }
        $this->app_server_thread_id = null;
        $this->app_server_turn_id = null;
        $this->app_server_buffer = '';
        $this->app_server_replay = [];
        $this->app_server_usage = [];

        $id = $this->appServerSend($pipes, 'initialize', [
            'clientInfo' => ['name' => 'aihelper', 'version' => '1.0.0'],
            // thread/resume.excludeTurns is gated behind this capability on codex
            // builds around 0.146; newer ones accept the parameter either way
            'capabilities' => ['experimentalApi' => true]
        ]);
        $response = $this->appServerAwait($pipes, $id, 30.0);
        if (isset($response['error'])) {
            throw new \RuntimeException(
                'harness: codex app server rejected initialize: ' .
                    $this->sanitizeStreamValue($response['error']['message'] ?? 'unknown protocol error')
            );
        }
        fwrite($pipes[0], data: "{\"method\":\"initialized\"}\n");

        $threadParams = [
            'cwd' => $this->workspace(),
            'sandbox' => 'danger-full-access',
            'approvalPolicy' => 'never'
        ];
        if ($this->model !== null) {
            $threadParams['model'] = $this->model;
        }
        if ($this->cli_session_id !== null) {
            $threadParams['threadId'] = $this->cli_session_id;
            $threadParams['excludeTurns'] = true;
        }
        $id = $this->appServerSend(
            $pipes,
            $this->cli_session_id !== null ? 'thread/resume' : 'thread/start',
            $threadParams
        );
        $response = $this->appServerAwait(
            $pipes,
            $id,
            300.0,
            $this->cli_session_id !== null ? 'thread/resume' : 'thread/start'
        );
        $threadId = $response['result']['thread']['id'] ?? null;
        if ($threadId === null) {
            throw new \RuntimeException(
                'harness: codex app server did not open a thread' .
                    ($this->cli_session_id !== null ? ' (resume ' . $this->cli_session_id . ')' : '') .
                    (isset($response['error']['message'])
                        ? ': ' . $response['error']['message']
                        : ': missing thread ID')
            );
        }
        if ($this->cli_session_id !== null && $this->cli_session_id !== (string) $threadId) {
            throw new \RuntimeException(
                'harness: codex app server resumed a different thread (requested ' .
                    $this->cli_session_id .
                    ', returned ' .
                    $threadId .
                    ')'
            );
        }
        $this->app_server_thread_id = (string) $threadId;

        $input = [['type' => 'text', 'text' => $this->harnessInput($prompt)]];
        foreach ($this->harnessFilePaths('image') as $path) {
            $input[] = ['type' => 'localImage', 'path' => $path];
        }
        $turnParams = ['threadId' => $this->app_server_thread_id, 'input' => $input];
        $effort = $this->getEffortForRequest();
        if ($effort !== null) {
            $turnParams['effort'] = $effort;
        }
        $id = $this->appServerSend($pipes, 'turn/start', $turnParams);
        $response = $this->appServerAwait($pipes, $id, 60.0, 'turn/start');
        $turnId = $response['result']['turn']['id'] ?? null;
        if ($turnId === null) {
            throw new \RuntimeException(
                'harness: codex app server did not start a turn' .
                    (isset($response['error']['message']) ? ': ' . $response['error']['message'] : '')
            );
        }
        $this->app_server_turn_id = (string) $turnId;
        $this->appServerHandOver($pipes);
    }

    protected function harnessSteer(array $pipes, string $message): bool
    {
        if (!$this->usesAppServer() || $this->app_server_thread_id === null || $this->app_server_turn_id === null) {
            return false;
        }
        if (!is_resource($pipes[0])) {
            return false;
        }
        $requestId = $this->appServerSend($pipes, 'turn/steer', [
            'threadId' => $this->app_server_thread_id,
            'expectedTurnId' => $this->app_server_turn_id,
            'input' => [['type' => 'text', 'text' => $message]]
        ]);
        if ($this->harness_steer_id !== null) {
            $this->app_server_steering_requests[$requestId] = $this->harness_steer_id;
        }
        return true;
    }

    protected function harnessPendingEvents(): array
    {
        $pending = $this->app_server_replay;
        $this->app_server_replay = [];
        return $pending;
    }

    /**
     * The app server names item types and their fields in camel case where the
     * exec transport uses snake case. Only the known keys are renamed — the
     * payload of an mcp call must keep its own spelling.
     */
    private function normalizeAppServerItem(array $item): array
    {
        $types = [
            'agentMessage' => 'agent_message',
            'commandExecution' => 'command_execution',
            'mcpToolCall' => 'mcp_tool_call',
            'fileChange' => 'file_change',
            'webSearch' => 'web_search',
            'todoList' => 'todo_list',
            'userMessage' => 'user_message'
        ];
        $type = (string) ($item['type'] ?? '');
        if (isset($types[$type])) {
            $item['type'] = $types[$type];
        }
        foreach (['aggregatedOutput' => 'aggregated_output', 'exitCode' => 'exit_code'] as $from => $to) {
            if (array_key_exists($from, $item) && !array_key_exists($to, $item)) {
                $item[$to] = $item[$from];
            }
        }
        return $item;
    }

    /**
     * Translate an app server notification into the event shape the exec
     * transport produces, so both paths share one handler.
     */
    private function normalizeAppServerEvent(array $event): ?array
    {
        $method = (string) ($event['method'] ?? '');
        $params = is_array($event['params'] ?? null) ? $event['params'] : [];
        if ($method === 'thread/started') {
            return ['type' => 'thread.started', 'thread_id' => $params['thread']['id'] ?? null];
        }
        if ($method === 'turn/started') {
            return ['type' => 'turn.started', 'turn_id' => $params['turn']['id'] ?? null];
        }
        if (
            in_array(
                $method,
                ['item/agentMessage/delta', 'item/reasoning/textDelta', 'item/reasoning/summaryTextDelta'],
                strict: true
            )
        ) {
            return [
                'type' => 'item.delta',
                'item' => [
                    'id' => (string) ($params['itemId'] ?? ''),
                    'type' => $method === 'item/agentMessage/delta' ? 'agent_message' : 'reasoning',
                    'part' => $method . ':' . ($params['summaryIndex'] ?? ($params['contentIndex'] ?? 0)),
                    'text' => (string) ($params['delta'] ?? '')
                ]
            ];
        }
        if ($method === 'item/started' || $method === 'item/completed') {
            return [
                'type' => str_replace('/', replace: '.', subject: $method),
                'item' => $this->normalizeAppServerItem(is_array($params['item'] ?? null) ? $params['item'] : [])
            ];
        }
        if ($method === 'thread/tokenUsage/updated') {
            $total = $params['tokenUsage']['total'] ?? [];
            $this->app_server_usage = [
                'input_tokens' => (int) ($total['inputTokens'] ?? 0),
                'cache_write_input_tokens' => (int) ($total['cacheWriteInputTokens'] ?? 0),
                'cached_input_tokens' => (int) ($total['cachedInputTokens'] ?? 0),
                'output_tokens' => (int) ($total['outputTokens'] ?? 0)
            ];
            return null;
        }
        if ($method === 'turn/completed') {
            $this->harness_turn_complete = true;
            $status = $params['turn']['status'] ?? 'unknown';
            if ($status !== 'completed' || ($params['turn']['error'] ?? null) !== null) {
                return [
                    'type' => 'turn.failed',
                    'turn_id' => $params['turn']['id'] ?? null,
                    'error' => $params['turn']['error'] ?? ['message' => 'codex turn ' . $status]
                ];
            }
            return [
                'type' => 'turn.completed',
                'turn_id' => $params['turn']['id'] ?? null,
                'usage' => $this->app_server_usage
            ];
        }
        if ($method === 'turn/failed') {
            $this->harness_turn_complete = true;
            return [
                'type' => 'turn.failed',
                'turn_id' => $params['turnId'] ?? null,
                'error' => $params['error'] ?? ['message' => $params['message'] ?? 'codex turn failed']
            ];
        }
        if ($method === 'error') {
            return [
                'type' => 'error',
                'turn_id' => $params['turnId'] ?? null,
                'willRetry' => ($params['willRetry'] ?? false) === true,
                'error' => $params['error'] ?? ['message' => $params['message'] ?? 'Harness error'],
                'message' =>
                    (string) ($params['message'] ??
                        json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ];
        }
        return null;
    }

    private function tomlString(string $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function harnessEnvironmentOverrides(): array
    {
        $overrides = $this->harnessMcpTokenEnvironment();
        $native_home = $this->native_codex_home;
        $shared_codex_home = $this->shared_codex_home;
        $prepareStore = false;
        if ($shared_codex_home === null) {
            $native_home = $this->harnessAuthStore('codex') ?? rtrim($this->userHome(), characters: '/') . '/.codex';
            $shared_codex_home =
                $this->harnessStore('codex') ??
                $native_home .
                    '/charly/' .
                    preg_replace('/[^a-zA-Z0-9_\-]/', replacement: '_', subject: (string) $this->session_id);
            $prepareStore = true;
        }
        if ($prepareStore) {
            $links = [];
            if (
                $shared_codex_home !== $native_home &&
                ($this->cli_auth_home !== null || $this->isRemote() || is_file($native_home . '/auth.json'))
            ) {
                $links[$shared_codex_home . '/auth.json'] = $native_home . '/auth.json';
            }
            $this->prepareHarnessStore([$native_home, $shared_codex_home], $links);
            $this->native_codex_home = $native_home;
            $this->shared_codex_home = $shared_codex_home;
        }
        $overrides['CODEX_HOME'] = $shared_codex_home;
        // the prompt is too large for an argument, so an isolated config.toml carries it.
        // config and skills stay run-specific while authentication can come from a
        // separate profile and sessions remain in this chat's persistent store
        if (($this->system_prompt === null && $this->cli_skills === []) || $this->isolate_harness_config !== true) {
            return $overrides;
        }
        $payload_home = dirname($this->payloadFile('codex/.root', ''));
        $skills = $this->placeSkills('codex/skills');
        $config =
            'project_doc_max_bytes = 0' .
            PHP_EOL .
            'sqlite_home = ' .
            $this->tomlString((string) $shared_codex_home) .
            PHP_EOL;
        if ($this->system_prompt !== null) {
            $config = 'instructions = ' . $this->tomlString($this->system_prompt) . PHP_EOL . $config;
        }
        $this->payloadFile('codex/config.toml', $config);
        $links = [$shared_codex_home . '/config.toml' => $payload_home . '/config.toml'];
        if ($skills !== null) {
            $links[$shared_codex_home . '/skills'] = $skills;
        }
        $this->prepareHarnessStore([$native_home, $shared_codex_home], $links);
        return $overrides;
    }

    protected function resetNativeEventStream(): void
    {
        $this->native_initial_turn_completed = false;
        $this->native_goal_turn_active = false;
        $this->native_goal_tool_calls = [];
        $this->native_usage_baseline = null;
    }

    /**
     * Follow the native rollout because Codex omits automatic goal turns from exec JSON output.
     *
     * @return array<int, string>|null
     */
    protected function nativeEventCommand(): ?array
    {
        if ($this->cli_session_id === null) {
            return null;
        }
        $sessionDirectory =
            $this->shared_codex_home !== null
                ? escapeshellarg($this->shared_codex_home . '/sessions')
                : '"$HOME/.codex/sessions"';
        $filePattern = '*-' . $this->cli_session_id . '.jsonl';
        $script =
            'directory=' .
            $sessionDirectory .
            '; file=""; ' .
            'while [ -z "$file" ]; do ' .
            'file=$(find "$directory" -type f -name ' .
            escapeshellarg($filePattern) .
            ' -print -quit 2>/dev/null); ' .
            '[ -n "$file" ] || sleep 0.1; done; exec tail -n 0 -F -- "$file"';
        if ($this->isRemote()) {
            return array_merge($this->sshCommand(), [$this->remoteShell($script)]);
        }
        return ['bash', '-c', $script];
    }

    /**
     * Expose only turns that Codex started after the explicitly requested turn completed.
     */
    protected function handleNativeEvent(array $event, object $result, ?\Closure $emit): void
    {
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $type = (string) ($payload['type'] ?? '');
        if ($this->handleNativeTurn($event, $type, $payload, $result, $emit)) {
            return;
        }
        if ($this->handleNativeActivity($event, $type, $payload, $result, $emit)) {
            return;
        }
        $this->handleNativeItems($event, $type, $payload, $result, $emit);
    }

    /**
     * Gate native goal output on an active turn.
     */
    private function handleNativeTurn(array $event, string $type, array $payload, object $result, ?\Closure $emit): bool
    {
        if (
            ($event['type'] ?? null) === 'event_msg' &&
            $type === 'token_count' &&
            $this->native_usage_baseline === null &&
            is_array($payload['info']['total_token_usage'] ?? null) &&
            is_array($payload['info']['last_token_usage'] ?? null)
        ) {
            $this->native_usage_baseline = [];
            foreach (['input_tokens', 'cached_input_tokens', 'output_tokens'] as $field) {
                $this->native_usage_baseline[$field] =
                    (int) ($payload['info']['total_token_usage'][$field] ?? 0) -
                    (int) ($payload['info']['last_token_usage'][$field] ?? 0);
            }
            return true;
        }
        if (($event['type'] ?? null) === 'event_msg' && $type === 'task_complete') {
            if (!$this->native_goal_turn_active) {
                $this->native_initial_turn_completed = true;
                return true;
            }
            $result->result->stop_reason = 'end_turn';
            $this->emitTranscript(
                id: 'codex-native-turn-' . ($payload['turn_id'] ?? ''),
                label: 'Turn completed',
                status: 'completed',
                capturesContent: false,
                kind: 'status'
            );
            return true;
        }
        if (($event['type'] ?? null) === 'event_msg' && $type === 'task_started') {
            if (!$this->native_initial_turn_completed) {
                return true;
            }
            $this->native_goal_turn_active = true;
            $this->emitTranscript(
                id: 'codex-native-turn-' . ($payload['turn_id'] ?? ''),
                label: 'Goal continuation started',
                status: 'running',
                capturesContent: false,
                kind: 'status'
            );
            return true;
        }
        if (!$this->native_goal_turn_active) {
            return true;
        }
        if (($event['type'] ?? null) === 'event_msg' && $type === 'agent_message') {
            $text = trim((string) ($payload['message'] ?? ''));
            if ($text === '') {
                return true;
            }
            $messageId = hash('sha256', ($event['timestamp'] ?? '') . '|' . ($payload['turn_id'] ?? '') . '|' . $text);
            $this->handleEvent(
                [
                    'type' => 'item.completed',
                    'item' => [
                        'id' => 'native-agent-' . $messageId,
                        'type' => 'agent_message',
                        'text' => $text,
                        'phase' => $payload['phase'] ?? null
                    ]
                ],
                $result,
                $emit
            );
            return true;
        }
        return false;
    }

    /**
     * Preserve native IDs for activity within a goal.
     */
    private function handleNativeActivity(
        array $event,
        string $type,
        array $payload,
        object $result,
        ?\Closure $emit
    ): bool {
        if (($event['type'] ?? null) === 'event_msg' && $type === 'mcp_tool_call_end') {
            $invocation = is_array($payload['invocation'] ?? null) ? $payload['invocation'] : [];
            $nativeResult = is_array($payload['result'] ?? null) ? $payload['result'] : [];
            $isError = array_key_exists('Err', $nativeResult);
            $mcpResult = $nativeResult['Ok'] ?? null;
            $errorText = '';
            if (!is_array($mcpResult)) {
                $error = $nativeResult['Err'] ?? $nativeResult;
                $errorText = is_string($error)
                    ? $error
                    : (json_encode($error, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?:
                    'Tool failed');
                $mcpResult = ['content' => [['type' => 'text', 'text' => $errorText]], 'isError' => true];
            }
            $this->handleEvent(
                [
                    'type' => 'item.completed',
                    'item' => [
                        'id' => (string) ($payload['call_id'] ?? ''),
                        'type' => 'mcp_tool_call',
                        'server' => (string) ($invocation['server'] ?? ''),
                        'tool' => (string) ($invocation['tool'] ?? ''),
                        'arguments' => $invocation['arguments'] ?? [],
                        'result' => $mcpResult,
                        'error' => $isError ? $errorText : null,
                        'status' => $isError || ($mcpResult['isError'] ?? false) === true ? 'failed' : 'completed'
                    ]
                ],
                $result,
                $emit
            );
            return true;
        }
        if (($event['type'] ?? null) === 'event_msg' && $type === 'patch_apply_end') {
            $changes = [];
            foreach (array_keys(is_array($payload['changes'] ?? null) ? $payload['changes'] : []) as $path) {
                $changes[] = ['path' => (string) $path];
            }
            $this->handleEvent(
                [
                    'type' => 'item.completed',
                    'item' => [
                        'id' => (string) ($payload['call_id'] ?? ''),
                        'type' => 'file_change',
                        'changes' => $changes,
                        'status' => ($payload['success'] ?? false) === true ? 'completed' : 'failed'
                    ]
                ],
                $result,
                $emit
            );
            return true;
        }
        if (($event['type'] ?? null) === 'event_msg' && $type === 'web_search_end') {
            $this->handleEvent(
                [
                    'type' => 'item.completed',
                    'item' => [
                        'id' => (string) ($payload['call_id'] ?? ''),
                        'type' => 'web_search',
                        'query' => (string) ($payload['query'] ?? ''),
                        'status' => 'completed'
                    ]
                ],
                $result,
                $emit
            );
            return true;
        }
        return false;
    }

    /**
     * Keep tool responses associated with their native calls.
     */
    private function handleNativeItems(
        array $event,
        string $type,
        array $payload,
        object $result,
        ?\Closure $emit
    ): void {
        if (
            ($event['type'] ?? null) === 'response_item' &&
            in_array($type, ['custom_tool_call', 'function_call'], strict: true)
        ) {
            $callId = (string) ($payload['call_id'] ?? ($payload['id'] ?? ''));
            $input = $payload['input'] ?? ($payload['arguments'] ?? null);
            $toolName = trim((string) ($payload['name'] ?? 'action')) ?: 'action';
            $this->native_goal_tool_calls[$callId] = ['name' => $toolName, 'input' => $input];
            $this->handleEvent(
                [
                    'type' => 'item.started',
                    'item' => [
                        'id' => $callId,
                        'type' => 'mcp_tool_call',
                        'server' => 'codex',
                        'tool' => $toolName,
                        'arguments' => is_array($input) ? $input : ['input' => $input],
                        'status' => 'running'
                    ]
                ],
                $result,
                $emit
            );
            return;
        }
        if (
            ($event['type'] ?? null) === 'response_item' &&
            in_array($type, ['custom_tool_call_output', 'function_call_output'], strict: true)
        ) {
            $callId = (string) ($payload['call_id'] ?? ($payload['id'] ?? ''));
            $call = $this->native_goal_tool_calls[$callId] ?? ['name' => 'action', 'input' => null];
            unset($this->native_goal_tool_calls[$callId]);
            $output = $payload['output'] ?? '';
            $content = [];
            foreach (is_array($output) ? $output : [['text' => $output]] as $block) {
                if (!is_array($block)) {
                    continue;
                }
                $text = $block['text'] ?? null;
                if (is_scalar($text)) {
                    $content[] = ['type' => 'text', 'text' => (string) $text];
                }
            }
            if ($content === []) {
                $content[] = [
                    'type' => 'text',
                    'text' => is_string($output)
                        ? $output
                        : (json_encode($output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?:
                        '')
                ];
            }
            $input = $call['input'] ?? null;
            $this->handleEvent(
                [
                    'type' => 'item.completed',
                    'item' => [
                        'id' => $callId,
                        'type' => 'mcp_tool_call',
                        'server' => 'codex',
                        'tool' => (string) ($call['name'] ?? 'action'),
                        'arguments' => is_array($input) ? $input : ['input' => $input],
                        'result' => ['content' => $content, 'isError' => false],
                        'status' => 'completed'
                    ]
                ],
                $result,
                $emit
            );
            return;
        }
        if (($event['type'] ?? null) === 'event_msg' && $type === 'context_compacted') {
            $this->emitTranscript(
                id: 'codex-compaction-' .
                    hash('sha256', (string) ($event['timestamp'] ?? uniqid('', more_entropy: true))),
                label: 'Context compacted',
                status: 'completed',
                capturesContent: false,
                kind: 'status'
            );
        }
    }

    protected function handleEvent(array $event, object $result, ?\Closure $emit): void
    {
        if (!$this->normalizeServerEvent($event)) {
            return;
        }
        $type = $event['type'] ?? null;

        if ($type === 'thread.started' && ($event['thread_id'] ?? false)) {
            $sessionId = (string) $event['thread_id'];
            $this->log($sessionId, 'harness session');
            $this->emitHarnessSession($emit, $sessionId);
            $this->emitHarnessLifecycleEvent($event);
            $this->emitAnthropicEvent($emit, [
                'type' => 'message_start',
                'message' => [
                    'type' => 'message',
                    'role' => 'assistant',
                    'model' => (string) $this->model,
                    'content' => [],
                    'stop_reason' => null,
                    'usage' => ['input_tokens' => 0, 'output_tokens' => 0]
                ]
            ]);
            return;
        }

        if (in_array($type, ['item.started', 'item.updated', 'item.completed'], strict: true)) {
            $item = is_array($event['item'] ?? null) ? $event['item'] : [];
            $item_type = (string) ($item['type'] ?? '');
            $supportedItemTypes = ['mcp_tool_call', 'command_execution', 'file_change', 'web_search', 'todo_list'];
            if (in_array($item_type, $supportedItemTypes, strict: true)) {
                $this->handleCodexTool($item_type, $item, $type, $result);

                return;
            }
        }

        if (
            $type === 'item.delta' ||
            $type === 'item.completed' ||
            ($type === 'item.started' && ($event['item']['type'] ?? '') === 'agent_message')
        ) {
            $this->handleCodexText($event, $type, $emit, $result);
            return;
        }

        if ($type === 'turn.completed') {
            $this->native_initial_turn_completed = true;
            $result->result->harness_success = true;
            if (($result->result->error->willRetry ?? false) === true) {
                unset($result->result->error);
            }
            $this->emitHarnessLifecycleEvent($event);
            $result->result->stop_reason = 'end_turn';
            // exec --json reports the thread total, which on a resumed thread includes every earlier turn
            $baseline = $this->native_usage_baseline ?? [];
            $result->result->usage = (object) [
                'input_tokens' => max(
                    0,
                    (int) ($event['usage']['input_tokens'] ?? 0) - ($baseline['input_tokens'] ?? 0)
                ),
                'cache_creation_input_tokens' => (int) ($event['usage']['cache_write_input_tokens'] ?? 0),
                'cache_read_input_tokens' => max(
                    0,
                    (int) ($event['usage']['cached_input_tokens'] ?? 0) - ($baseline['cached_input_tokens'] ?? 0)
                ),
                'output_tokens' => max(
                    0,
                    (int) ($event['usage']['output_tokens'] ?? 0) - ($baseline['output_tokens'] ?? 0)
                )
            ];
            $this->emitAnthropicEvent($emit, [
                'type' => 'message_delta',
                'delta' => ['stop_reason' => 'end_turn', 'stop_sequence' => null],
                'usage' => (array) $result->result->usage
            ]);
            $this->emitAnthropicEvent($emit, ['type' => 'message_stop']);
            return;
        }

        if ($type === 'turn.failed' || $type === 'error') {
            $result->result->error = (object) [
                'message' =>
                    (string) ($event['message'] ??
                        (is_array($event['error'] ?? null)
                            ? json_encode($event['error'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                            : $event['error'] ?? 'codex turn failed'))
            ];
            if ($type === 'error' && ($event['willRetry'] ?? false) === true) {
                // Keep the failure pending until an explicit successful completion, even if partial text arrives.
                $result->result->error->willRetry = true;
                $event['type'] = 'warning';
            }
        }
        $this->emitHarnessLifecycleEvent($event);
    }

    /**
     * Keep non-text MCP data separate from the transcript preview.
     */
    private function codexToolOutput(string $item_type, bool $isMcp, array $item): array
    {
        $toolOutput = '';
        $transcriptOutput = '';
        if ($isMcp) {
            $mcpResult = is_array($item['result'] ?? null) ? $item['result'] : [];
            $outputParts = [];
            $hasNonTextContent = false;
            foreach ($mcpResult['content'] ?? [] as $block) {
                if (isset($block['text'])) {
                    $outputParts[] = (string) $block['text'];
                }
                if (($block['type'] ?? 'text') !== 'text') {
                    $hasNonTextContent = true;
                }
            }
            $transcriptOutput = match (true) {
                $outputParts !== [] => implode(PHP_EOL, $outputParts),
                is_array($item['error'] ?? null) => json_encode(
                    $item['error'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                ) ?:
                '',
                default => (string) ($item['error'] ?? '')
            };

            $additionalResultData = array_diff_key($mcpResult, [
                'content' => true,
                'structuredContent' => true,
                'structured_content' => true
            ]);
            $hasStructuredContent =
                ($mcpResult['structuredContent'] ?? ($mcpResult['structured_content'] ?? null)) !== null;
            $toolOutput =
                $hasNonTextContent || $hasStructuredContent || $additionalResultData !== []
                    ? (json_encode(
                        $mcpResult,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                    ) ?:
                    $transcriptOutput)
                    : $transcriptOutput;
        }
        if ($item_type === 'command_execution') {
            $toolOutput = (string) ($item['aggregated_output'] ?? '');
            $transcriptOutput = ['output' => $toolOutput, 'exit_code' => $item['exit_code'] ?? null];
        }
        if (in_array($item_type, ['file_change', 'web_search', 'todo_list'], strict: true)) {
            $toolOutput = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
            $transcriptOutput = $item;
        }
        $toolFailed =
            ($item['status'] ?? 'completed') !== 'completed' ||
            ($isMcp && ($item['result']['isError'] ?? false) === true) ||
            ($item_type === 'command_execution' && (int) ($item['exit_code'] ?? 0) !== 0);

        return [$toolOutput, $transcriptOutput, $toolFailed];
    }

    /**
     * Include hidden tool calls in model history without exposing their inputs.
     */
    private function completeCodexTool(
        bool $isMcp,
        string $item_type,
        bool $hiddenSkill,
        array $item,
        string $tool_name,
        mixed $tool_input,
        string $label,
        bool $toolFailed,
        mixed $transcriptOutput,
        object $result,
        mixed $toolOutput
    ): void {
        if ($hiddenSkill) {
            $skillInput = json_encode($tool_input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
            preg_match('#/skills/([^/]+)/SKILL\.md#', $skillInput, $skillMatch);
            $this->emitTranscript(
                (string) ($item['id'] ?? ''),
                'Loaded skill ' . ($skillMatch[1] ?? 'instructions'),
                $toolFailed ? 'error' : 'completed',
                $toolFailed ? $transcriptOutput : null
            );
        }
        if (!$hiddenSkill) {
            $this->emitTranscript(
                (string) ($item['id'] ?? ''),
                $label,
                $toolFailed ? 'error' : 'completed',
                $isMcp ? $item['result'] ?? ($item['error'] ?? null) : $transcriptOutput,
                true,
                $item_type === 'todo_list' ? 'plan' : 'tool'
            );
        }

        // the cli runs its tools itself, so every completed operation is
        // retained in the canonical session even when the visible transcript is shortened
        if ($tool_input === []) {
            $tool_input = new \stdClass();
        }
        $result->result->content[] = (object) [
            'type' => 'tool_use',
            'id' => (string) ($item['id'] ?? ''),
            'name' => $tool_name,
            'input' => $tool_input
        ];
        $result->result->content[] = (object) [
            'type' => 'tool_result',
            'tool_use_id' => (string) ($item['id'] ?? ''),
            'is_error' => $toolFailed,
            'content' => $toolOutput
        ];
    }

    /**
     * Wait for complete command arguments before showing tool activity.
     */
    private function handleCodexTool(string $item_type, array $item, string $type, object $result): void
    {
        $isMcp = $item_type === 'mcp_tool_call';
        $tool_name = match (true) {
            $isMcp => ($item['server'] ?? '') . '__' . ($item['tool'] ?? ''),
            $item_type === 'command_execution' => 'shell',
            default => $item_type
        };

        $tool_input = match ($item_type) {
            'mcp_tool_call' => $item['arguments'] ?? [],
            'command_execution' => ['command' => $item['command'] ?? ''],
            'file_change' => ['changes' => $item['changes'] ?? []],
            'web_search' => ['query' => $item['query'] ?? ''],
            'todo_list' => ['items' => $item['items'] ?? []]
        };
        $hiddenSkill = $this->isHarnessSkillTool($tool_name, $tool_input);
        if ($hiddenSkill) {
            if ($type !== 'item.completed') {
                return;
            }
        }

        $label = $this->toolTranscriptLabel($tool_name, $tool_input);
        if ($item_type === 'file_change') {
            $paths = [];
            foreach ($item['changes'] ?? [] as $change) {
                if (is_array($change) && trim((string) ($change['path'] ?? '')) !== '') {
                    $paths[] = (string) $change['path'];
                }
            }
            $label = $paths === [] ? 'Changed files' : 'Changed ' . implode(', ', $paths);
        }
        if ($item_type === 'web_search') {
            $label =
                trim((string) ($item['query'] ?? '')) === ''
                    ? 'Searched the web'
                    : 'Searched ' . trim((string) $item['query']);
        }
        if ($item_type === 'todo_list') {
            $label = 'Updated plan';
        }

        [$toolOutput, $transcriptOutput, $toolFailed] = $this->codexToolOutput($item_type, $isMcp, $item);

        if ($type !== 'item.completed') {
            $ready = $item_type !== 'command_execution' || trim((string) ($item['command'] ?? '')) !== '';
            if ($ready) {
                $this->emitTranscript(
                    (string) ($item['id'] ?? ''),
                    $label,
                    'running',
                    $type === 'item.updated' ? $item : $tool_input,
                    true,
                    $item_type === 'todo_list' ? 'plan' : 'tool'
                );
            }
            return;
        }
        $this->completeCodexTool(
            $isMcp,
            $item_type,
            $hiddenSkill,
            $item,
            $tool_name,
            $tool_input,
            $label,
            $toolFailed,
            $transcriptOutput,
            $result,
            $toolOutput
        );
    }

    /**
     * Reconcile incremental text with completed items.
     */
    private function codexTextDelta(array $event, bool $thinking, string $existing, string $type, string $text): string
    {
        if ($type === 'item.completed' && $text === '' && $thinking) {
            $text = implode(
                "\n\n",
                array_filter(
                    array_map(
                        static fn(mixed $part): string => is_array($part)
                            ? (string) ($part['text'] ?? '')
                            : (string) $part,
                        ($event['item']['summary'] ?? []) !== []
                            ? $event['item']['summary']
                            : $event['item']['content'] ?? []
                    ),
                    static fn(string $part): bool => $part !== ''
                )
            );
        }
        return match (true) {
            $type === 'item.delta' => $text,
            str_starts_with($text, $existing) => substr($text, strlen($existing)),
            default => ''
        };
    }

    /**
     * Preserve native text phases while emitting incremental output.
     */
    private function handleCodexText(array $event, string $type, ?\Closure $emit, object $result): void
    {
        $item_type = $event['item']['type'] ?? null;
        $text = (string) ($event['item']['text'] ?? '');
        if (!in_array($item_type, ['agent_message', 'reasoning'], strict: true)) {
            $this->emitHarnessLifecycleEvent($event);
            return;
        }
        $thinking = $item_type === 'reasoning';
        $id = (string) ($event['item']['id'] ?? 'item-' . count($this->streamed_items));
        $existing = $this->streamed_items[$id]['text'] ?? '';
        if (
            $type === 'item.delta' &&
            $existing !== '' &&
            ($event['item']['part'] ?? null) !== ($this->streamed_items[$id]['part'] ?? null)
        ) {
            $text = "\n\n" . $text;
        }
        $delta = $this->codexTextDelta($event, $thinking, $existing, $type, $text);

        if (($delta !== '' || $type === 'item.started') && !isset($this->streamed_items[$id])) {
            $this->streamed_items[$id] = ['text' => '', 'index' => count($this->streamed_items)];
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_start',
                'index' => $this->streamed_items[$id]['index'],
                'content_block' => $thinking
                    ? ['type' => 'thinking', 'thinking' => '']
                    : ['type' => 'text', 'text' => '', 'id' => $id, 'phase' => $event['item']['phase'] ?? null]
            ]);
        }
        if (
            !$thinking &&
            isset($this->streamed_items[$id]) &&
            in_array($event['item']['phase'] ?? null, ['commentary', 'final_answer'], strict: true)
        ) {
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_metadata',
                'index' => $this->streamed_items[$id]['index'],
                'phase' => $event['item']['phase']
            ]);
        }
        if ($delta !== '') {
            $this->streamed_items[$id]['text'] .= $delta;
            $this->streamed_items[$id]['part'] = $event['item']['part'] ?? null;
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_delta',
                'index' => $this->streamed_items[$id]['index'],
                'delta' => $thinking
                    ? ['type' => 'thinking_delta', 'thinking' => $delta]
                    : ['type' => 'text_delta', 'text' => $delta]
            ]);
        }
        if ($type === 'item.completed') {
            if (isset($this->streamed_items[$id])) {
                $this->emitAnthropicEvent($emit, [
                    'type' => 'content_block_stop',
                    'index' => $this->streamed_items[$id]['index']
                ]);
            }
            if (!$thinking && ($text !== '' || $existing !== '')) {
                $result->result->content[] = (object) [
                    'type' => 'text',
                    'text' => $text !== '' ? $text : $existing
                ];
            }
        }
    }

    /**
     * Consume steering receipts before projecting server events.
     */
    private function normalizeServerEvent(array &$event): bool
    {
        $requestId = $event['id'] ?? null;
        if (is_int($requestId) && isset($this->app_server_steering_requests[$requestId]) && !isset($event['method'])) {
            $id = $this->app_server_steering_requests[$requestId];
            unset($this->app_server_steering_requests[$requestId]);
            if (($event['result']['turnId'] ?? null) === $this->app_server_turn_id) {
                $this->steeringReceipt($id, 'accepted');
                return false;
            }
            if (
                ($event['error']['code'] ?? null) === -32_600 &&
                ($event['error']['message'] ?? null) === 'no active turn to steer'
            ) {
                $this->steeringReceipt($id, 'not_accepted');
            }
            return false;
        }
        if (isset($event['method'])) {
            $normalized = $this->normalizeAppServerEvent($event);
            if ($normalized === null) {
                return false;
            }
            $event = $normalized;
        }
        return true;
    }
}

trait ProfileModelCatalog
{
    /**
     * Expand only known profile roots on the remote host, never caller-supplied path components.
     */
    private function remoteCatalogPath(string $file): string
    {
        $roots = [
            '$HOME/.pi/agent/' => '"${PI_CODING_AGENT_DIR:-$HOME/.pi/agent}"/',
            '$HOME/.hermes/' => '"${HERMES_HOME:-$HOME/.hermes}"/',
            '$HOME/.local/share/' => '"${XDG_DATA_HOME:-$HOME/.local/share}"/',
            '$HOME/.config/' => '"${XDG_CONFIG_HOME:-$HOME/.config}"/',
            '$HOME/' => '"$HOME"/'
        ];
        foreach ($roots as $prefix => $root) {
            if (str_starts_with($file, $prefix)) {
                return $root . escapeshellarg(substr($file, strlen($prefix)));
            }
        }
        return escapeshellarg($file);
    }

    /**
     * A login change in the same profile must also invalidate the old catalog.
     */
    protected function modelCatalogKey(): ?string
    {
        $scope = [parent::modelCatalogKey()];
        $remote = $this->isRemote();
        $home = $remote ? '$HOME' : (getenv('HOME') ?: '/root');
        $tool = $this->name === 'claudecode' ? 'claude' : $this->name;
        $profile = $this->harnessAuthStore($tool);
        $profile ??= $this instanceof ai_sdk_harness ? $this->harnessStore($tool) : null;
        $environment = $remote ? [] : getenv();
        $directory = match ($tool) {
            'antigravity' => ($profile ?? $home) . '/.gemini/antigravity-cli',
            'pi' => $profile ?? ($environment['PI_CODING_AGENT_DIR'] ?? $home . '/.pi/agent'),
            'hermes' => $profile ?? ($environment['HERMES_HOME'] ?? $home . '/.hermes'),
            'opencode' => ($profile !== null
                ? $profile . '/data'
                : $environment['XDG_DATA_HOME'] ?? $home . '/.local/share') . '/opencode',
            default => $profile ?? $home . '/.' . $tool
        };
        $files = array_map(
            static fn(string $name): string => $directory . '/' . $name,
            self::MODEL_CATALOG_FILES[$tool] ?? ['auth.json']
        );
        $database = null;
        if ($tool === 'opencode') {
            $database =
                $profile === null && isset($environment['OPENCODE_DB'])
                    ? $environment['OPENCODE_DB']
                    : $directory . '/opencode.db';
            $config = $profile !== null ? $profile . '/config' : $environment['XDG_CONFIG_HOME'] ?? null;
            $config = ($config ?: $home . '/.config') . '/opencode/opencode.json';
            $files[] = $config;
            $files[] = $config . 'c';
            if ($profile === null && ($environment['OPENCODE_CONFIG'] ?? '') !== '') {
                $files[] = $environment['OPENCODE_CONFIG'];
            }
        }
        $scope[] = [$this->isolate_harness_config, $this->isolate_harness_config ? null : $this->workdir];
        $scope[] = $files;
        if ($remote) {
            $command =
                'for file in ' .
                implode(' ', array_map($this->remoteCatalogPath(...), $files)) .
                ($tool === 'opencode' && $profile === null ? ' "${OPENCODE_CONFIG:-}"' : '') .
                '; do if [ -f "$file" ]; then sha256sum < "$file" || exit 1; else echo missing; fi; done';
            if ($database !== null) {
                $command .=
                    '; db=' .
                    $this->remoteCatalogPath($database) .
                    ($profile === null ? '; db="${OPENCODE_DB:-$db}"' : '') .
                    '; for db in "$db" "$db-wal"' .
                    '; do if [ -f "$db" ]; then stat -c "%i:%s:%y" "$db"; fi; done';
            }
            $command .=
                '; env -0 | grep -zE "^[^=]*(_API_KEY|_AUTH_TOKEN|_BASE_URL|_HOME|_AGENT_DIR|_DB|PI_OFFLINE|OPENCODE_CONFIG(_CONTENT)?)=" | sort -z | sha256sum';
            try {
                $scope[] = $this->captureRemoteCommand($command, '', 'identify model profile');
            } catch (\RuntimeException) {
                return null;
            }
        }
        if (!$remote) {
            $environment = array_filter(
                $environment,
                static fn(string $key): bool => preg_match(
                    '/(_API_KEY|_AUTH_TOKEN|_BASE_URL|^PI_OFFLINE|^OPENCODE_CONFIG_CONTENT|^OPENCODE_DB)$/',
                    $key
                ) === 1,
                ARRAY_FILTER_USE_KEY
            );
            ksort($environment);
            $scope[] = $environment;
            foreach ($files as $file) {
                clearstatcache(true, $file);
                $digest = is_file($file) ? hash_file('sha256', $file) : null;
                if ($digest === false) {
                    return null;
                }
                $scope[] = $digest;
            }
            if ($database !== null) {
                foreach ([$database, $database . '-wal'] as $file) {
                    clearstatcache(true, $file);
                    $scope[] = is_file($file) ? [fileinode($file), filesize($file), filemtime($file)] : null;
                }
            }
        }
        return hash('sha256', serialize($scope));
    }

    /**
     * Only the active CLI profile determines which models can be selected.
     */
    public function fetchModels(): array
    {
        $models = $this->cachedProviderModels();
        if ($this instanceof ai_antigravity) {
            $this->modelLabels = array_column($models, 'native_label', 'name');
        }
        if ($this->harness_provider !== null && $this instanceof ai_bridge_harness) {
            $models = array_values(
                array_filter(
                    $models,
                    fn(array $model): bool => str_starts_with($model['name'], $this->harness_provider . '/')
                )
            );
            if ($models !== [] && !in_array(true, array_column($models, 'default'), strict: true)) {
                $models[0]['default'] = true;
            }
        }
        if ($this instanceof ai_sdk_harness || $this instanceof ai_antigravity) {
            $catalogs = [];
            foreach ($models as $index => $model) {
                if ($this instanceof ai_sdk_harness) {
                    [$provider, $id] = explode('/', $model['name'], limit: 2);
                }
                if ($this instanceof ai_antigravity) {
                    $id = $model['name'];
                    $provider = str_starts_with($id, 'claude-') ? 'anthropic' : 'google';
                }
                $catalogs[$provider] ??= array_column($this->fetchModelsDevProvider($provider), null, 'name');
                $metadata = $catalogs[$provider][$id] ?? [];
                unset($metadata['default'], $metadata['test']);
                $models[$index] = array_filter($model, static fn(mixed $value): bool => $value !== null) + $metadata;
                if ($this instanceof ai_sdk_harness) {
                    $models[$index]['costs'] = array_filter(
                        $model['costs'] ?? [],
                        static fn(mixed $rate): bool => $rate !== null
                    ) +
                        ($metadata['costs'] ?? []) + ['input' => null, 'input_cached' => null, 'output' => null];
                }
            }
        }
        return $this->normalizeAndEnrichModels($models);
    }

    /**
     * Rebind the catalog without replacing a model explicitly selected by the caller.
     */
    public function setCliStorage(?string $cli_session_home, ?string $cli_auth_home): static
    {
        $previous = [$this->cli_session_home, $this->cli_auth_home];
        parent::setCliStorage($cli_session_home, $cli_auth_home);
        if ($this->session_id === null) {
            return $this;
        }
        if ($previous !== [$this->cli_session_home, $this->cli_auth_home]) {
            $this->harness_store = null;
            if ($this instanceof ai_codex) {
                $this->native_codex_home = null;
                $this->shared_codex_home = null;
            }
        }
        $this->models = $this->fetchModels();
        if ($this->uses_default_model) {
            $this->model = $this->getDefaultModel();
        }
        return $this;
    }
}

abstract class ai_bridge_harness extends ai_harness
{
    use HarnessBridgeEvents;

    private const REASONING_PREVIEW_BYTES = 32_768;

    protected bool $message_started = false;

    protected int $content_block_index = 0;

    /**
     * The native runner owns model retries; a second invocation admits a new prompt.
     */
    protected function retriesWholeRequest(): bool
    {
        return false;
    }

    /**
     * Preserve even fractional-cent native costs without a catalog-price fallback.
     */
    protected function addCosts(mixed $response, array &$return): void
    {
        if ($this->name === 'opencode' && !str_starts_with((string) $this->model, 'openrouter/')) {
            parent::addCosts($response, $return);
            return;
        }
        $return['costs'] += $this->harness_costs ?? 0.0;
        $return['output_tokens'] =
            ($return['output_tokens'] ?? 0) + (int) ($response->result->usage->output_tokens ?? 0);
    }

    /**
     * Keep only native failure identifiers and timing, not provider payloads.
     */
    private function bridgeErrorDetails(array $event, object $turn): array
    {
        $error = is_array($event['error'] ?? null) ? $event['error'] : [];
        $data = is_array($error['data'] ?? null) ? $error['data'] : [];
        $model = explode('/', (string) $this->model, limit: 2);
        $type = $error['type'] ?? ($error['name'] ?? $this->name . '.run');
        $providerError = str_starts_with($type, 'provider.') || $type === 'APIError';
        $status = $error['status'] ?? ($data['statusCode'] ?? null);
        $headers = array_change_key_case((array) ($error['responseHeaders'] ?? ($data['responseHeaders'] ?? [])));
        $requestId =
            $error['requestID'] ??
            ($error['requestId'] ??
                ($data['requestID'] ??
                    ($data['requestId'] ?? ($headers['x-request-id'] ?? ($headers['request-id'] ?? null)))));
        $phase = $event['phase'] ?? ($providerError ? 'inference' : 'run');
        return array_filter(
            [
                'type' => $type,
                'source' => $providerError ? 'provider' : $this->name,
                'provider' => $data['providerID'] ?? (isset($model[1]) ? $model[0] : null),
                'model' => $data['modelID'] ?? ($model[1] ?? $model[0]),
                'phase' => $phase,
                'delivery' => match ($phase) {
                    'startup' => 'not_submitted',
                    'steering' => 'unknown',
                    default => isset($turn->prompt_id) || isset($turn->assistant_id) ? 'accepted' : 'unknown'
                },
                'native_prompt_id' => $event['promptID'] ?? ($phase === 'steering' ? null : $turn->prompt_id ?? null),
                'native_request_id' => $event['requestID'] ?? null,
                'native_request_session_id' => isset($event['requestID']) ? $event['sessionID'] ?? null : null,
                'native_request_status' => $event['requestStatus'] ?? null,
                'native_outcome' => $event['nativeOutcome'] ?? null,
                'native_input_ids' => $event['nativeInputIDs'] ?? null,
                'native_completion_id' => $event['nativeCompletionID'] ?? null,
                'native_message_id' => $event['nativeMessageID'] ?? null,
                'native_event_id' => $event['nativeEventID'] ?? null,
                'http_status' => is_int($status) && $status >= 100 && $status <= 599 ? $status : null,
                'request_id' =>
                    is_string($requestId) && preg_match('/^[a-zA-Z0-9._:\/-]{1,200}$/D', $requestId) === 1
                        ? $requestId
                        : null,
                'retry_attempt' => $event['attempt'] ?? ($turn->retry['retry_attempt'] ?? null),
                'next_retry_at' => $event['nextRetryAt'] ?? null,
                'last_scheduled_retry_at' => $event['type'] === 'error' ? $turn->retry['next_retry_at'] ?? null : null,
                'retry_after_ms' => $error['retryAfterMs'] ?? ($data['retryAfterMs'] ?? null),
                'occurred_at' => $event['timestamp'] ?? null
            ],
            static fn(mixed $value): bool => $value !== null && $value !== ''
        );
    }

    /**
     * Require the client to confirm a native terminal outcome.
     */
    protected function makeApiCall(?array $args = null): mixed
    {
        $this->message_started = false;
        $result = parent::makeApiCall($args);
        $this->harness_empty_response_allowed = false;
        $turn = $result->result;
        if (isset($turn->background_jobs)) {
            $turn->background_jobs = array_values($turn->background_jobs);
            if ($this->stream_response?->result !== null) {
                $this->stream_response->result->background_jobs = $turn->background_jobs;
            }
        }
        if (isset($turn->native_inputs) && $this->stream_response?->result !== null) {
            $this->stream_response->result->native_inputs = $turn->native_inputs;
        }
        if (isset($turn->native_automation_history) && $this->stream_response?->result !== null) {
            $this->stream_response->result->native_automation_history = $turn->native_automation_history;
        }
        if (isset($turn->prompt_id)) {
            $turn->native_turn = [
                'session_id' => $this->cli_session_id,
                'prompt_id' => $turn->prompt_id,
                'assistant_message_ids' => array_keys($turn->assistant_message_ids ?? [])
            ];
            if ($this->stream_response?->result !== null) {
                $this->stream_response->result->native_turn = $turn->native_turn;
            }
        }
        $error = $turn->error ?? null;
        if (
            $error !== null &&
            (($error->details['phase'] ?? null) === 'steering' ||
                !in_array(
                    $error->details['type'] ?? null,
                    ['unknown', $this->name . '.delivery_unverified'],
                    strict: true
                ))
        ) {
            return $result;
        }
        $runnerSucceeded =
            !$this->aborted && $this->harness_exit_code === 0 && ($result->result->harness_success ?? false) === true;
        if ($error === null && $runnerSucceeded && $result->result->stop_reason === 'end_turn') {
            $this->harness_empty_response_allowed = true;
            $this->emitTranscript('turn', 'Turn completed', 'completed', null, false, 'status');
            return $result;
        }
        if ($error === null) {
            $this->handleEvent(
                [
                    'type' => 'error',
                    'phase' => 'reconcile',
                    'error' => [
                        'type' => $this->name . '.unverified_turn',
                        'message' =>
                            $this->title . ' exited without a verified successful turn; the prompt was not replayed.'
                    ]
                ],
                $result,
                $this->stream_callback
            );
        }
        if ($this->stream === true && ($this->stream_response->result ?? null) !== null) {
            $this->stream_response->result->stop_reason = $result->result->stop_reason;
            if (($result->result->error ?? null) !== null) {
                $this->stream_response->result->error = $result->result->error;
            }
        }
        return $result;
    }

    /**
     * Map native step and usage events without exposing session metadata.
     */
    protected function emitHarnessLifecycleEvent(array $event): void
    {
        $this->log($event, 'harness event');
        $type = (string) ($event['type'] ?? '');
        if ($type === 'step_start') {
            $this->emitTranscript('turn', 'Turn started', 'running', null, false, 'status');
            return;
        }
        if ($type === 'step_finish') {
            $tokens = $event['part']['tokens'] ?? [];
            $this->emitTranscript(
                'usage',
                'Token usage',
                'completed',
                [
                    'input_tokens' => $tokens['input'] ?? 0,
                    'output_tokens' => $tokens['output'] ?? 0,
                    'cache_read_input_tokens' => $tokens['cache']['read'] ?? 0,
                    'cache_creation_input_tokens' => $tokens['cache']['write'] ?? 0,
                    'cost' => $event['part']['cost'] ?? null
                ],
                false,
                'usage'
            );
            return;
        }
        if ($type === 'error') {
            $turnStarted = isset($this->transcript_labels['turn']);
            $this->emitTranscript(
                $turnStarted ? 'turn' : null,
                'Error',
                'error',
                $event['detail'] ?? 'Harness error',
                false,
                $turnStarted ? 'status' : 'error'
            );
        }
    }

    /**
     * Keep the control channel open for Stop even without steering enabled.
     */
    protected function harnessKeepsStdinOpen(): bool
    {
        return true;
    }

    /**
     * Deliver Stop to the native runner even across an SSH stdin pipe.
     */
    protected function requestHarnessStop(array $pipes): bool
    {
        $stop = "{\"stop\":true}\n";
        return is_resource($pipes[0]) && fwrite($pipes[0], $stop) === strlen($stop);
    }

    /**
     * Activate native session steering only for callers supplying follow-up input.
     */
    protected function harnessSupportsSteering(): bool
    {
        return $this->input_callback instanceof \Closure;
    }

    /**
     * Frame multiline prompts independently on the bridge's shared input pipe.
     */
    protected function harnessInput(string $prompt): string
    {
        $prompt = $this->appendFileNote($prompt);
        return json_encode(
            [
                'text' => $prompt,
                ...$this->harness_steer_id !== null ? ['steering_id' => $this->harness_steer_id] : []
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) . "\n";
    }
}

class ai_opencode extends ai_bridge_harness
{
    protected const PROVIDER_KEY_VARIABLES = [
        'opencode-go' => 'OPENCODE_API_KEY',
        'synthetic' => 'SYNTHETIC_API_KEY',
        'openrouter' => 'OPENROUTER_API_KEY'
    ];

    protected ?array $automation_history_state = null;

    /**
     * Resume read-only timer history from a previously persisted, authorized native snapshot.
     */
    public function setOpenCodeAutomationHistoryState(?array $state): static
    {
        $this->automation_history_state = $state;
        return $this;
    }

    public ?string $provider = 'OpenCode';

    public ?string $title = 'OpenCode';

    public ?string $name = 'opencode';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect width="512" height="512" fill="#131010"/><path d="M320 224v128H192V224h128Z" fill="#5A5858"/><path fill="white" fill-rule="evenodd" d="M384 416H128V96h256v320Zm-64-256H192v192h128V160Z" clip-rule="evenodd"/></svg>
    SVG;

    protected ?string $url = null;

    public array $models = [
        [
            'name' => 'opencode-go/kimi-k3',
            'context_length' => 1_048_576,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 3e-6, 'input_cached' => 3e-7, 'output' => 1.5e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['max'],
            'default' => true
        ],
        [
            'name' => 'opencode-go/claude-haiku-5-5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1e-7, 'input_cached' => 1e-8, 'output' => 5e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/deepseek-v4.1-flash',
            'context_length' => 1_000_000,
            'max_output_tokens' => 384_000,
            'costs' => ['input' => 1.5e-7, 'input_cached' => 3e-9, 'output' => 6e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/deepseek-v4.1-flash-fast',
            'context_length' => 1_000_000,
            'max_output_tokens' => 384_000,
            'costs' => ['input' => 3e-7, 'input_cached' => 6e-9, 'output' => 1.2e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/gemini-4-argon',
            'context_length' => 1_048_576,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 4e-6, 'input_cached' => 2e-7, 'output' => 2e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => true,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/glm-5.3',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 1.4e-6, 'input_cached' => 2.6e-7, 'output' => 4.4e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/glm-5.3-fast',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 2.8e-6, 'input_cached' => 5.2e-7, 'output' => 8.8e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/glm-5.3-flash',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 1.5e-7, 'input_cached' => 3e-8, 'output' => 5e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/glm-5.4',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 1.4e-6, 'input_cached' => 2.6e-7, 'output' => 4.4e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/gpt-5.6-luna',
            'context_length' => 1_050_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 2e-7, 'input_cached' => 2e-8, 'output' => 1.2e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['none', 'low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/gpt-6-luna',
            'context_length' => 1_050_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1e-7, 'input_cached' => 1e-8, 'output' => 5e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['none', 'low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/grok-4.7',
            'context_length' => 500_000,
            'max_output_tokens' => 500_000,
            'costs' => ['input' => 2e-6, 'input_cached' => 5e-7, 'output' => 6e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/hy4',
            'context_length' => 1_048_576,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 8.34e-7, 'input_cached' => 4.2e-8, 'output' => 2.501e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['none', 'high'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/hy4-flash',
            'context_length' => 1_048_576,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 7e-8, 'input_cached' => 3e-9, 'output' => 2.81e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['none', 'high'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/kimi-k3.1-pro',
            'context_length' => 1_048_576,
            'max_output_tokens' => 1_048_576,
            'costs' => ['input' => 2e-6, 'input_cached' => 2e-7, 'output' => 1e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/kimi-k3.1-pro-fast',
            'context_length' => 1_048_576,
            'max_output_tokens' => 1_048_576,
            'costs' => ['input' => 4e-6, 'input_cached' => 4e-7, 'output' => 2e-5],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/longcat-2.5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 262_144,
            'costs' => ['input' => 3e-7, 'input_cached' => 6e-9, 'output' => 1.2e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'opencode-go/mimo-v2.6-flash',
            'context_length' => 1_048_576,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 1.4e-7, 'input_cached' => 2.8e-9, 'output' => 2.8e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => true,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'opencode-go/mimo-v2.6-pro',
            'context_length' => 1_048_576,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 4.35e-7, 'input_cached' => 3.625e-9, 'output' => 8.7e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => true,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'opencode-go/minimax-m3.1-flash',
            'context_length' => 1_000_000,
            'max_output_tokens' => 524_288,
            'costs' => ['input' => 1.5e-7, 'input_cached' => 1.5e-8, 'output' => 6e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/minimax-m4',
            'context_length' => 1_000_000,
            'max_output_tokens' => 262_144,
            'costs' => ['input' => 8e-7, 'input_cached' => 5e-8, 'output' => 3.1e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/muse-ember-1.1',
            'context_length' => 1_048_576,
            'max_output_tokens' => 270_000,
            'costs' => ['input' => 7e-8, 'input_cached' => 2e-9, 'output' => 3.5e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/qwen3.8-flash',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 1.5e-7, 'input_cached' => 1.6e-8, 'output' => 4.7e-7],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'xhigh'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/qwen3.8-max',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 2e-6, 'input_cached' => 2.5e-7, 'output' => 6e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'xhigh'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/qwen4-max',
            'context_length' => 1_000_000,
            'max_output_tokens' => 262_144,
            'costs' => ['input' => 1.5e-6, 'input_cached' => 7.5e-8, 'output' => 4.5e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high', 'xhigh'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/step-5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 1e-6, 'input_cached' => 1e-7, 'output' => 2.7e-6],
            'supports_temperature' => true,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/grok-4.5',
            'context_length' => 500_000,
            'max_output_tokens' => 500_000,
            'costs' => ['input' => 2e-6, 'input_cached' => 5e-7, 'output' => 6e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/glm-5.2',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 1.4e-6, 'input_cached' => 2.6e-7, 'output' => 4.4e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/qwen3.7-max',
            'context_length' => 1_000_000,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 2.5e-6, 'input_cached' => 5e-7, 'output' => 7.5e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/minimax-m3',
            'context_length' => 1_000_000,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 3e-7, 'input_cached' => 6e-8, 'output' => 1.2e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'opencode-go/deepseek-v4-pro',
            'context_length' => 1_000_000,
            'max_output_tokens' => 384_000,
            'costs' => ['input' => 4.35e-7, 'input_cached' => 3.625e-9, 'output' => 8.7e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/kimi-k2.6',
            'context_length' => 262_144,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 9.499_999_999_999_999e-7, 'input_cached' => 1.6e-7, 'output' => 4e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/mimo-v2.5-pro',
            'context_length' => 1_048_576,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 4.35e-7, 'input_cached' => 3.625e-9, 'output' => 8.7e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'opencode-go/kimi-k2.7-code',
            'context_length' => 262_144,
            'max_output_tokens' => 262_144,
            'costs' => ['input' => 9.499_999_999_999_999e-7, 'input_cached' => 1.9e-7, 'output' => 4e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ],
        [
            'name' => 'opencode-go/hy3',
            'context_length' => 256_000,
            'max_output_tokens' => 64_000,
            'costs' => ['input' => 1.4e-7, 'input_cached' => 3.5e-8, 'output' => 5.8e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['low', 'high'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/deepseek-v4-flash',
            'context_length' => 1_000_000,
            'max_output_tokens' => 384_000,
            'costs' => ['input' => 1.4e-7, 'input_cached' => 2.8e-9, 'output' => 2.8e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/glm-5.1',
            'context_length' => 202_752,
            'max_output_tokens' => 32_768,
            'costs' => ['input' => 1.4e-6, 'input_cached' => 2.6e-7, 'output' => 4.4e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/qwen3.6-plus',
            'context_length' => 1_000_000,
            'max_output_tokens' => 65_536,
            'costs' => ['input' => 5e-7, 'input_cached' => 5.000_000_000_000_000_4e-8, 'output' => 3e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/qwen3.7-plus',
            'context_length' => 1_000_000,
            'max_output_tokens' => 65_536,
            'costs' => [
                'input' => 4.000_000_000_000_000_3e-7,
                'input_cached' => 4e-8,
                'output' => 1.600_000_000_000_000_1e-6
            ],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/minimax-m2.7',
            'context_length' => 204_800,
            'max_output_tokens' => 131_072,
            'costs' => ['input' => 3e-7, 'input_cached' => 6e-8, 'output' => 1.2e-6],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => false,
            'supports_audio_to_text' => false,
            'supports_effort' => true,
            'efforts' => ['minimal', 'low', 'medium', 'high', 'max'],
            'default' => false
        ],
        [
            'name' => 'opencode-go/mimo-v2.5',
            'context_length' => 1_000_000,
            'max_output_tokens' => 128_000,
            'costs' => ['input' => 1.4e-7, 'input_cached' => 2.8e-9, 'output' => 2.8e-7],
            'supports_temperature' => false,
            'supports_tools' => true,
            'supports_text_to_image' => false,
            'supports_text_to_audio' => false,
            'supports_image_to_text' => true,
            'supports_audio_to_text' => false,
            'supports_effort' => false,
            'efforts' => [],
            'default' => false
        ]
    ];

    protected function binaryName(): string
    {
        return 'opencode';
    }

    /**
     * @return array{package: string, command: string}
     */
    protected function harnessUpdate(): ?array
    {
        return ['package' => '@opencode/cli', 'command' => 'opencode upgrade'];
    }

    public function fetchModelsFromProvider(): array
    {
        $snapshot = $this->inspectOpenCodeProfile(catalog: true);
        if ($snapshot === null) {
            return [];
        }
        $providers = $snapshot['keys'];
        if ($providers === []) {
            if ($this->harnessAuthStore('opencode') !== null || $this->isRemote() || getenv('SYNTHETIC_API_KEY')) {
                return [];
            }
            $this->model_catalog_status = 'offline';
            $offline = array_column(get_class_vars(self::class)['models'], null, 'name');
            foreach ($this->fetchModelsDevProvider('opencode-go') as $model) {
                $id = 'opencode-go/' . $model['name'];
                $offline[$id] ??= ['name' => $id, 'default' => false, 'test' => false] + $model;
            }
            return array_values($offline);
        }
        $metadata = [];
        foreach (array_keys($providers) as $provider) {
            if ($provider !== 'openrouter') {
                $metadata[$provider] = array_column($this->fetchModelsDevProvider($provider), null, 'name');
            }
        }
        $this->applyOpenCodeMetadata($snapshot, $metadata);
        $offline = array_column(get_class_vars(self::class)['models'], null, 'name');
        $models = [];
        foreach ($snapshot['ids'] as $id) {
            $id = trim($id);
            [$provider, $name] = array_pad(explode('/', $id, limit: 2), length: 2, value: '');
            if (
                !isset($providers[$provider]) ||
                ($this->harness_provider !== null && $this->harness_provider !== $provider) ||
                $name === '' ||
                preg_match('/\s/', $name) === 1
            ) {
                continue;
            }
            if ($provider === 'openrouter' && !isset($metadata[$provider][$name])) {
                continue;
            }
            $model = $metadata[$provider][$name] ?? ($offline[$id] ?? []);
            $model['name'] = $id;
            $model['default'] = false;
            $model['test'] = false;
            $models[$id] = $model;
        }
        if ($models !== []) {
            $existing = array_filter(
                array_keys($models),
                static fn(string $id): bool => !str_starts_with($id, 'openrouter/')
            );
            $default = $snapshot['default'] ?? null;
            if ($default === null || !isset($models[$default])) {
                $default = array_key_first($models);
            }
            if ($existing !== [] && ($this->harness_provider === null || !isset($models[$snapshot['default'] ?? '']))) {
                $default = isset($models['opencode-go/kimi-k3']) ? 'opencode-go/kimi-k3' : reset($existing);
            }
            $models[$default]['default'] = true;
            $models[$default]['test'] = true;
        }
        return array_values($models);
    }

    /**
     * Prefer native capabilities and prices over public catalog defaults.
     */
    private function applyOpenCodeMetadata(array $snapshot, array &$metadata): void
    {
        foreach ($snapshot['models'] as $native) {
            $capabilities = $native['capabilities'] ?? [];
            $input = is_array($capabilities['input'] ?? null) ? $capabilities['input'] : [];
            $output = is_array($capabilities['output'] ?? null) ? $capabilities['output'] : [];
            if (
                ($native['enabled'] ?? false) !== true ||
                ($native['type'] ?? 'chat') !== 'chat' ||
                ($native['limit']['context'] ?? 0) <= 0 ||
                ($native['limit']['output'] ?? 0) <= 0 ||
                (isset($capabilities['input']) && !in_array('text', $input, strict: true)) ||
                (isset($capabilities['output']) && !in_array('text', $output, strict: true))
            ) {
                continue;
            }
            $variants = array_column($native['variants'] ?? [], 'id');
            $efforts = array_values(array_intersect($variants, $this->getEffortValues()));
            $effortVariants = array_combine($efforts, $efforts);
            foreach ($native['variants'] ?? [] as $variant) {
                if ($variant['id'] === 'thinking' && ($variant['thinking'] ?? false)) {
                    $effortVariants['high'] ??= 'thinking';
                }
            }
            $rates = ['input' => null, 'input_cached' => null, 'input_cache_write' => null, 'output' => null];
            $tiers = [];
            foreach ($native['cost'] ?? [] as $cost) {
                $price = array_map(
                    static fn($value): ?float => is_numeric($value) && is_finite((float) $value)
                        ? (float) $value / 1_000_000
                        : null,
                    [
                        'input' => $cost['input'] ?? null,
                        'input_cached' => $cost['cache']['read'] ?? null,
                        'input_cache_write' => $cost['cache']['write'] ?? null,
                        'output' => $cost['output'] ?? null
                    ]
                );
                if (isset($cost['tier'])) {
                    $tiers[] = ['tier' => $cost['tier'], 'costs' => $price];
                    continue;
                }
                $rates = $price;
            }
            $metadata['openrouter'][$native['id']] = [
                'context_length' => $native['limit']['context'],
                'max_output_tokens' => $native['limit']['output'],
                'costs' => $rates,
                'cost_tiers' => $tiers,
                'supports_temperature' => ($capabilities['temperature'] ?? false) === true,
                'supports_tools' => ($capabilities['tools'] ?? false) === true,
                'supports_text_to_image' => in_array('image', $output, strict: true),
                'supports_text_to_audio' => in_array('audio', $output, strict: true),
                'supports_image_to_text' => in_array('image', $input, strict: true),
                'supports_audio_to_text' => in_array('audio', $input, strict: true),
                'supports_effort' => array_diff(array_keys($effortVariants), ['none']) !== [],
                'efforts' => array_keys($effortVariants),
                'native_variants' => $variants,
                'effort_variants' => $effortVariants
            ];
        }
    }

    /**
     * Only the selected provider can authorize resuming its own turn.
     */
    public function getCliUsageLimits(bool $fresh = false): ?array
    {
        $limits = [];
        $failure = null;
        foreach (['opencode-go', 'synthetic'] as $provider) {
            if ($fresh && !str_starts_with((string) $this->model, $provider . '/')) {
                continue;
            }
            try {
                foreach ($this->getOpenCodeUsageLimits($provider, $fresh) as $limit) {
                    $limits[] = ['provider' => $provider, ...$limit];
                }
            } catch (\RuntimeException $exception) {
                $failure ??= $exception;
                $this->log($exception->getMessage(), $provider . ' quota');
            }
        }
        if ($limits === [] && $failure instanceof \RuntimeException) {
            throw $failure;
        }
        return $limits ?: null;
    }

    /**
     * Keep subscription limits and local Go usage statistics scoped to their respective provider.
     */
    private function getOpenCodeUsageLimits(string $provider, bool $fresh): array
    {
        $key = $fresh ? $this->openCodeProfileKey($provider, requireActive: true) : $this->openCodeApiKey($provider);
        if ($key === null) {
            return [];
        }
        if (preg_match('/[[:space:][:cntrl:]]/', $key) === 1) {
            throw new \RuntimeException(
                ($provider === 'synthetic' ? 'Synthetic' : 'OpenCode Go') . ' requires a valid API key.'
            );
        }
        if ($provider === 'synthetic') {
            return $this->syntheticUsageLimits($key, $provider);
        }
        $now = time();
        $limits = [
            '5-hour' => ['from' => $now - 5 * 60 * 60, 'limit_usd' => 12.0],
            // calibrated against a real exhaustion: the gateway refused at $23.31 local spend
            'weekly' => ['from' => $now - 7 * 24 * 60 * 60, 'limit_usd' => 20.0],
            'monthly' => ['from' => $now - 30 * 24 * 60 * 60, 'limit_usd' => 60.0]
        ];
        $messages = $fresh ? null : $this->readOpenCodeUsageMessages($limits['monthly']['from'] * 1000);
        $serverLimits = $this->fetchOpenCodeServerLimits($key);
        if ($messages === [] && $serverLimits === []) {
            return [];
        }
        if ($messages === null) {
            $limits = [];
            foreach ($serverLimits as $type => $serverLimit) {
                $limits[] = ['type' => $type, 'scope' => null, ...$serverLimit, 'estimated' => false];
            }
            return $limits;
        }

        foreach ($limits as $type => $limit) {
            $limits[$type] = [
                'type' => $type,
                'scope' => null,
                'percent used' => 0.0,
                'resets_at' => null,
                'estimated' => true,
                'used_usd' => 0.0,
                'limit_usd' => $limit['limit_usd'],
                'requests' => 0,
                'tokens' => [
                    'total' => 0,
                    'input' => 0,
                    'output' => 0,
                    'reasoning' => 0,
                    'cache_read' => 0,
                    'cache_write' => 0
                ],
                'models' => [],
                'from' => $limit['from']
            ];
        }

        $this->accumulateOpenCodeUsage($messages, $limits);

        foreach ($limits as &$limit) {
            unset($limit['from']);
            $limit['used_usd'] = round($limit['used_usd'], precision: 8);
            // the local spend is only a guess at where the window stands, so it must never
            // claim the window is spent — a wrong 100 would take the model out of a caller's
            // rotation for nothing. only the gateway below is allowed to say that
            $limit['percent used'] = round(min(99, ($limit['used_usd'] / $limit['limit_usd']) * 100), precision: 2);
            if (isset($serverLimits[$limit['type']])) {
                $limit['percent used'] = $serverLimits[$limit['type']]['percent used'];
                $limit['resets_at'] = $serverLimits[$limit['type']]['resets_at'];
                $limit['estimated'] = false;
            }
            sort($limit['models']);
        }
        unset($limit);
        return array_values($limits);
    }

    /**
     * Distinguish unavailable windows from exhausted ones.
     */
    private function syntheticUsageLimits(string $key, string $provider): array
    {
        $quota = $this->requestOpenCodeUsage($key, $provider);
        if (isset($quota->planWeeklyLimit)) {
            $remaining = $quota->planWeeklyLimit->percentRemaining ?? null;
            if (
                (!is_int($remaining) && !is_float($remaining)) ||
                !is_finite((float) $remaining) ||
                $remaining < 0 ||
                $remaining > 100
            ) {
                throw new \RuntimeException('Synthetic returned an invalid weekly credit quota.');
            }
            $nextRegen = $quota->planWeeklyLimit->nextRegenAt ?? null;
            $nextRegen = is_string($nextRegen) ? strtotime($nextRegen) : false;
            return [
                [
                    'type' => 'weekly',
                    'scope' => null,
                    'percent used' => $remaining <= 0 ? 100.0 : min(99.99, round(100 - $remaining, precision: 2)),
                    'resets_at' => $nextRegen !== false && $nextRegen > time() ? date('c', $nextRegen) : null,
                    'regenerates' => true,
                    'estimated' => false
                ]
            ];
        }
        $usage = $quota->subscription ?? null;
        if ($usage === null) {
            return [];
        }
        $requests = $usage->requests ?? null;
        $limit = $usage->limit ?? null;
        $renewsAt = $usage->renewsAt ?? null;
        if (
            (!is_int($requests) && !is_float($requests)) ||
            !is_finite((float) $requests) ||
            $requests < 0 ||
            (!is_int($limit) && !is_float($limit)) ||
            !is_finite((float) $limit) ||
            $limit <= 0 ||
            !is_string($renewsAt) ||
            ($resetAt = strtotime($renewsAt)) === false
        ) {
            throw new \RuntimeException('Synthetic returned an invalid subscription quota.');
        }
        return [
            [
                'type' => 'subscription',
                'scope' => null,
                'percent used' =>
                    $requests >= $limit ? 100.0 : min(99.99, round(($requests / $limit) * 100, precision: 2)),
                'resets_at' => date('c', $resetAt),
                'estimated' => false,
                'requests' => $requests,
                'limit_requests' => $limit
            ]
        ];
    }

    /**
     * Include each usage record only in windows covering its creation time.
     */
    private function accumulateOpenCodeUsage(array $messages, array &$limits): void
    {
        foreach ($messages as $message) {
            $data = json_decode((string) ($message['data'] ?? ''), associative: true);
            if (!is_array($data)) {
                continue;
            }
            $createdAt = (int) floor((float) ($message['time_created'] ?? 0) / 1000);
            $tokens = is_array($data['tokens'] ?? null) ? $data['tokens'] : [];
            $cache = is_array($tokens['cache'] ?? null) ? $tokens['cache'] : [];
            foreach ($limits as &$limit) {
                if ($createdAt < $limit['from']) {
                    continue;
                }
                $limit['requests']++;
                $limit['used_usd'] += (float) ($data['cost'] ?? 0);
                foreach (['total', 'input', 'output', 'reasoning'] as $tokenType) {
                    $limit['tokens'][$tokenType] += (int) ($tokens[$tokenType] ?? 0);
                }
                $limit['tokens']['cache_read'] += (int) ($cache['read'] ?? 0);
                $limit['tokens']['cache_write'] += (int) ($cache['write'] ?? 0);
                $model = trim((string) ($data['modelID'] ?? ''));
                if ($model !== '' && !in_array($model, $limit['models'], strict: true)) {
                    $limit['models'][] = $model;
                }
            }
            unset($limit);
        }
    }

    /**
     * Read the assistant messages the local spend estimate is built from.
     *
     * The database sits next to the cli, so a remote harness cannot open the file at all and
     * has to let the other machine run the query. Returns null when no database was reachable
     * (which is not the same as an empty window: that one legitimately means "nothing spent").
     */
    protected function readOpenCodeUsageMessages(int $from): ?array
    {
        $where = "WHERE json_extract(data, '$.role') = 'assistant'
               AND json_extract(data, '$.providerID') = 'opencode-go'
               AND time_created >= {$from}
             ORDER BY time_created ASC";
        $schema = "SELECT 1 FROM sqlite_master WHERE name = 'session_message'";
        if ($this->isRemote()) {
            $home = $this->cli_session_home ?? $this->cli_auth_home;
            $candidates =
                $home !== null
                    ? escapeshellarg(rtrim($home, characters: '/') . '/opencode/data/opencode/opencode.db')
                    : '"$XDG_DATA_HOME/opencode/opencode.db" "$HOME/.local/share/opencode/opencode.db" /root/.local/share/opencode/opencode.db';
            $command = array_merge($this->sshCommand(), [
                'for candidate in ' .
                $candidates .
                '; do if [ -f "$candidate" ]; then ' .
                'if [ "$(sqlite3 -readonly "$candidate" ' .
                escapeshellarg($schema) .
                ')" = 1 ]; then ' .
                'exec sqlite3 -readonly -json "$candidate" ' .
                escapeshellarg('SELECT time_created, data FROM ' . self::openCodeMessageTable(true) . ' ' . $where) .
                '; else exec sqlite3 -readonly -json "$candidate" ' .
                escapeshellarg('SELECT time_created, data FROM message ' . $where) .
                '; fi; fi; done; exit 1'
            ]);
            exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $status);
            if ($status !== 0) {
                return null;
            }
            $rows = json_decode(implode(PHP_EOL, $output), associative: true);
            return is_array($rows) ? $rows : [];
        }
        $database = self::getOpenCodeDatabasePath($this->cli_session_home ?? $this->cli_auth_home);
        if ($database === null) {
            return null;
        }
        try {
            $connection = new \PDO('sqlite:' . $database, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $v2 = $connection->query($schema)->fetchColumn() !== false;
            $query = 'SELECT time_created, data FROM ' . self::openCodeMessageTable($v2) . ' ' . $where;
            return $connection->query($query)->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return null;
        }
    }

    /**
     * Identify direct requests without exposing caller-owned conversation IDs.
     *
     * @return string[]
     */
    protected function openCodeRequestHeaders(string $userAgent): array
    {
        return [
            'x-opencode-session: aih_' . substr(hash('sha256', (string) $this->session_id), offset: 0, length: 32),
            'x-opencode-client: aihelper',
            'User-Agent: ' . $userAgent
        ];
    }

    /**
     * Read the current account limits using the Go key from the harness profile.
     *
     * @return array<string, array{'percent used': float, resets_at: string}>
     */
    protected function fetchOpenCodeServerLimits(#[\SensitiveParameter] string $key): array
    {
        $usage = $this->requestOpenCodeUsage($key, 'opencode-go')->usage ?? null;
        $limits = [];
        foreach (['rolling' => '5-hour', 'weekly' => 'weekly', 'monthly' => 'monthly'] as $window => $type) {
            $meter = $usage->{$window} ?? null;
            $percent = $meter->percent ?? null;
            $status = $meter->status ?? null;
            $reset = $meter->resetsAt ?? null;
            if (
                (!is_int($percent) && !is_float($percent)) ||
                !is_finite((float) $percent) ||
                $percent < 0 ||
                !in_array($status, ['ok', 'rate-limited'], strict: true) ||
                !is_string($reset) ||
                ($resetAt = strtotime($reset)) === false
            ) {
                throw new \RuntimeException('OpenCode Go returned invalid usage meters.');
            }
            $limits[$type] = [
                'percent used' => $status === 'rate-limited' ? 100.0 : min(100.0, (float) $percent),
                'resets_at' => date('c', $resetAt)
            ];
        }
        return $limits;
    }

    /**
     * Keep the profile key on its provider's origin and reject failed quota responses.
     */
    protected function requestOpenCodeUsage(#[\SensitiveParameter] string $key, string $provider): object
    {
        [$label, $url] = match ($provider) {
            'opencode-go' => ['OpenCode Go', 'https://opencode.ai/zen/go/v1/usage'],
            'synthetic' => ['Synthetic', 'https://api.synthetic.new/v2/quotas']
        };
        $response = __::curl(
            url: $url,
            method: 'GET',
            headers: ['Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json'],
            timeout: 15,
            follow_redirects: false,
            ssl_verify: true
        );
        $status = (int) ($response->status ?? 0);
        if (in_array($status, [401, 403], strict: true)) {
            throw new \RuntimeException($label . ' rejected usage access for the profile API key.');
        }
        if ($status !== 200) {
            throw new \RuntimeException(sprintf('%s usage is not available (HTTP %d).', $label, $status));
        }
        $payload = $response->result ?? null;
        if (!is_object($payload)) {
            throw new \RuntimeException($label . ' returned invalid usage JSON.');
        }
        return $payload;
    }

    /**
     * Inspect the native credential store and optionally its effective model catalog under one private lease.
     */
    protected function inspectOpenCodeProfile(bool $catalog): ?array
    {
        $binary = parent::resolveBinary();
        if ($binary === null) {
            return ['keys' => [], 'ids' => [], 'models' => [], 'default' => null];
        }
        $profile = $this->harnessAuthStore('opencode');
        $command = 'env';
        if ($profile !== null) {
            $command .=
                ' XDG_DATA_HOME=' .
                escapeshellarg($profile . '/data') .
                ' XDG_CONFIG_HOME=' .
                escapeshellarg($profile . '/config');
        }
        if ($profile !== null || $this->isolate_harness_config === true) {
            $command .= ' OPENCODE_PURE=1 OPENCODE_DISABLE_PROJECT_CONFIG=true';
        }
        $command .=
            ' OPENCODE_DISABLE_FREE_MODELS=1 node --input-type=module - --aihelper-profile ' .
            escapeshellarg($binary) .
            ' 20 ' .
            escapeshellarg(
                json_encode(
                    [
                        'catalog' => $catalog,
                        'providers' => self::PROVIDER_KEY_VARIABLES,
                        'explicitProfile' => $profile !== null,
                        'allowEnvironment' => $profile === null && !$this->isRemote()
                    ],
                    JSON_THROW_ON_ERROR
                )
            );
        if ($profile === null && $this->isolate_harness_config !== true && $this->workdir !== null) {
            $command = 'cd ' . escapeshellarg($this->workdir) . ' 2>/dev/null && ' . $command;
        }
        $command = $this->isRemote()
            ? array_merge($this->sshCommand(), [$this->remoteShell($command)])
            : ['bash', '-c', $this->shellPrelude() . $command];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']],
            $pipes
        );
        if (!is_resource($process)) {
            return null;
        }
        $source = (string) file_get_contents(__DIR__ . '/harness/opencode.mjs');
        $written = fwrite($pipes[0], $source);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || $written !== strlen($source)) {
            return null;
        }
        $snapshot = json_decode((string) $output, associative: true);
        return is_array($snapshot['keys'] ?? null) &&
            is_array($snapshot['ids'] ?? null) &&
            is_array($snapshot['models'] ?? null)
            ? $snapshot
            : null;
    }

    /**
     * Preserve native key selection for profiles without an explicit active marker.
     */
    protected function openCodeApiKey(string $provider): ?string
    {
        return $this->openCodeProfileKey($provider, requireActive: false);
    }

    /**
     * Require an explicit selection for live quota checks without sharing the profile's session database.
     */
    private function openCodeProfileKey(string $provider, bool $requireActive): ?string
    {
        if (!isset(self::PROVIDER_KEY_VARIABLES[$provider])) {
            return null;
        }
        if ($provider === 'openrouter') {
            return $this->inspectOpenCodeProfile(catalog: false)['keys'][$provider] ?? null;
        }
        $authStore = $this->harnessAuthStore('opencode');
        $base =
            $authStore !== null
                ? $authStore . '/data/opencode'
                : ($this->isRemote()
                        ? $this->captureRemoteCommand(
                            'printf %s "${XDG_DATA_HOME:-$HOME/.local/share}"',
                            '',
                            'find the OpenCode data directory'
                        )
                        : (getenv('XDG_DATA_HOME') ?:
                        $this->userHome() . '/.local/share')) . '/opencode';
        $selection = $requireActive ? 'active = 1' : '(active = 1 OR active IS NULL)';
        $query = "SELECT CASE WHEN {$selection} AND json_extract(value, '$.type') = 'key'
                      THEN COALESCE(json_extract(value, '$.key'), '') ELSE '' END AS api_key
                  FROM credential WHERE integration_id = '{$provider}'
                  ORDER BY active DESC, time_created DESC, id DESC LIMIT 1";
        $key = null;
        if ($this->isRemote()) {
            $command = array_merge($this->sshCommand(), [
                'sqlite3 -readonly -json ' . escapeshellarg($base . '/opencode.db') . ' ' . escapeshellarg($query)
            ]);
            exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $output, $status);
            if ($status === 0) {
                $key = json_decode(implode(PHP_EOL, $output), associative: true)[0]['api_key'] ?? null;
            }
        }
        if (!$this->isRemote() && is_file($base . '/opencode.db')) {
            try {
                $connection = new \PDO(
                    'sqlite:' . $base . '/opencode.db',
                    options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
                );
                $key = $connection->query($query)->fetchColumn();
            } catch (\PDOException) {
                $key = null;
            }
        }
        if (is_string($key)) {
            return trim($key) === '' ? null : $key;
        }
        $auth = $this->readCliAuthFile($base . '/auth.json');
        $key = $auth !== null ? json_decode($auth, associative: true)[$provider]['key'] ?? null : null;
        if (is_string($key) && trim($key) !== '') {
            return $key;
        }
        $key =
            $provider === 'synthetic' && $authStore === null && !$this->isRemote()
                ? getenv(self::PROVIDER_KEY_VARIABLES[$provider])
                : false;
        return $key !== false && trim($key) !== '' ? $key : null;
    }

    protected function harnessEnvironmentOverrides(): array
    {
        $overrides = array_merge(
            [
                'IS_SANDBOX' => '1',
                'OPENCODE_DISABLE_CLAUDE_CODE' => 'true',
                'OPENCODE_DISABLE_EXTERNAL_SKILLS' => 'true'
            ],
            $this->harnessMcpTokenEnvironment()
        );
        $authStore = $this->harnessAuthStore('opencode');
        $store = $this->harnessStore('opencode') ?? $authStore;
        if ($store !== null) {
            $this->prepareHarnessStore([$store . '/data/opencode', $store . '/config'], []);
            $overrides['XDG_DATA_HOME'] = $store . '/data';
            $overrides['XDG_CONFIG_HOME'] = $store . '/config';
            $overrides['OPENCODE_DB'] = '';
        }
        if ($authStore !== null) {
            $overrides += array_fill_keys(self::PROVIDER_KEY_VARIABLES, value: '');
            $overrides['OPENCODE_CONFIG'] = '';
            $overrides['OPENCODE_CONFIG_CONTENT'] = '';
        }
        $provider = explode('/', $this->model ?? 'opencode-go', limit: 2)[0];
        $key = $this->openCodeApiKey($provider);
        $overrides['AIHELPER_OPENCODE_AUTH_UNAVAILABLE'] =
            $authStore !== null && $provider === 'openrouter' && $key === null ? '1' : '0';
        if ($key !== null) {
            $overrides[self::PROVIDER_KEY_VARIABLES[$provider]] = $key;
        }
        if ($this->isolate_harness_config === true) {
            $overrides['OPENCODE_DISABLE_CLAUDE_CODE_SKILLS'] = 'true';
            $overrides['OPENCODE_DISABLE_PROJECT_CONFIG'] = 'true';
            $overrides['OPENCODE_DISABLE_DEFAULT_PLUGINS'] = 'true';
            $overrides['OPENCODE_PURE'] = '1';
        }

        $config = [];
        foreach ($this->harnessMcpServers() as $name => $server) {
            $entry = [
                'type' => 'remote',
                'url' => $server['url'],
                'disabled' => false,
                'timeout' => ['catalog' => 300_000, 'execution' => 300_000]
            ];
            if ($server['token'] !== null && trim((string) $server['token']) !== '') {
                // opencode interpolates "{env:VAR}" itself, so the token stays
                // out of the config string that is passed on the command line
                $entry['headers'] = ['Authorization' => 'Bearer {env:' . $this->harnessMcpTokenVariable($name) . '}'];
            }
            $config['mcp']['servers'][$name] = $entry;
        }
        if ($key !== null) {
            $config['providers'][$provider]['settings']['apiKey'] =
                '{env:' . self::PROVIDER_KEY_VARIABLES[$provider] . '}';
        }
        if ($this->isolate_harness_config === true) {
            $config['instructions'] = [];
            $config['plugins'] = ['-opencode.config.compatibility'];
        }
        if ($this->system_prompt !== null) {
            $config['agents']['build']['system'] = $this->system_prompt;
        }
        $skills = $this->placeSkills('skills');
        if ($skills !== null) {
            $config['skills'] = [$skills];
        }
        if ($config !== []) {
            $config['$schema'] = 'https://opencode.ai/config.json';
            // the config carries the whole system prompt, which is far too large for an
            // environment value — it counts against the same limit as the arguments
            $overrides['OPENCODE_CONFIG'] = $this->payloadFile(
                'opencode.json',
                json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }
        return $overrides;
    }

    protected function harnessPromptFilePaths(): array
    {
        return [];
    }

    /**
     * Run the bridge while OpenCode retains ownership of its tools and session.
     */
    protected function resolveBinary(): ?string
    {
        $binary = parent::resolveBinary();
        return $binary !== null ? 'node' : null;
    }

    protected function buildArgs(): array
    {
        $model = null;
        if ($this->harness_provider !== null && $this->model === null) {
            throw new \RuntimeException('OpenCode: no model available for the selected provider.');
        }
        if ($this->model !== null) {
            [$provider, $modelId] = array_pad(explode('/', $this->model, limit: 2), length: 2, value: '');
            if ($provider === '' || $modelId === '') {
                throw new \InvalidArgumentException('A native provider and model are required.');
            }
            $efforts = $provider === 'openrouter' ? [] : ['minimal', 'low', 'medium', 'high', 'max'];
            $variants = null;
            foreach ($this->models as $availableModel) {
                if ($availableModel['name'] === $this->model) {
                    $efforts = $availableModel['efforts'];
                    $variants = $availableModel['effort_variants'] ?? null;
                    break;
                }
            }
            $model = ['providerID' => $provider, 'id' => $modelId];
            if ($this->effort !== null && isset($variants[$this->effort])) {
                $model['variant'] = $variants[$this->effort];
            }
            if ($variants === null && in_array($this->effort, $efforts, strict: true)) {
                $model['variant'] = $this->effort;
            }
        }
        return [
            $this->payloadFile('opencode.mjs', (string) file_get_contents(__DIR__ . '/harness/opencode.mjs')),
            (string) parent::resolveBinary(),
            (string) $this->timeout,
            json_encode(
                [
                    'sessionID' => $this->cli_session_id,
                    'resume' => $this->cli_resume_latest,
                    'model' => $model,
                    'files' => $this->harnessFilePaths()
                ] +
                    ($this->automation_history_state === null
                        ? []
                        : ['automationHistory' => $this->automation_history_state]),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            )
        ];
    }
}

trait HarnessBridgeEvents
{
    protected function handleEvent(array $event, object $result, ?\Closure $emit): void
    {
        $type = $event['type'] ?? null;
        $turn = $result->result;
        if ($this->handleOpenCodeControl($type, $event, $turn, $emit)) {
            return;
        }
        if ($this->handleOpenCodeActivity($type, $event, $turn, $emit)) {
            return;
        }

        if ($type === 'reasoning') {
            $this->handleOpenCodeReasoning($event, $turn);
        }

        if ($type === 'text') {
            $this->handleOpenCodeText($event, $turn, $emit);
        }

        // the cli runs its tools itself, so the calls only become visible to the
        // caller when they are written into the session like a native provider does
        if (in_array($type, ['tool', 'tool_use'], strict: true)) {
            $this->handleOpenCodeTool($event, $result);
            return;
        }

        if ($type === 'step_finish') {
            $this->emitHarnessLifecycleEvent($event);
            $tokens = is_array($event['part']['tokens'] ?? null) ? $event['part']['tokens'] : [];
            $cache = is_array($tokens['cache'] ?? null) ? $tokens['cache'] : [];
            $result->result->usage->input_tokens += (int) ($tokens['input'] ?? 0);
            $result->result->usage->cache_creation_input_tokens += (int) ($cache['write'] ?? 0);
            $result->result->usage->cache_read_input_tokens += (int) ($cache['read'] ?? 0);
            $result->result->usage->output_tokens += (int) ($tokens['output'] ?? 0);
            $this->harness_costs = ($this->harness_costs ?? 0) + (float) ($event['part']['cost'] ?? 0);
            if (($event['part']['reason'] ?? null) !== 'stop') {
                return;
            }
            $result->result->stop_reason = 'end_turn';
            $this->emitAnthropicEvent($emit, [
                'type' => 'message_delta',
                'delta' => ['stop_reason' => 'end_turn', 'stop_sequence' => null],
                'usage' => (array) $result->result->usage
            ]);
            $this->emitAnthropicEvent($emit, ['type' => 'message_stop']);
            $this->message_started = false;
            return;
        }

        if ($type === 'error') {
            $error = $event['error'] ?? null;
            $message = is_array($error)
                ? (string) ($error['data']['message'] ??
                    ($error['message'] ?? ($error['name'] ?? $this->title . ' turn failed')))
                : (string) ($error ?? $this->title . ' turn failed');
            $details = $this->bridgeErrorDetails($event, $turn);
            if (
                $details['source'] !== 'provider' &&
                (($turn->error->details['source'] ?? null) === 'provider' || ($turn->stop_requested ?? false))
            ) {
                return;
            }
            $result->result->error = (object) ['message' => $message, 'details' => $details];
            $result->result->harness_success = false;
            $this->message_started = false;
            $event = ['type' => 'error', 'detail' => ['message' => $message] + $details];
        }
        $this->emitHarnessLifecycleEvent($event);
    }

    /**
     * Record prompt ownership and native turn boundaries.
     */
    private function handleOpenCodeControl(mixed $type, array $event, object $turn, ?\Closure $emit): bool
    {
        if (
            isset($turn->retry) &&
            (in_array($type, ['run_complete', 'error'], strict: true) ||
                ($type === 'step_finish' &&
                    in_array($event['part']['reason'] ?? null, ['stop', 'tool-calls'], strict: true)))
        ) {
            $failed = $type === 'error';
            $this->emitTranscript(
                $this->name . '-retry',
                'Model retry',
                $failed ? 'error' : 'completed',
                $turn->retry,
                false,
                'status'
            );
            if (!$failed) {
                unset($turn->retry);
            }
        }
        if ($type === 'native.stop_wait') {
            $turn->harness_stop_wait = true;
            $this->emitTranscript(
                $this->name . '-stop-wait',
                'Waiting for independent native work before releasing the server',
                'running',
                null,
                false,
                'status'
            );
            return true;
        }
        if ($type === 'native.context') {
            if ($event['state'] === 'prepared') {
                $this->emitHarnessSession($emit, $event['session_id']);
            }
            if (in_array($event['state'], ['settled', 'delivered'], strict: true)) {
                $this->harness_accepts_steering =
                    $event['state'] === 'delivered' && ($event['accepts_steering'] ?? true) === true;
            }
            $this->emitStreamEvent($event, 'native_context');
            return true;
        }
        if ($type === 'steering_receipt') {
            $this->steeringReceipt($event['id'], $event['status']);
            return true;
        }
        if ($type === 'prompt_admitted') {
            $turn->prompt_id = $event['promptID'];
            $this->emitHarnessSession($emit, $event['sessionID']);
            return true;
        }
        if ($type === 'assistant_message') {
            $turn->assistant_message_ids[$event['messageID']] = true;
            return true;
        }
        if ($type === 'native.input') {
            $turn->native_inputs[] = $event;
            $this->emitStreamEvent($event, 'native_input');
            return true;
        }
        if ($type === 'native.automation_history') {
            $turn->native_automation_history[] = $event;
            $this->emitStreamEvent($event, 'native_automation_history');
            return true;
        }
        if (
            in_array($type, ['step_start', 'step_finish', 'text', 'reasoning', 'tool_use'], strict: true) &&
            is_string($event['part']['messageID'] ?? null)
        ) {
            $turn->assistant_message_ids[$event['part']['messageID']] = true;
        }
        if ($type === 'run_complete') {
            $turn->harness_success = ($turn->error ?? null) === null;
            return true;
        }
        return false;
    }

    /**
     * Track job deadlines independently of model steps.
     */
    private function handleOpenCodeActivity(mixed $type, array $event, object $turn, ?\Closure $emit): bool
    {
        if ($type === 'background_job') {
            $job = $event['job'];
            $id = (string) $job['id'];
            $status = $job['status'];
            $remaining = $job['remaining_ms'] ?? null;
            unset($job['remaining_ms']);
            $turn->background_jobs[$id] = $job;
            unset($this->harness_background_tasks[$id]);
            if ($status === 'running') {
                $this->harness_background_tasks[$id] =
                    ($remaining === null ? $job['deadline'] / 1000 : microtime(true) + $remaining / 1000) +
                    self::STOP_GRACE_SECONDS;
            }
            $this->emitTranscript(
                $this->name . '-job-' . $id,
                $this->title . ' background job',
                in_array($status, ['running', 'completed'], strict: true) ? $status : 'error',
                $job,
                false,
                'task'
            );
            return true;
        }
        if ($type === 'retry') {
            $turn->retry = $this->bridgeErrorDetails($event, $turn);
            $this->emitTranscript(
                $this->name . '-retry',
                'Model retry scheduled',
                'running',
                $turn->retry,
                false,
                'status'
            );
            return true;
        }
        if ($type === 'step_start') {
            $turn->stop_reason = null;
            $turn->assistant_id = $event['part']['messageID'] ?? null;
            $sessionId = (string) ($event['sessionID'] ?? '');
            if (!isset($turn->prompt_id) && $sessionId !== '') {
                $this->log($sessionId, 'harness session');
                $this->emitHarnessSession($emit, $sessionId);
            }
            $this->emitHarnessLifecycleEvent($event);
            if ($this->message_started === false) {
                $this->message_started = true;
                $this->content_block_index = 0;
                $this->emitAnthropicEvent($emit, [
                    'type' => 'message_start',
                    'message' => [
                        'type' => 'message',
                        'role' => 'assistant',
                        'model' => (string) $this->model,
                        'content' => [],
                        'stop_reason' => null,
                        'usage' => ['input_tokens' => 0, 'output_tokens' => 0]
                    ]
                ]);
            }
            return true;
        }
        return false;
    }

    /**
     * Separate live deltas from completed reasoning parts.
     */
    private function handleOpenCodeReasoning(array $event, object $turn): void
    {
        $part = $event['part'];
        $id = $part['id'] ?? ($this->stream_reasoning_id ?? 'reasoning-' . bin2hex(random_bytes(8)));
        $text = (string) ($part['text'] ?? '');
        $bytes = $turn->reasoning_parts[$id] ?? 0;
        if ($bytes === -1 || $text === '') {
            return;
        }
        $this->stream_text_id = null;
        if (!isset($part['time']['end'])) {
            $remaining = self::REASONING_PREVIEW_BYTES - $bytes;
            if ($remaining <= 0) {
                return;
            }
            $turn->reasoning_parts[$id] = $bytes + strlen($text);
            $this->stream_reasoning_id = $id;
            $delta = mb_strcut($text, start: 0, length: $remaining, encoding: 'UTF-8');
            if ($delta !== '') {
                $this->emitReasoningEvent(['type' => 'reasoning.delta', 'id' => $id, 'delta' => $delta]);
            }
            return;
        }
        $turn->reasoning_parts[$id] = -1;
        $this->stream_reasoning_id = null;
        $this->emitReasoningEvent([
            'type' => 'reasoning.completed',
            'id' => $id,
            'preview' => mb_strcut($text, start: 0, length: self::REASONING_PREVIEW_BYTES, encoding: 'UTF-8'),
            'truncated' => strlen($text) > self::REASONING_PREVIEW_BYTES,
            'time' => array_intersect_key($part['time'], ['start' => true, 'end' => true])
        ]);
        return;
    }

    /**
     * Avoid replaying text already emitted as a delta.
     */
    private function handleOpenCodeText(array $event, object $turn, ?\Closure $emit): void
    {
        $part = $event['part'];
        $text = (string) ($part['text'] ?? '');
        $id = $part['id'] ?? null;
        $complete = !isset($part['time']) || isset($part['time']['end']);
        $existing = $id !== null ? $turn->text_parts[$id] ?? null : null;
        if ($existing === null && ($text === '' || ($complete && trim($text) === ''))) {
            return;
        }
        if ($existing === null) {
            $index = $this->content_block_index++;
            $content = (object) ['type' => 'text', 'text' => ''];
            $turn->content[] = $content;
            if ($id !== null && !$complete) {
                $turn->text_parts[$id] = ['index' => $index, 'content' => $content];
            }
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_start',
                'index' => $index,
                'content_block' => ['type' => 'text', 'text' => '', 'id' => $id]
            ]);
        }
        if ($existing !== null) {
            $index = $existing['index'];
            $content = $existing['content'];
        }
        $content->text .= $text;
        if ($text !== '') {
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_delta',
                'index' => $index,
                'delta' => ['type' => 'text_delta', 'text' => $text]
            ]);
        }
        if ($complete) {
            $this->emitAnthropicEvent($emit, ['type' => 'content_block_stop', 'index' => $index]);
            unset($turn->text_parts[$id]);
        }
        return;
    }

    /**
     * Preserve native tool identity across progress updates.
     */
    private function handleOpenCodeTool(array $event, object $result): void
    {
        $call_id = (string) ($event['part']['callID'] ?? ($event['part']['id'] ?? ''));
        $state = is_array($event['part']['state'] ?? null) ? $event['part']['state'] : [];
        $status = (string) ($state['status'] ?? '');
        $toolName = (string) ($event['part']['tool'] ?? 'tool');
        $hiddenSkill = $this->isHarnessSkillTool($toolName, $state['input'] ?? []);
        if (
            $call_id !== '' &&
            (isset($state['input']) || in_array($status, ['completed', 'error'], strict: true)) &&
            !$hiddenSkill
        ) {
            $this->emitTranscript(
                $call_id,
                $this->toolTranscriptLabel($toolName, $state['input'] ?? []),
                match (true) {
                    $status === 'error' => 'error',
                    $status === 'completed' => 'completed',
                    default => 'running'
                },
                in_array($status, ['completed', 'error'], strict: true)
                    ? $state['output'] ?? ($state['error'] ?? '')
                    : $state['input'] ?? null
            );
        }
        // the bridge reports the part on every state change, so only the terminal one is recorded
        if ($call_id === '' || !in_array($status, ['completed', 'error'], strict: true)) {
            return;
        }
        if ($hiddenSkill) {
            $skillInput = json_encode($state['input'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
            preg_match('#/skills/([^/]+)/SKILL\.md#', $skillInput, $skillMatch);
            $this->emitTranscript(
                $call_id,
                'Loaded skill ' . ($skillMatch[1] ?? 'instructions'),
                $status === 'error' ? 'error' : 'completed',
                $status === 'error' ? $state['error'] ?? '' : null
            );
        }
        $toolOutput = $state['output'] ?? ($state['error'] ?? '');
        if (!is_string($toolOutput)) {
            $toolOutput =
                json_encode(
                    $toolOutput,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                ) ?:
                '';
        }
        $result->result->content[] = (object) [
            'type' => 'tool_use',
            'id' => $call_id,
            'name' => (string) ($event['part']['tool'] ?? ''),
            'input' => $state['input'] ?? []
        ];
        $result->result->content[] = (object) [
            'type' => 'tool_result',
            'tool_use_id' => $call_id,
            'is_error' => $status === 'error',
            'content' => $toolOutput
        ];
    }
}

abstract class ai_sdk_harness extends ai_bridge_harness
{
    public ?string $icon = null;
    protected ?string $url = null;
    public array $models = [];

    protected function binaryName(): string
    {
        return $this->name;
    }

    protected function resolveBinary(): ?string
    {
        return parent::resolveBinary() !== null ? 'bash' : null;
    }

    /**
     * A model name alone must never authorize access to another CLI's credentials.
     */
    protected function getCliUsageTool(): ?string
    {
        return null;
    }

    /**
     * Use the same installed runtime for discovery and execution, including over SSH.
     */
    protected function runnerSource(): string
    {
        return (string) file_get_contents(__DIR__ . '/harness/' . static::RUNNER);
    }

    public function fetchModelsFromProvider(): array
    {
        if ($this->harness_provider === null && ($this->api_key !== null || $this->url !== null)) {
            return [];
        }
        $models = $this->readNativeData([
            'profile' => $this->harnessAuthStore($this->name) ?? $this->harnessStore($this->name),
            'provider' => $this->harness_provider,
            'explicitUrl' => $this->url !== null,
            'explicitKey' => $this->api_key !== null
        ]);
        if (!is_array($models) || !array_is_list($models)) {
            return [];
        }
        foreach ($models as $model) {
            if (!is_string($model['name'] ?? null) || !preg_match('~^[^/\s]+/\S+$~D', $model['name'])) {
                return [];
            }
        }
        return $models;
    }

    /**
     * Inspect native state without submitting a prompt or starting an agent.
     */
    protected function readNativeData(array $options): ?array
    {
        if ($this->resolveBinary() === null) {
            return null;
        }
        $explicitKey = ($options['explicitKey'] ?? false) && isset($options['provider']);
        $environment = [];
        if ($explicitKey) {
            $environment['AIHELPER_PROVIDER_KEY'] = $this->api_key;
        }
        if ($this->url !== null && isset($options['provider'])) {
            $environment['AIHELPER_PROVIDER_URL'] = $this->url;
        }
        $prelude = $this->shellPrelude();
        foreach ($environment as $variable => $value) {
            if (str_contains($value, "\0")) {
                throw new \RuntimeException('harness: invalid environment value.');
            }
            $prelude .= 'IFS= read -r -d "" ' . $variable . ' || exit 1; export ' . $variable . '; ';
        }
        $command = [
            'timeout',
            '25',
            'bash',
            '-c',
            $prelude . static::LAUNCHER,
            $this->name,
            ...static::STDIN_ARGS,
            json_encode($options, JSON_THROW_ON_ERROR)
        ];
        if ($this->isRemote()) {
            $command = [...$this->sshCommand(), implode(' ', array_map('escapeshellarg', $command))];
        }
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']],
            $pipes
        );
        if (!is_resource($process)) {
            return null;
        }
        $source = ($environment === [] ? '' : implode("\0", $environment) . "\0") . $this->runnerSource();
        $written = fwrite($pipes[0], $source);
        fclose($pipes[0]);
        $data = json_decode((string) stream_get_contents($pipes[1]), associative: true);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || $written !== strlen($source) || !is_array($data)) {
            return null;
        }
        return $data;
    }

    protected function harnessEnvironmentOverrides(): array
    {
        $environment = $this->harnessMcpTokenEnvironment();
        if ($this->api_key !== null) {
            $environment['AIHELPER_PROVIDER_KEY'] = $this->api_key;
        }
        if ($this->url !== null) {
            $environment['AIHELPER_PROVIDER_URL'] = $this->url;
        }
        return $environment;
    }

    protected function harnessPromptFilePaths(): array
    {
        return [];
    }

    protected function buildArgs(): array
    {
        $selection = explode('/', (string) $this->model, limit: 2);
        if ($selection[0] === '' || ($selection[1] ?? '') === '') {
            throw new \InvalidArgumentException('A native provider and model are required.');
        }
        $servers = [];
        foreach ($this->harnessMcpServers() as $name => $server) {
            $servers[$name] = [
                'url' => $server['url'],
                'tokenVariable' => $server['token'] ? $this->harnessMcpTokenVariable($name) : null,
                'required' => $server['required'],
                'reuse' => $server['reuse_connection']
            ];
        }
        $config = [
            'provider' => $selection[0],
            'model' => $selection[1],
            'explicitUrl' => $this->url !== null,
            'explicitKey' => $this->api_key !== null,
            'effort' => $this->enable_thinking === false ? 'none' : $this->effort,
            'system' => $this->system_prompt,
            'skills' => $this->placeSkills($this->name . '/' . $this->harness_run_id . '/skills'),
            'memory' => $this->cli_native_memory,
            'servers' => (object) $servers,
            'session' => $this->cli_session_id,
            'resume' => $this->cli_resume_latest,
            'store' => $this->harnessStore($this->name),
            'profile' => $this->harnessAuthStore($this->name),
            'files' => $this->harnessFilePaths(),
            'timeout' => $this->timeout,
            'isolated' => $this->isolate_harness_config
        ];
        return [
            '-c',
            $this->shellPrelude() . static::LAUNCHER,
            $this->name,
            $this->payloadFile($this->harness_run_id . '/' . static::RUNNER, $this->runnerSource()),
            $this->payloadFile(
                $this->harness_run_id . '/' . $this->name . '.json',
                json_encode($config, JSON_THROW_ON_ERROR)
            )
        ];
    }
}

final class ai_pi extends ai_sdk_harness
{
    public ?string $name = 'pi';
    public ?string $title = 'Pi';
    public ?string $provider = 'Pi';
    protected const RUNNER = 'pi.mjs';
    protected const STDIN_ARGS = ['--input-type=module', '-'];
    protected const LAUNCHER = 'binary=$(command -v pi) || exit 127; exec node "$@" "$binary"';
}

final class ai_hermes extends ai_sdk_harness
{
    public ?string $name = 'hermes';
    public ?string $title = 'Hermes Agent';
    public ?string $provider = 'Hermes Agent';
    protected const RUNNER = 'hermes.py';
    protected const STDIN_ARGS = ['-'];
    protected const LAUNCHER =
        'binary=$(command -v hermes) || exit 127; ' .
        'python="$(dirname "$(realpath "$binary")")/python"; ' .
        '[ -x "$python" ] || python="$HOME/.hermes/hermes-agent/venv/bin/python"; ' .
        'exec "$python" -I -u "$@"';

    /**
     * Read independent cron replies only for an explicitly identified owner session.
     */
    public function getHermesAutomationTurns(): ?array
    {
        if ($this->cli_session_id === null) {
            return null;
        }
        return $this->readNativeData([
            'profile' => $this->harnessStore('hermes') ?? $this->harnessAuthStore('hermes'),
            'session' => $this->cli_session_id,
            'directory' => $this->workspace()
        ]);
    }

    protected function harnessEnvironmentOverrides(): array
    {
        $store = $this->harnessStore('hermes');
        $profile = $this->harnessAuthStore('hermes');
        if ($store !== null && $profile !== null && $store !== $profile) {
            $this->prepareHarnessStore(
                [$store, $profile],
                [
                    $store . '/auth.json' => $profile . '/auth.json',
                    $store . '/.env' => $profile . '/.env'
                ]
            );
        }
        return parent::harnessEnvironmentOverrides();
    }
}

class ai_antigravity extends ai_harness
{
    /**
     * Map Antigravity session and turn events without exposing the step bookkeeping.
     */
    protected function emitHarnessLifecycleEvent(array $event): void
    {
        $this->log($event, 'harness event');
        $type = (string) ($event['event'] ?? '');
        if ($type === 'init') {
            $this->emitTranscript('session', 'Session started', 'completed', null, false, 'status');
            return;
        }
        if ($type !== 'result') {
            return;
        }
        $result = is_array($event['result'] ?? null) ? $event['result'] : [];
        $failed = ($result['status'] ?? null) !== 'SUCCESS';
        $this->emitTranscript(
            'turn',
            $failed ? 'Turn failed' : 'Turn completed',
            $failed ? 'error' : 'completed',
            $failed ? $result['error'] ?? 'Harness run failed' : null,
            false,
            'status'
        );
        $this->emitTranscript(
            'usage',
            'Token usage',
            'completed',
            [
                'input_tokens' => $result['usage']['input_tokens'] ?? 0,
                'output_tokens' => $result['usage']['output_tokens'] ?? 0,
                'cache_read_input_tokens' => $result['usage']['cache_read_tokens'] ?? 0,
                'thinking_tokens' => $result['usage']['thinking_tokens'] ?? 0
            ],
            false,
            'usage'
        );
    }

    public ?string $provider = 'Google';

    public ?string $title = 'Antigravity';

    public ?string $name = 'antigravity';

    public ?string $icon = <<<'SVG'
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2 2.5 21.5h4.2L12 10.4l5.3 11.1h4.2Zm0 13.3-2.1 4.4h4.2Z"/></svg>
    SVG;

    protected ?string $url = null;

    protected bool $message_started = false;

    protected int $content_block_index = 0;

    /** @var array<int, array{index: int, text: string}> */
    protected array $streamed_steps = [];

    /** @var array<string, int> */
    protected array $turn_usage = [];

    /** @var array<string, string> */
    protected array $modelLabels = [];

    /**
     * Read models and quota groups from the same login, never the chat's session directory.
     */
    private function probeAntigravity(bool $usage): ?string
    {
        $home = $this->harnessAuthStore('antigravity') ?? $this->userHome();
        return $this->probeCliProfile(
            $usage ? 'antigravity-usage' : 'antigravity',
            $home,
            $this->antigravityAuthFile($home . '/.gemini/antigravity-cli')
        );
    }

    /**
     * Group native effort variants without truncating model IDs that happen to end in a level.
     */
    public function fetchModelsFromProvider(): array
    {
        $listing = $this->probeAntigravity(usage: false);
        $this->modelLabels = [];
        $levels = $this->getEffortValues();
        $variants = [];
        foreach (explode("\n", (string) $listing) as $line) {
            if (preg_match('/^([a-zA-Z0-9][a-zA-Z0-9._:\/-]*)\t(.+)$/', trim($line), $match) !== 1) {
                continue;
            }
            [, $id, $label] = $match;
            if (
                preg_match('/^(.+)-([a-z]+)$/', $id, $variant) === 1 &&
                in_array($variant[2], $levels, strict: true) &&
                str_ends_with(strtolower($label), '(' . $variant[2] . ')')
            ) {
                $id = $variant[1];
                $label = rtrim(substr($label, offset: 0, length: -strlen($variant[2]) - 2));
                $variants[$id][$variant[2]] = true;
            }
            $this->modelLabels[$id] = $label;
            $variants[$id] ??= [];
        }

        $models = [];
        foreach ($variants as $modelKey => $available) {
            $efforts = array_values(array_intersect($levels, array_keys($available)));
            $id = strval($modelKey);
            $gemini = str_starts_with($id, 'gemini-');
            $claude = str_starts_with($id, 'claude-');
            $models[] =
                [
                    'name' => $id,
                    'default' => $models === [],
                    'native_label' => $this->modelLabels[$id],
                    'supports_temperature' => false,
                    'supports_image_to_text' => $gemini || $claude,
                    'supports_effort' => $efforts !== [],
                    'efforts' => $efforts
                ] +
                match (true) {
                    $gemini => ['context_length' => 1_048_576, 'max_output_tokens' => 65_536],
                    $claude => ['context_length' => 200_000, 'max_output_tokens' => 64_000],
                    str_starts_with($id, 'gpt-oss-') => ['context_length' => 131_072, 'max_output_tokens' => 32_768],
                    default => []
                };
        }
        return $models;
    }

    /**
     * Native quota groups list display names, not model IDs or individual effort variants.
     */
    public function getCliUsageLimits(bool $fresh = false): ?array
    {
        if (!$fresh) {
            return parent::getCliUsageLimits();
        }
        $output = $this->probeAntigravity(usage: true);
        if ($output === null) {
            return parent::getCliUsageLimits(fresh: true);
        }
        $usage = json_decode($output);
        $label = $this->modelLabels[$this->model] ?? '';
        $groups = $usage->command->data->groups ?? null;
        if (
            $label === '' ||
            ($usage->status ?? null) !== 'SUCCESS' ||
            ($usage->command->name ?? null) !== 'usage' ||
            !is_array($groups)
        ) {
            return null;
        }
        $limits = [];
        foreach ($groups as $group) {
            if (!is_string($group->description ?? null) || !is_array($group->buckets ?? null)) {
                return null;
            }
            $members = preg_split('/[:,]\s*/', $group->description);
            if (!in_array($label, $members, strict: true)) {
                continue;
            }
            foreach ($group->buckets as $bucket) {
                $fraction = $bucket->remaining_fraction ?? null;
                $reset = is_string($bucket->reset_time ?? null) ? strtotime($bucket->reset_time) : false;
                $window = $bucket->window ?? null;
                if (
                    !is_string($window) ||
                    $window === '' ||
                    !is_numeric($fraction) ||
                    $fraction < 0 ||
                    $fraction > 1 ||
                    $reset === false ||
                    $reset <= time()
                ) {
                    return null;
                }
                $limits[] = [
                    'type' => $window,
                    'scope' => null,
                    'percent used' => 100 - $fraction * 100,
                    'resets_at' => date(\DateTimeInterface::ATOM, $reset)
                ];
            }
        }
        return $limits ?: null;
    }

    protected function binaryName(): string
    {
        return 'agy';
    }

    /**
     * The run replaces the home directory (see buildArgs), and only "env" can do that after the
     * shell has found the cli with the user's own PATH.
     */
    protected function resolveBinary(): ?string
    {
        return parent::resolveBinary() === null ? null : 'env';
    }

    /**
     * Antigravity has no option for its configuration directory, so every run gets its own home:
     * the session store, or one below the native profile like Codex keeps it. The rules, skills and
     * mcp servers of this run are linked into its config; the login and the ssh and git identity of
     * the account are shared, because the agent's own commands run with this home as well.
     */
    protected function antigravityHome(): string
    {
        $userHome = rtrim($this->userHome(), characters: '/');
        $home =
            $this->harnessStore('antigravity') ??
            $userHome .
                '/.gemini/aihelper/' .
                preg_replace('/[^a-zA-Z0-9_\-]/', replacement: '_', subject: (string) $this->session_id);
        $native = ($this->harnessAuthStore('antigravity') ?? $userHome) . '/.gemini/antigravity-cli';
        $links = [];
        $path = $this->antigravityAuthFile($native);
        if ($path !== null) {
            $links[$home . '/.gemini/antigravity-cli/' . basename($path)] = $path;
        }
        foreach (['.ssh', '.gitconfig'] as $identity) {
            if ($this->isRemote() || file_exists($userHome . '/' . $identity)) {
                $links[$home . '/' . $identity] = $userHome . '/' . $identity;
            }
        }
        $config = [];
        if ($this->system_prompt !== null) {
            // global rules are capped at 24 KB per file by the cli
            $config['AGENTS.md'] = $this->payloadFile('antigravity/AGENTS.md', $this->system_prompt);
        }
        $skills = $this->placeSkills('antigravity/skills');
        if ($skills !== null) {
            $config['skills'] = $skills;
        }
        $servers = [];
        foreach ($this->harnessMcpServers() as $name => $server) {
            $entry = ['serverUrl' => $server['url']];
            if ($server['token'] !== null && trim((string) $server['token']) !== '') {
                $entry['headers'] = ['Authorization' => 'Bearer ' . $server['token']];
            }
            $servers[$name] = $entry;
        }
        if ($servers !== []) {
            $config['mcp_config.json'] = $this->payloadFile(
                'antigravity/mcp_config.json',
                json_encode(['mcpServers' => $servers], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }
        // without isolation the account's own rules, skills and servers fill in what the run does not bring
        if ($this->isolate_harness_config !== true) {
            foreach (['AGENTS.md', 'skills', 'mcp_config.json'] as $entry) {
                if (
                    !isset($config[$entry]) &&
                    ($this->isRemote() || file_exists($userHome . '/.gemini/config/' . $entry))
                ) {
                    $config[$entry] = $userHome . '/.gemini/config/' . $entry;
                }
            }
        }
        foreach ($config as $entry => $target) {
            $links[$home . '/.gemini/config/' . $entry] = $target;
        }
        $this->prepareHarnessStore([$native, $home . '/.gemini/antigravity-cli', $home . '/.gemini/config'], $links);
        return $home;
    }

    /**
     * Keep concurrent ACP prompts on the same conversation.
     */
    protected function harnessKeepsStdinOpen(): bool
    {
        return $this->harnessSupportsSteering();
    }

    /**
     * Use ACP when the caller needs to inject messages before the turn finishes.
     */
    protected function harnessSupportsSteering(): bool
    {
        return $this->input_callback instanceof \Closure;
    }

    /**
     * Match the quota bucket to the effort actually supported by this model.
     */
    protected function antigravityEffort(): string
    {
        $efforts = array_column($this->models, 'efforts', 'name')[$this->model] ?? [];
        $rank = array_flip($this->getEffortValues());
        $effort = $efforts[0] ?? '';
        foreach ($efforts as $candidate) {
            if ($rank[$candidate] <= ($rank[$this->effort ?? ''] ?? PHP_INT_MAX)) {
                $effort = $candidate;
            }
        }
        return $effort;
    }

    protected function buildArgs(): array
    {
        $effort = $this->antigravityEffort();
        if ($this->harnessSupportsSteering()) {
            return [
                'HOME=' . $this->antigravityHome(),
                'node',
                $this->payloadFile('antigravity.mjs', (string) file_get_contents(__DIR__ . '/harness/antigravity.mjs')),
                $this->isRemote() ? $this->binaryName() : (string) parent::resolveBinary(),
                $this->cli_session_id ?? '',
                $this->model ?? '',
                $effort,
                $this->cli_resume_latest ? '1' : '0'
            ];
        }
        $args = [
            'HOME=' . $this->antigravityHome(),
            $this->isRemote() ? $this->binaryName() : (string) parent::resolveBinary(),
            '--input-format',
            'stream-json',
            '--output-format',
            'stream-json',
            '--dangerously-skip-permissions'
        ];
        if ($this->cli_session_id !== null) {
            $args[] = '--conversation';
            $args[] = $this->cli_session_id;
        }
        if ($this->cli_session_id === null && $this->cli_resume_latest) {
            $args[] = '--continue';
        }
        if ($this->model !== null) {
            $args[] = '--model';
            $args[] = $this->model;
        }
        if ($effort !== '') {
            $args[] = '--effort';
            $args[] = $effort;
        }
        return $args;
    }

    /**
     * Skills are linked into the run's config, so the cli reads them below .gemini/config/skills.
     */
    protected function isHarnessSkillTool(string $name, mixed $input): bool
    {
        $serialized = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return parent::isHarnessSkillTool($name, $input) ||
            (is_string($serialized) &&
                str_contains($serialized, '/.gemini/config/skills/') &&
                str_contains($serialized, '/SKILL.md'));
    }

    protected function harnessInput(string $prompt): string
    {
        if ($this->harnessSupportsSteering()) {
            return json_encode(
                [
                    'text' => $this->appendFileNote($prompt),
                    ...$this->harness_steer_id !== null ? ['steering_id' => $this->harness_steer_id] : []
                ],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            ) . "\n";
        }
        // the stream input takes text blocks only; files are named, the cli reads them itself
        return json_encode(
            [
                'event' => 'user',
                'message' => ['content' => [['type' => 'text', 'text' => $this->appendFileNote($prompt)]]]
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";
    }

    protected function handleEvent(array $event, object $result, ?\Closure $emit): void
    {
        $type = $event['event'] ?? null;
        if ($type === 'steering_receipt') {
            $this->steeringReceipt($event['id'], $event['status']);
            return;
        }
        if ($type === 'init') {
            $this->startAntigravityTurn($event, $emit);
            return;
        }

        if ($type === 'step_update') {
            $this->handleAntigravityStep($event, $emit, $result);
            return;
        }

        if ($type !== 'result') {
            $this->emitHarnessLifecycleEvent($event);
            return;
        }
        $this->harness_turn_complete = true;
        if ($this->turn_usage !== [] && is_array($event['result'] ?? null)) {
            $event['result']['usage'] = $this->turn_usage;
        }
        // a later run that fails before its init must not report this turn's calls
        $this->turn_usage = [];
        $this->emitHarnessLifecycleEvent($event);
        $data = is_array($event['result'] ?? null) ? $event['result'] : [];
        $success = ($data['status'] ?? null) === 'SUCCESS';
        // a reply that arrived without deltas still belongs to the turn
        $hasText = array_filter(
            $result->result->content,
            static fn(object $block): bool => ($block->type ?? null) === 'text'
        );
        if ($hasText === [] && trim((string) ($data['response'] ?? '')) !== '') {
            $index = $this->content_block_index++;
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_start',
                'index' => $index,
                'content_block' => ['type' => 'text', 'text' => '']
            ]);
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_delta',
                'index' => $index,
                'delta' => ['type' => 'text_delta', 'text' => (string) $data['response']]
            ]);
            $this->emitAnthropicEvent($emit, ['type' => 'content_block_stop', 'index' => $index]);
            $result->result->content[] = (object) ['type' => 'text', 'text' => (string) $data['response']];
        }
        $result->result->harness_success = $success;
        $result->result->stop_reason = 'end_turn';
        $result->result->usage = (object) [
            'input_tokens' => (int) ($data['usage']['input_tokens'] ?? 0),
            'cache_creation_input_tokens' => 0,
            'cache_read_input_tokens' => (int) ($data['usage']['cache_read_tokens'] ?? 0),
            'output_tokens' => (int) ($data['usage']['output_tokens'] ?? 0)
        ];
        $this->harness_costs = 0.0;
        if (!$success) {
            $result->result->error = (object) [
                'message' => trim((string) ($data['error'] ?? '')) ?: 'Antigravity turn failed'
            ];
        }
        $this->emitAnthropicEvent($emit, [
            'type' => 'message_delta',
            'delta' => ['stop_reason' => 'end_turn', 'stop_sequence' => null],
            'usage' => (array) $result->result->usage
        ]);
        $this->emitAnthropicEvent($emit, ['type' => 'message_stop']);
        $this->message_started = false;
    }

    /**
     * Emit only one message start on resume.
     */
    private function startAntigravityTurn(array $event, ?\Closure $emit): void
    {
        if ($event['conversation_id'] ?? false) {
            $sessionId = (string) $event['conversation_id'];
            $this->log($sessionId, 'harness session');
            $this->emitHarnessSession($emit, $sessionId);
        }
        $this->emitHarnessLifecycleEvent($event);
        if ($this->message_started === false) {
            $this->message_started = true;
            $this->content_block_index = 0;
            $this->streamed_steps = [];
            $this->turn_usage = [];
            $this->emitAnthropicEvent($emit, [
                'type' => 'message_start',
                'message' => [
                    'type' => 'message',
                    'role' => 'assistant',
                    'model' => (string) $this->model,
                    'content' => [],
                    'stop_reason' => null,
                    'usage' => ['input_tokens' => 0, 'output_tokens' => 0]
                ]
            ]);
        }
    }

    /**
     * Attribute usage to the current step rather than the resumed session.
     */
    private function handleAntigravityReply(bool $done, array $update, int $step, ?\Closure $emit, object $result): void
    {
        // every model call reports its own usage, the result of a resumed conversation its total
        if ($done && is_array($update['usage'] ?? null)) {
            foreach (['input_tokens', 'output_tokens', 'thinking_tokens', 'cache_read_tokens'] as $key) {
                $this->turn_usage[$key] = ($this->turn_usage[$key] ?? 0) + (int) ($update['usage'][$key] ?? 0);
            }
        }
        $delta = (string) ($update['text_delta'] ?? '');
        if (!isset($this->streamed_steps[$step]) && trim($delta) !== '') {
            $this->streamed_steps[$step] = ['index' => $this->content_block_index++, 'text' => ''];
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_start',
                'index' => $this->streamed_steps[$step]['index'],
                'content_block' => ['type' => 'text', 'text' => '']
            ]);
        }
        if (!isset($this->streamed_steps[$step])) {
            return;
        }
        if ($delta !== '') {
            $this->streamed_steps[$step]['text'] .= $delta;
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_delta',
                'index' => $this->streamed_steps[$step]['index'],
                'delta' => ['type' => 'text_delta', 'text' => $delta]
            ]);
        }
        if ($done) {
            $this->emitAnthropicEvent($emit, [
                'type' => 'content_block_stop',
                'index' => $this->streamed_steps[$step]['index']
            ]);
            $result->result->content[] = (object) [
                'type' => 'text',
                'text' => $this->streamed_steps[$step]['text']
            ];
            unset($this->streamed_steps[$step]);
        }
    }

    /**
     * Distinguish active steps from final tool output.
     */
    private function handleAntigravityStep(array $event, ?\Closure $emit, object $result): void
    {
        $update = is_array($event['step_update'] ?? null) ? $event['step_update'] : [];
        $step = (int) ($update['step_index'] ?? 0);
        $done = ($update['state'] ?? null) !== 'ACTIVE';
        if (($update['step_type'] ?? null) === 'agent_response') {
            $this->handleAntigravityReply($done, $update, $step, $emit, $result);

            return;
        }
        // the cli runs its tools itself, so the calls only become visible to the
        // caller when they are written into the session like a native provider does
        if (($update['step_type'] ?? null) === 'tool') {
            $info = is_array($update['tool_info'] ?? null) ? $update['tool_info'] : [];
            $toolName = (string) ($info['name'] ?? ($update['tool_name'] ?? 'tool'));
            $input = is_array($info['parameters'] ?? null) ? $info['parameters'] : [];
            $id = (string) ($update['tool_call_id'] ?? ($update['conversation_id'] ?? '') . '-' . $step);
            $failed = $done && ($update['state'] ?? null) !== 'DONE';
            $output = $info['output'] ?? ($info['error'] ?? '');
            if (!is_string($output)) {
                $output =
                    json_encode(
                        $output,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                    ) ?:
                    '';
            }
            $hiddenSkill = $this->isHarnessSkillTool($toolName, $input);
            if (!$hiddenSkill) {
                $this->emitTranscript(
                    $id,
                    $this->toolTranscriptLabel($toolName, $input),
                    match (true) {
                        !$done => 'running',
                        $failed => 'error',
                        default => 'completed'
                    },
                    $done ? $output : $input
                );
            }
            if (!$done) {
                return;
            }
            if ($hiddenSkill) {
                $skillInput = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
                preg_match('#/skills/([^/]+)/SKILL\.md#', $skillInput, $skillMatch);
                $this->emitTranscript(
                    $id,
                    'Loaded skill ' . ($skillMatch[1] ?? 'instructions'),
                    $failed ? 'error' : 'completed',
                    $failed ? $output : null
                );
            }
            $result->result->content[] = (object) [
                'type' => 'tool_use',
                'id' => $id,
                'name' => $toolName,
                'input' => $input
            ];
            $result->result->content[] = (object) [
                'type' => 'tool_result',
                'tool_use_id' => $id,
                'is_error' => $failed,
                'content' => $output
            ];
        }
    }
}
