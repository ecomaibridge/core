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
 * EcomAIBridge - AI Chat Endpoint
 *
 * POST /ai/chat
 * Receives a customer question, searches relevant products,
 * sends context + question to the LLM, and returns the response.
 *
 * Request:  { "message": "...", "history": [{role, content}, ...] }
 * Response: { "reply": "...", "products": [...], "usage": {...} }
 */

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendErrorResponse(ERR_METHOD_NOT_ALLOWED, 'Use POST for chat requests.', 405);
}

// CORS headers for widget cross-origin requests
$corsOrigins = Config::get('chat.allowed_origins', Config::get('security.cors.allowed_origins', ['*']));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array('*', $corsOrigins) || in_array($origin, $corsOrigins)) {
    $allowOrigin = in_array('*', $corsOrigins) ? '*' : $origin;
    header('Access-Control-Allow-Origin: ' . $allowOrigin);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Parse input (JSON or form-encoded)
$contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
} else {
    $input = $_POST;
    if (isset($input['history']) && is_string($input['history'])) {
        $input['history'] = json_decode($input['history'], true);
    }
}

$message = trim($input['message'] ?? '');
$history = $input['history'] ?? [];

// Validate
if ($message === '') {
    sendErrorResponse(ERR_VALIDATION, 'Message is required.', 400);
}

if (mb_strlen($message) > 1000) {
    sendErrorResponse(ERR_VALIDATION, 'Message too long (max 1000 characters).', 400);
}

// Check rate limiting (per-IP, per-minute + daily cap)
$chatConfig = Config::get('chat', []);
$rateLimit  = (int)($chatConfig['rate_limit'] ?? 5);
$dailyCap   = (int)($chatConfig['daily_cap']  ?? 10);
checkRateLimit($rateLimit);
checkDailyCap($dailyCap);

