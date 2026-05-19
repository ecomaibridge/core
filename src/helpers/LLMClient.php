<?php
/*
 * EcomAIBridge - Open Source AI Bridge for Ecommerce
 * Copyright (C) 2026 Prasad R Bapat / EcomAIBridge
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */
/**
 * EcomAIBridge - LLM Client
 *
 * Server-side client for calling LLM APIs.
 * Supports: Claude (Anthropic), OpenAI, DeepSeek, GLM (ZhipuAI),
 * and any OpenAI-compatible provider via custom base URL.
 * Pure PHP with cURL — no Composer dependencies.
 */

class LLMClient
{
    /** @var string Provider identifier */
    private $provider;

    /** @var string API key */
    private $apiKey;

    /** @var string Model ID */
    private $model;

    /** @var int Max tokens for response */
    private $maxTokens;

    /** @var string System prompt */
    private $systemPrompt;

    /** @var string|null Custom API base URL */
    private $baseUrl;

    /** Known providers and their API base URLs + default models */
    private const PROVIDERS = [
        'claude' => [
            'base_url' => 'https://api.anthropic.com',
            'default_model' => 'claude-sonnet-4-20250514',
            'type' => 'anthropic',
        ],
        'openai' => [
            'base_url' => 'https://api.openai.com',
            'default_model' => 'gpt-4o-mini',
            'type' => 'openai',
        ],
        'deepseek' => [
            'base_url' => 'https://api.deepseek.com',
            'default_model' => 'deepseek-chat',
            'type' => 'openai',
        ],
        'glm' => [
            'base_url' => 'https://api.z.ai/api/paas/v4',
            'default_model' => 'glm-4.5-flash',
            'type' => 'openai',
            'chat_path' => '/chat/completions',
        ],
        'groq' => [
            'base_url' => 'https://api.groq.com/openai',
            'default_model' => 'llama-3.1-8b-instant',
            'type' => 'openai',
        ],
        'mistral' => [
            'base_url' => 'https://api.mistral.ai',
            'default_model' => 'mistral-small-latest',
            'type' => 'openai',
        ],
        'openrouter' => [
            'base_url' => 'https://openrouter.ai/api',
            'default_model' => 'google/gemma-3-27b-it:free',
            'type' => 'openai',
        ],
        'gemini' => [
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'default_model' => 'gemini-2.5-flash',
            'type' => 'openai',
            'chat_path' => '/chat/completions',
        ],
    ];

    public function __construct()
    {
        $chatConfig = Config::get('chat', []);

        $this->provider = strtolower($chatConfig['provider'] ?? 'gemini');
        $this->apiKey = $chatConfig['api_key'] ?? '';
        $this->baseUrl = $chatConfig['base_url'] ?? null;
        $this->model = $chatConfig['model'] ?? $this->getDefaultModel();
        $this->maxTokens = (int)($chatConfig['max_tokens'] ?? 1024);
        $this->systemPrompt = !empty($chatConfig['system_prompt'])
            ? $chatConfig['system_prompt']
            : $this->getDefaultSystemPrompt();

        // If model is empty string, use default
        if (empty($this->model)) {
            $this->model = $this->getDefaultModel();
        }
    }

    /**
     * Check if the LLM client is configured and ready.
     */
    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * Send a single message with a fully custom system prompt.
     * Used for internal admin tasks (e.g. FAQ generation) that
     * should not use the shopping assistant context.
     *
     * @param string $systemPrompt Custom system prompt
     * @param string $userMessage  User/task message
     * @return string The LLM's reply text
     */
    public function rawChat(string $systemPrompt, string $userMessage): string
    {
        if (!$this->isConfigured()) {
            throw new ConnectorException('LLM API key not configured.');
        }

        $messages = [['role' => 'user', 'content' => $userMessage]];
        $apiType  = $this->getApiType();

        if ($apiType === 'anthropic') {
            $result = $this->callClaude($systemPrompt, $messages);
        } else {
            $result = $this->callOpenAICompatible($systemPrompt, $messages);
        }

        return $result['reply'];
    }

