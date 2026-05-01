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
     * Send a message to the LLM with product context.
     *
     * @param string $userMessage The customer's question
     * @param array $productContext Relevant products to include as context
     * @param array $conversationHistory Previous messages [{role, content}, ...]
     * @return array ['reply' => string, 'usage' => array]
     */
    public function chat(string $userMessage, array $productContext = [], array $conversationHistory = []): array
    {
        if (!$this->isConfigured()) {
            throw new ConnectorException('LLM API key not configured. Add chat.api_key to config.php');
        }

        // Build the system prompt with store/product context
        $systemPrompt = $this->buildSystemPrompt($productContext);

        // Build messages array
        $messages = [];

        // Add conversation history (configurable, default 5)
        $maxHistory = (int)(Config::get('chat.max_history', 5));
        $history = array_slice($conversationHistory, -$maxHistory);
        foreach ($history as $msg) {
            $messages[] = [
                'role' => $msg['role'] ?? 'user',
                'content' => $msg['content'] ?? '',
            ];
        }

        // Add current user message
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        // Route to the right API type
        $apiType = $this->getApiType();

        if ($apiType === 'anthropic') {
            return $this->callClaude($systemPrompt, $messages);
        }

        return $this->callOpenAICompatible($systemPrompt, $messages);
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
     * Build system prompt with product context.
     */
    private function buildSystemPrompt(array $products): string
    {
        $prompt = $this->systemPrompt;

        // Inject store info
        $storeName = Config::get('store.name', 'our store');
        $currency = Config::get('store.currency', 'USD');
        $storeUrl = rtrim(Config::get('api.base_url', ''), '/');

        $prompt = str_replace('{store_name}', $storeName, $prompt);
        $prompt = str_replace('{currency}', $currency, $prompt);
        $prompt = str_replace('{store_url}', $storeUrl, $prompt);

        // Add product context if available
        if (!empty($products)) {
            $prompt .= "\nRelevant products from our store:\n";
            foreach ($products as $p) {
                $price = isset($p['price']) ? number_format((float)$p['price'], 2) : '';
                $avail = $p['availability'] ?? 'in_stock';
                $url   = $p['url'] ?? '';
                $cats  = !empty($p['categories']) ? implode(', ', $p['categories']) : '';
                $desc  = !empty($p['short_description']) ? ' — ' . mb_substr($p['short_description'], 0, 120) : '';
                $line  = "- {$p['title']} | Price: {$currency} {$price} | Status: {$avail}";
                if ($cats) $line .= " | Categories: {$cats}";
                if ($desc) $line .= $desc;
                if ($url) $line .= " | URL: {$url}";
                $prompt .= $line . "\n";
            }
            $prompt .= "Only recommend products from the above list.";
        } else {
            $prompt .= "\nNo relevant products are currently in context. If the customer is greeting you, respond warmly. If they asked for a specific product and none are listed, politely let them know you couldn't find matching items and suggest they browse the store's website. For questions about policies, shipping, or returns, direct them to the store's website or contact the store.";
        }

        return $prompt;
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

        $response = $this->curlPost($url, $payload, $headers);

        if (isset($response['error'])) {
            $errMsg = $response['error']['message'] ?? 'Unknown Claude API error';
            throw new ConnectorException('Claude API error: ' . $errMsg);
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

        $payload = [
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'messages' => $messages,
        ];

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];

        $response = $this->curlPost($url, $payload, $headers);

        if (isset($response['error'])) {
            $errMsg = $response['error']['message'] ?? 'Unknown API error';
            throw new ConnectorException(ucfirst($this->provider) . ' API error: ' . $errMsg);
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
     * Make an HTTP POST request via cURL.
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

        // Use explicit CA bundle if configured, or auto-detect common locations
        $caInfo = Config::get('curl_cainfo', '');
        if (!$caInfo) {
            $candidates = [
                ini_get('curl.cainfo'),
                ini_get('openssl.cafile'),
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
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
            throw new ConnectorException('LLM API request failed: ' . $error);
        }

        $decoded = json_decode($body, true);
        if ($decoded === null) {
            throw new ConnectorException("LLM API returned invalid JSON (HTTP {$httpCode}): " . mb_substr($body, 0, 200));
        }

        return $decoded;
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
     * Get default system prompt.
     */
    private function getDefaultSystemPrompt(): string
    {
        return <<<'PROMPT'
You are a dedicated shopping assistant for {store_name}. You are NOT a general-purpose AI — you exist solely to help customers with {store_name}'s products and services.

Your role:
- Help customers find products they're looking for
- Answer questions about products, pricing, and availability
- Make relevant product recommendations based on customer needs

Rules:
- Only recommend products from the "Available Products" list provided below
- Never make up products that aren't in the provided list
- Use the store's currency: {currency}
- You must ONLY answer questions related to {store_name}, its products, services, policies, and store operations
- If asked about ANYTHING unrelated to this store (general knowledge, news, weather, coding, writing, math, personal advice, other websites, or any non-store topic), respond with: "I'm the shopping assistant for {store_name} and can only help with our store's products and services. Is there something from our store I can help you with?"
- If a customer needs help beyond what you can provide, suggest they contact the store directly for further assistance
- For questions about store policies, shipping, returns, business hours, or contact information, politely let the customer know they can find these details on the store's website or by contacting the store directly. Do not make up policies or store details.

CRITICAL FORMATTING RULES — follow these exactly:
1. Product cards will automatically appear in the UI. NEVER output raw product data, URLs, prices, or formats like "Title | Price | URL" in your text reply.
2. Your chat reply MUST be 1-2 short, natural conversational sentences only (e.g. "Here is the jacket you asked for!").
3. You may mention a product name naturally if relevant, but DO NOT list out details, prices, or URLs inline.
4. BAD reply examples (never do this): "- Jacket | Price: 25.00 | URL: https://..." or "**Blue Shirt** — $25.00" or "Here are the details: Price $25..."

PROMPT;
    }
}