try {
    $llm = new LLMClient();

    if (!$llm->isConfigured()) {
        sendErrorResponse(ERR_CONFIG, 'AI chat is not configured. Add chat.api_key to config.php', 503);
    }

    $connector    = ConnectorFactory::create();
    $transformer  = new ProductTransformer();
    $tools        = McpTools::getChatTools();
    $systemPrompt = $llm->buildChatSystemPrompt();

    // Build initial message stack: capped history + current user message.
    $maxHistory    = (int)Config::get('chat.max_history', 5);
    $cappedHistory = array_slice(is_array($history) ? $history : [], -$maxHistory);

    $messages = [];
    foreach ($cappedHistory as $msg) {
        if (isset($msg['role'], $msg['content'])) {
            $messages[] = [
                'role'    => (string)$msg['role'],
                'content' => (string)$msg['content'],
            ];
        }
    }
    $messages[] = ['role' => 'user', 'content' => $message];

    // Tool-execution loop. Each iteration is one LLM call. The first iteration
    // exposes tools; subsequent iterations must produce a final text reply
    // (no exploratory re-searching with relaxed filters).
    $maxIterations     = 3;
    $collectedProducts = [];
    $finalReply        = '';

    for ($i = 0; $i < $maxIterations; $i++) {
        $iterTools = ($i === 0) ? $tools : [];
        $resp      = $llm->callWithTools($systemPrompt, $messages, $iterTools);

        if ($resp['stop_reason'] !== 'tool_use' || empty($resp['tool_calls'])) {
            $finalReply = (string)$resp['content'];
            break;
        }

        // Append the assistant turn (with tool_calls) so the next call sees
        // the full conversation state.
        $messages[] = [
            'role'       => 'assistant',
            'content'    => (string)$resp['content'],
            'tool_calls' => $resp['tool_calls'],
        ];

        // Execute each requested tool call and append its result.
        foreach ($resp['tool_calls'] as $tc) {
            $exec = executeChatTool($tc['name'], $tc['arguments'], $connector, $transformer);
            foreach ($exec['products'] as $p) {
                $collectedProducts[] = $p;
            }
            $messages[] = [
                'role'         => 'tool',
                'tool_call_id' => $tc['id'],
                'content'      => json_encode($exec['for_llm']),
            ];
        }
    }

    // Strip Llama-style tool-call syntax that smaller models occasionally leak.
    $finalReply = stripToolCallLeak($finalReply);

    // Safety net: if the iteration cap was hit without composing a final
    // reply, ask once more with tools disabled so we always return text.
    if (trim($finalReply) === '') {
        $resp       = $llm->callWithTools($systemPrompt, $messages, []);
        $finalReply = stripToolCallLeak((string)$resp['content']);
    }

    // De-dupe accumulated products by id, cap card count.
    $cardLimit = 6;
    $unique    = [];
    foreach ($collectedProducts as $p) {
        $pid = (int)($p['id'] ?? 0);
        if ($pid > 0 && !isset($unique[$pid])) {
            $unique[$pid] = $p;
        }
    }
    $productCards = array_slice(array_values($unique), 0, $cardLimit);

    $data = [
        'reply'    => $finalReply,
        'products' => $productCards,
    ];

    if (Config::get('debug.enabled', false)) {
        $data['products_searched'] = count($collectedProducts);
    }

    logChat($message, $finalReply, ['input_tokens' => 0, 'output_tokens' => 0]);

    $meta = [
        'endpoint'  => '/ai/chat',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    sendResponse($data, $meta);

} catch (ConnectorException $e) {
    // ConnectorException messages already come from friendlyError() — safe to show shoppers.
    logError('Chat error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, $e->getMessage(), 500);
} catch (Exception $e) {
    logError('Chat error: ' . $e->getMessage());
    $msg = Config::get('debug.show_errors', false) ? $e->getMessage() : 'An error occurred processing your request.';
    sendErrorResponse(ERR_SYSTEM, $msg, 500);
}

// =========================================================================
// Helper functions
// =========================================================================

/**
 * Execute a tool call requested by the LLM during chat.
 *
 * Returns two views:
 *   - for_llm:  compact array sent back to the LLM (id, title, price, etc).
 *   - products: full transformed product records used to render widget cards.
 */
function executeChatTool(string $name, array $arguments, $connector, $transformer): array
{
    if ($name !== 'search_products') {
        return [
            'for_llm'  => ['error' => 'Unknown tool: ' . $name],
            'products' => [],
        ];
    }

    $query = isset($arguments['query']) ? trim((string)$arguments['query']) : '';
    if ($query === '') {
        return [
            'for_llm'  => ['error' => 'Missing required argument: query'],
            'products' => [],
        ];
    }

    $minPrice = isset($arguments['min_price']) && is_numeric($arguments['min_price'])
        ? (float)$arguments['min_price']
        : null;
    $maxPrice = isset($arguments['max_price']) && is_numeric($arguments['max_price'])
        ? (float)$arguments['max_price']
        : null;
    $category = (isset($arguments['category']) && $arguments['category'] !== '' && $arguments['category'] !== null)
        ? (string)$arguments['category']
        : null;

    $requested = isset($arguments['limit']) && is_numeric($arguments['limit']) ? (int)$arguments['limit'] : 6;
    $limit     = max(1, min($requested > 0 ? $requested : 6, 10));

    try {
        $rawProducts = $connector->searchProducts($query, $limit, true, $minPrice, $maxPrice, $category);
    } catch (Exception $e) {
        return [
            'for_llm'  => ['error' => 'Product search failed.'],
            'products' => [],
        ];
    }

    $products = $transformer->transformBatch($rawProducts, 'summary');

    // Compact view for the LLM — minimal tokens, only what's needed for selection.
    $forLlm = [];
    foreach ($products as $p) {
        $forLlm[] = [
            'id'           => (int)($p['id'] ?? 0),
            'title'        => (string)($p['title'] ?? ''),
            'price'        => isset($p['price']) ? (float)$p['price'] : null,
            'currency'     => (string)($p['currency'] ?? Config::get('store.currency', 'USD')),
            'availability' => (string)($p['availability'] ?? 'in_stock'),
        ];
    }

    return [
        'for_llm'  => [
            'count'    => count($forLlm),
            'products' => $forLlm,
        ],
        'products' => $products,
    ];
}

/**
 * Strip Llama-style tool-call syntax that smaller models leak into the
 * visible text content despite also emitting a proper structured tool_call.
 */
function stripToolCallLeak(string $reply): string
{
    // <function=name>{...}</function> — most common, also catches missing-bracket variant
    $reply = (string)preg_replace('#<?function\s*=\s*\w+\s*>.*?</function>#is', '', $reply);

    // Llama special tokens occasionally leak when tool calls are stringified
    $reply = (string)preg_replace('#<\|python_tag\|>.*?<\|eom_id\|>#is', '', $reply);
    $reply = (string)preg_replace('#<\|[a-z_]+\|>#i', '', $reply);

    return trim($reply);
}

/**
 * Simple IP-based rate limiting using file cache.
 */
function checkRateLimit(int $maxPerMinute): void
{
    if ($maxPerMinute <= 0) return;

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $cacheDir = Config::get('cache.path', ECOM_AI_CACHE . '/');
    $rateFile = $cacheDir . 'rate_' . md5($ip) . '.json';

    $now = time();
    $window = 60; // 1 minute

    $data = ['count' => 0, 'window_start' => $now];
    if (file_exists($rateFile)) {
        $data = json_decode(file_get_contents($rateFile), true) ?: $data;
    }

    // Reset if window expired
    if (($now - $data['window_start']) >= $window) {
        $data = ['count' => 0, 'window_start' => $now];
    }

    $data['count']++;

    if ($data['count'] > $maxPerMinute) {
        sendErrorResponse(ERR_FORBIDDEN, 'Too many requests. Please wait a moment.', 429);
    }

    @file_put_contents($rateFile, json_encode($data), LOCK_EX);
}

/**
 * Daily message cap per IP using file cache.
 */
function checkDailyCap(int $maxPerDay): void
{
    if ($maxPerDay <= 0) return;

    $ip       = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $cacheDir = Config::get('cache.path', ECOM_AI_CACHE . '/');
    $capFile  = $cacheDir . 'dailycap_' . md5($ip) . '.json';

    $today = date('Y-m-d');
    $data  = ['date' => $today, 'count' => 0];

    if (file_exists($capFile)) {
        $saved = json_decode(file_get_contents($capFile), true);
        if (isset($saved['date']) && $saved['date'] === $today) {
            $data = $saved;
        }
    }

    $data['count']++;

    if ($data['count'] > $maxPerDay) {
        sendErrorResponse(ERR_FORBIDDEN, 'Daily message limit reached. Please come back tomorrow.', 429);
    }

    @file_put_contents($capFile, json_encode($data), LOCK_EX);
}

/**
 * Log chat interaction.
 */
function logChat(string $question, string $reply, array $usage): void
{
    if (!Config::get('logging.enabled', true)) return;

    $logPath = Config::get('logging.path', ECOM_AI_LOGS . '/');
    $logFile = $logPath . 'chat.log';

    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $tokens = ($usage['input_tokens'] ?? 0) + ($usage['output_tokens'] ?? 0);
    $questionShort = mb_substr(str_replace("\n", ' ', $question), 0, 100);
    $replyShort = mb_substr(str_replace("\n", ' ', $reply), 0, 100);

    $line = "[{$timestamp}] {$ip} | Q: {$questionShort} | A: {$replyShort} | tokens: {$tokens}\n";

    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}