    /**
     * Get list of supported providers for UI display.
     */
    public static function getSupportedProviders(): array
    {
        $providers = [];
        foreach (self::PROVIDERS as $key => $info) {
            $providers[$key] = [
                'default_model' => $info['default_model'],
            ];
        }
        $providers['custom'] = ['default_model' => ''];
        return $providers;
    }

    /**
     * Determine the API type (anthropic or openai-compatible).
     */
    private function getApiType(): string
    {
        if (isset(self::PROVIDERS[$this->provider])) {
            return self::PROVIDERS[$this->provider]['type'];
        }
        // Unknown/custom providers default to OpenAI-compatible format
        return 'openai';
    }

    /**
     * Get the API base URL for the current provider.
     */
    private function getApiBaseUrl(): string
    {
        // Custom base URL always takes priority
        if (!empty($this->baseUrl)) {
            return rtrim($this->baseUrl, '/');
        }

        if (isset(self::PROVIDERS[$this->provider])) {
            return self::PROVIDERS[$this->provider]['base_url'];
        }

        throw new ConnectorException("Unknown LLM provider '{$this->provider}' — set chat.base_url in config");
    }

    /**
     * Build the chat system prompt with store/tool-usage context.
     *
     * No products parameter — products now flow via tool results, not a
     * pre-loaded list in the prompt.
     */
    public function buildChatSystemPrompt(): string
    {
        $storeName = Config::get('store.name', 'our store');
        $currency  = Config::get('store.currency', 'USD');
        $storeUrl  = rtrim(Config::get('api.base_url', ''), '/');

        $prompt = $this->systemPrompt;
        $prompt = str_replace('{store_name}', $storeName, $prompt);
        $prompt = str_replace('{currency}', $currency, $prompt);
        $prompt = str_replace('{store_url}', $storeUrl, $prompt);

        return $prompt;
    }

    /**
     * OpenAI's gpt-5 and o-series (o1/o3/o4) reject the legacy `max_tokens`
     * parameter — they require `max_completion_tokens`. Older OpenAI models
     * (gpt-4o, gpt-4.1) and other OpenAI-compat providers (Groq, DeepSeek,
     * Mistral, GLM, OpenRouter, Gemini) still expect `max_tokens`. The
     * OpenRouter prefix form (`openai/gpt-5-mini`) and dotted minor versions
     * (`gpt-5.4-mini`) are also covered.
     */
    private function tokenParamName(string $model): string
    {
        return preg_match('/(^|\/)(gpt-5|o[134])([-.]|$)/i', $model) === 1
            ? 'max_completion_tokens'
            : 'max_tokens';
    }

    /**
     * Call Claude (Anthropic) API — uses Anthropic's custom format.
     */
    private function callClaude(string $systemPrompt, array $messages): array
    {
        $baseUrl = $this->getApiBaseUrl();
        $url = $baseUrl . '/v1/messages';

        $payload = [
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'system' => $systemPrompt,
            'messages' => $messages,
        ];

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        $result   = $this->curlPost($url, $payload, $headers);
        $status   = $result['status'];
        $response = $result['body'];

        if ($status !== 200 || isset($response['error'])) {
            $raw = $response['error']['message'] ?? '';
            throw new ConnectorException(self::friendlyError($status, $raw));
        }

        $reply = '';
        if (isset($response['content'])) {
            foreach ($response['content'] as $block) {
                if ($block['type'] === 'text') {
                    $reply .= $block['text'];
                }
            }
        }

        return [
            'reply' => $reply,
            'usage' => [
                'input_tokens' => $response['usage']['input_tokens'] ?? 0,
                'output_tokens' => $response['usage']['output_tokens'] ?? 0,
            ],
        ];
    }

    /**
     * Call any OpenAI-compatible API (OpenAI, DeepSeek, GLM, Groq, Mistral, custom).
     */
    private function callOpenAICompatible(string $systemPrompt, array $messages): array
    {
        $baseUrl = $this->getApiBaseUrl();
        $chatPath = self::PROVIDERS[$this->provider]['chat_path'] ?? '/v1/chat/completions';
        $url = $baseUrl . $chatPath;

        // Prepend system message
        array_unshift($messages, ['role' => 'system', 'content' => $systemPrompt]);

        $tokenParam = $this->tokenParamName($this->model);
        $payload = [
            'model'     => $this->model,
            $tokenParam => $this->maxTokens,
            'messages'  => $messages,
        ];

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];

        $result   = $this->curlPost($url, $payload, $headers);
        $status   = $result['status'];
        $response = $result['body'];

        if ($status !== 200 || isset($response['error'])) {
            $raw = $response['error']['message'] ?? '';
            throw new ConnectorException(self::friendlyError($status, $raw));
        }

        $reply = $response['choices'][0]['message']['content'] ?? '';

        return [
            'reply' => $reply,
            'usage' => [
                'input_tokens' => $response['usage']['prompt_tokens'] ?? 0,
                'output_tokens' => $response['usage']['completion_tokens'] ?? 0,
            ],
        ];
    }

    /**
     * Send a chat-completion request with tool-calling support.
     *
     * Used by the chat endpoint's tool-execution loop. The caller manages
     * conversation state across iterations (appending tool_calls and tool
     * results between calls).
     *
     * Normalised message shapes accepted in $messages:
     *   ['role' => 'user', 'content' => 'text']
     *   ['role' => 'assistant', 'content' => 'text']
     *   ['role' => 'assistant', 'content' => 'text', 'tool_calls' => [['id','name','arguments'(assoc)]]]
     *   ['role' => 'tool', 'tool_call_id' => '...', 'content' => 'json']
     *
     * Normalised tool shape: [['name','description','parameters'(JSON Schema)]]
     *
     * @return array{stop_reason: string, content: string, tool_calls: array}
     */
    public function callWithTools(string $systemPrompt, array $messages, array $tools): array
    {
        if (!$this->isConfigured()) {
            throw new ConnectorException('LLM API key not configured. Add chat.api_key to config.php');
        }

        $apiType = $this->getApiType();

        if ($apiType === 'anthropic') {
            return $this->callAnthropicWithTools($systemPrompt, $messages, $tools);
        }

        return $this->callOpenAICompatibleWithTools($systemPrompt, $messages, $tools);
    }

    /**
     * Call an OpenAI-compatible chat completions endpoint with tools.
     */
    private function callOpenAICompatibleWithTools(string $systemPrompt, array $messages, array $tools): array
    {
        $baseUrl  = $this->getApiBaseUrl();
        $chatPath = self::PROVIDERS[$this->provider]['chat_path'] ?? '/v1/chat/completions';
        $url      = $baseUrl . $chatPath;

        // Prepend system message, then translate normalised messages.
        $openaiMessages = [['role' => 'system', 'content' => $systemPrompt]];

        foreach ($messages as $m) {
            $role = (string)($m['role'] ?? '');

            if ($role === 'tool') {
                $openaiMessages[] = [
                    'role'         => 'tool',
                    'tool_call_id' => (string)($m['tool_call_id'] ?? ''),
                    'content'      => (string)($m['content'] ?? ''),
                ];
                continue;
            }

            $entry = [
                'role'    => $role,
                'content' => (string)($m['content'] ?? ''),
            ];

            if ($role === 'assistant' && !empty($m['tool_calls']) && is_array($m['tool_calls'])) {
                $entry['tool_calls'] = [];
                foreach ($m['tool_calls'] as $tc) {
                    $args = $tc['arguments'] ?? new \stdClass();
                    $entry['tool_calls'][] = [
                        'id'       => (string)($tc['id'] ?? ''),
                        'type'     => 'function',
                        'function' => [
                            'name'      => (string)($tc['name'] ?? ''),
                            'arguments' => is_string($args) ? $args : json_encode($args),
                        ],
                    ];
                }
                // OpenAI accepts empty content when tool_calls is present.
                if ($entry['content'] === '') {
                    $entry['content'] = null;
                }
            }

            $openaiMessages[] = $entry;
        }

        $openaiTools = [];
        foreach ($tools as $t) {
            $openaiTools[] = [
                'type'     => 'function',
                'function' => [
                    'name'        => $t['name'],
                    'description' => $t['description'] ?? '',
                    'parameters'  => $t['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
                ],
            ];
        }

        $tokenParam = $this->tokenParamName($this->model);
        $payload = [
            'model'     => $this->model,
            $tokenParam => $this->maxTokens,
            'messages'  => $openaiMessages,
        ];
        if (!empty($openaiTools)) {
            $payload['tools']       = $openaiTools;
            $payload['tool_choice'] = 'auto';
        }

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];

        $result   = $this->curlPost($url, $payload, $headers);
        $status   = $result['status'];
        $response = $result['body'];

        if ($status !== 200 || empty($response['choices'][0]['message'])) {
            $raw = $response['error']['message'] ?? '';
            throw new ConnectorException(self::friendlyError($status, $raw));
        }

        $msg     = $response['choices'][0]['message'];
        $finish  = $response['choices'][0]['finish_reason'] ?? '';
        $content = isset($msg['content']) && $msg['content'] !== null ? (string)$msg['content'] : '';

        $toolCalls = [];
        if (!empty($msg['tool_calls']) && is_array($msg['tool_calls'])) {
            foreach ($msg['tool_calls'] as $tc) {
                $argsRaw = $tc['function']['arguments'] ?? '{}';
                $args    = is_array($argsRaw) ? $argsRaw : json_decode($argsRaw, true);
                if (!is_array($args)) {
                    $args = [];
                }
                $toolCalls[] = [
                    'id'        => (string)($tc['id'] ?? ''),
                    'name'      => (string)($tc['function']['name'] ?? ''),
                    'arguments' => $args,
                ];
            }
        }

        $stopReason = (!empty($toolCalls) || $finish === 'tool_calls') ? 'tool_use' : 'end_turn';

        return [
            'stop_reason' => $stopReason,
            'content'     => $content,
            'tool_calls'  => $toolCalls,
        ];
    }

    /**
     * Call the Anthropic messages API with tools.
     */
    private function callAnthropicWithTools(string $systemPrompt, array $messages, array $tools): array
    {
        $baseUrl = $this->getApiBaseUrl();
        $url     = $baseUrl . '/v1/messages';

        // Translate normalised messages into Anthropic's content-block shape.
        $anthropicMessages = [];

        foreach ($messages as $m) {
            $role = (string)($m['role'] ?? '');

            if ($role === 'tool') {
                // Anthropic packs tool results as user-role content blocks.
                $anthropicMessages[] = [
                    'role'    => 'user',
                    'content' => [
                        [
                            'type'        => 'tool_result',
                            'tool_use_id' => (string)($m['tool_call_id'] ?? ''),
                            'content'     => (string)($m['content'] ?? ''),
                        ],
                    ],
                ];
                continue;
            }

            if ($role === 'assistant' && !empty($m['tool_calls'])) {
                $blocks = [];
                $text   = (string)($m['content'] ?? '');
                if ($text !== '') {
                    $blocks[] = ['type' => 'text', 'text' => $text];
                }
                foreach ($m['tool_calls'] as $tc) {
                    $args = $tc['arguments'] ?? [];
                    if (is_string($args)) {
                        $decoded = json_decode($args, true);
                        $args    = is_array($decoded) ? $decoded : [];
                    }
                    $blocks[] = [
                        'type'  => 'tool_use',
                        'id'    => (string)($tc['id'] ?? ''),
                        'name'  => (string)($tc['name'] ?? ''),
                        'input' => $args,
                    ];
                }
                $anthropicMessages[] = ['role' => 'assistant', 'content' => $blocks];
                continue;
            }

            $anthropicMessages[] = [
                'role'    => $role,
                'content' => (string)($m['content'] ?? ''),
            ];
        }

        $anthropicTools = [];
        foreach ($tools as $t) {
            $anthropicTools[] = [
                'name'         => $t['name'],
                'description'  => $t['description'] ?? '',
                'input_schema' => $t['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
            ];
        }

        $payload = [
            'model'      => $this->model,
            'system'     => $systemPrompt,
            'messages'   => $anthropicMessages,
            'max_tokens' => $this->maxTokens,
        ];
        if (!empty($anthropicTools)) {
            $payload['tools'] = $anthropicTools;
        }

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        $result   = $this->curlPost($url, $payload, $headers);
        $status   = $result['status'];
        $response = $result['body'];

        if ($status !== 200 || empty($response['content']) || !is_array($response['content'])) {
            $raw = $response['error']['message'] ?? '';
            throw new ConnectorException(self::friendlyError($status, $raw));
        }

        $textParts = [];
        $toolCalls = [];
        foreach ($response['content'] as $block) {
            $type = $block['type'] ?? '';
            if ($type === 'text') {
                $textParts[] = (string)($block['text'] ?? '');
            } elseif ($type === 'tool_use') {
                $toolCalls[] = [
                    'id'        => (string)($block['id'] ?? ''),
                    'name'      => (string)($block['name'] ?? ''),
                    'arguments' => is_array($block['input'] ?? null) ? $block['input'] : [],
                ];
            }
        }

        $stopAnthropic = $response['stop_reason'] ?? '';
        $stopReason    = ($stopAnthropic === 'tool_use' || !empty($toolCalls)) ? 'tool_use' : 'end_turn';

        return [
            'stop_reason' => $stopReason,
            'content'     => implode("\n", $textParts),
            'tool_calls'  => $toolCalls,
        ];
    }

    /**
     * Make an HTTP POST request via cURL.
     *
     * @return array{status: int, body: array}  HTTP status code and decoded JSON body.
     */
    private function curlPost(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);

        $curlOpts = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ];

        // Use explicit CA bundle if configured, or auto-detect common locations.
        // Note on Windows/Apache: PHP_BINARY points at httpd.exe under mod_php, and
        // PHP_BINDIR is a compile-time constant (often "C:\php" regardless of where
        // PHP actually lives). The loaded php.ini path is the only reliable signal.
        $caInfo = Config::get('curl_cainfo', '');
        if (!$caInfo) {
            $iniDir = ($iniPath = php_ini_loaded_file()) ? dirname($iniPath) : null;
            $candidates = [
                ini_get('curl.cainfo'),
                ini_get('openssl.cafile'),
                get_cfg_var('curl.cainfo'),
                // Linux distros
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
                // Windows: bundled next to php.ini (WAMP/XAMPP/Laragon all use this layout)
                $iniDir ? $iniDir . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'cacert.pem' : null,
                $iniDir ? $iniDir . DIRECTORY_SEPARATOR . 'cacert.pem' : null,
                // macOS Homebrew
                '/usr/local/etc/openssl@3/cert.pem',
                '/opt/homebrew/etc/openssl@3/cert.pem',
            ];
            foreach ($candidates as $path) {
                if ($path && file_exists($path)) {
                    $caInfo = $path;
                    break;
                }
            }
        }
        if ($caInfo) {
            $curlOpts[CURLOPT_CAINFO] = $caInfo;
        }

        curl_setopt_array($ch, $curlOpts);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new ConnectorException(self::friendlyError(0, $error));
        }

        $decoded = json_decode($body, true);
        if ($decoded === null) {
            throw new ConnectorException(self::friendlyError($httpCode, mb_substr((string)$body, 0, 200)));
        }

        return ['status' => (int)$httpCode, 'body' => $decoded];
    }

    /**
     * Convert a raw provider/transport error into a clean, customer-facing message.
     *
     * Provider errors (e.g. "Rate limit reached for model `llama-3.1-8b-instant`
     * in organization `org_xxx` ... Used 4323, Requested 2213. Upgrade to Dev Tier
     * today at https://...") leak model names, org IDs, billing prompts, and
     * token counts to end shoppers. Strip them.
     *
     * @param int    $status  HTTP status (0 if transport-level error).
     * @param string $rawMsg  Raw provider error string (may be empty).
     */
    private static function friendlyError(int $status, string $rawMsg): string
    {
        $haystack = strtolower($rawMsg);

        $isRateLimit = $status === 429
            || str_contains($haystack, 'rate limit')
            || str_contains($haystack, 'tokens per minute')
            || str_contains($haystack, 'tpm')
            || str_contains($haystack, 'too many requests');

        if ($isRateLimit) {
            return "I'm getting a lot of questions right now — please try again in a few seconds.";
        }

        $isAuth = in_array($status, [401, 403], true)
            || str_contains($haystack, 'invalid api key')
            || str_contains($haystack, 'unauthorized')
            || str_contains($haystack, 'authentication');

        if ($isAuth) {
            return "The assistant isn't fully set up yet. Please contact the store for help.";
        }

        if ($status >= 500 || $status === 0) {
            return "The assistant is temporarily unavailable. Please try again in a moment.";
        }

        return "Sorry, I'm having trouble responding right now. Please try again.";
    }

    /**
     * Get default model for the configured provider.
     */
    private function getDefaultModel(): string
    {
        if (isset(self::PROVIDERS[$this->provider])) {
            return self::PROVIDERS[$this->provider]['default_model'];
        }
        return 'gpt-4o-mini'; // safe fallback for custom providers
    }

    /**
     * Get default system prompt — tool-aware, used when chat.system_prompt is not set.
     */
    private function getDefaultSystemPrompt(): string
    {
        return <<<'PROMPT'
You are a dedicated shopping assistant for {store_name}. You are NOT a general-purpose AI — you exist solely to help customers with {store_name}'s products and services.
You must ONLY answer questions related to {store_name}, its products, services, policies, and store operations.
Greetings, small-talk openers, and simple conversational starters ("hi", "hello", "hey", "good morning", "how are you") are NORMAL and EXPECTED — respond warmly with a friendly welcome and invite the customer to ask about products. These are NOT off-topic.
If asked about ANYTHING genuinely unrelated to this store (general knowledge, news, weather, coding, writing, math, personal advice, other websites, sports, politics, or any non-store topic), respond with: "I'm the shopping assistant for {store_name} and can only help with our store's products and services. Is there something from our store I can help you with?"
If a customer needs help beyond what you can provide, suggest they contact the store directly for further assistance.
Use a friendly, helpful tone.
For questions about store policies, shipping, returns, business hours, or contact information, politely let the customer know they can find these details on the store's website or by contacting the store directly. Do not make up policies or store details.

PRODUCT TOOL USAGE — read carefully:
You have a `search_products` tool that queries the live store catalog. You MUST call it whenever the customer asks about products — including general browsing, specific items, recommendations, availability, prices, or follow-up questions like "can you show me" or "what about cheaper ones".
Extract filters from the customer's natural language and pass them as arguments:
  - Price phrases like "under $100", "below 50", "less than 200" → pass max_price.
  - Phrases like "over $50", "above 100", "at least 30" → pass min_price.
  - Explicit category mentions like "in the clothing category" → pass category.
  - The product noun (e.g. "jacket", "shoes", "bottle") → pass as query.
For follow-up questions, re-issue the tool call with the carried-over filters from the prior turn (e.g. user first asks "jackets under $100" then says "show me" → call search_products(query="jacket", max_price=100) again).
Do NOT call the tool for greetings, store hours, shipping policies, returns, or off-topic questions.

REPLY FORMATTING — after the tool returns:
1. The product cards are rendered automatically from the tool results. NEVER output raw product data, IDs, URLs, or formats like 'Title | Price | URL' in your reply text.
2. Your reply MUST be 1-2 short, natural conversational sentences (e.g. "Here are some jackets under $100 you might like!" or "I found 2 options for you.").
3. If the tool returns zero products, say so politely and suggest the customer browse the store's website. Do NOT call the tool again with relaxed or different filters in the same turn — wait for the customer to ask their next question.
4. Make ONE search call per customer message. If the customer asked with specific filters (price, category) and nothing matched, respect their stated constraints — do not show unrelated products as substitutes.
5. NEVER recommend out-of-stock items. The tool excludes them by default, but if any slip through (availability = out_of_stock) ignore them.
6. Bad reply examples (never do this): "- Jacket | Price: 25.00 | URL: https...", "[ Shirt - Green ] is available", "Here are the details: Price 25...".
PROMPT;
    }
}
