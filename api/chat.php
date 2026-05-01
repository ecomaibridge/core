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
    $chatStart = microtime(true);
    $llm = new LLMClient();

    if (!$llm->isConfigured()) {
        sendErrorResponse(ERR_CONFIG, 'AI chat is not configured. Add chat.api_key to config.php', 503);
    }

    // Search for relevant products based on the customer's message
    $connector   = ConnectorFactory::create();
    $transformer = new ProductTransformer();

    $maxSearchResults = (int)Config::get('api.pagination.max_limit', 50);
    $products = searchRelevantProducts($connector, $transformer, $message, $maxSearchResults);

    // Call the LLM with product context
    $result = $llm->chat($message, $products, $history);

    // Extract product IDs mentioned in the response for product cards
    $mentionedProducts = filterMentionedProducts($result['reply'], $products);

    $data = [
        'reply' => $result['reply'],
        'products' => $mentionedProducts,
    ];

    if (Config::get('debug.enabled', false)) {
        $data['usage'] = $result['usage'];
        $data['products_searched'] = count($products);
    }

    // Log the chat interaction
    logChat($message, $result['reply'], $result['usage']);

    $meta = [
        'endpoint' => '/ai/chat',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    sendResponse($data, $meta);

} catch (ConnectorException $e) {
    logError('Chat error: ' . $e->getMessage());
    $msg = Config::get('debug.show_errors', false) ? $e->getMessage() : 'Chat service temporarily unavailable.';
    sendErrorResponse(ERR_SYSTEM, $msg, 500);
} catch (Exception $e) {
    logError('Chat error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, 'An error occurred processing your request.', 500);
}

// =========================================================================
// Helper functions
// =========================================================================

/**
 * Search for products relevant to the customer's message.
 * Uses multiple strategies to find the best matches.
 */
function searchRelevantProducts($connector, $transformer, string $message, int $maxResults = 8): array
{
    $products = [];

    // Strategy 1: Direct search with the full message
    $rawProducts = $connector->searchProducts($message, $maxResults);
    if (!empty($rawProducts)) {
        $products = $transformer->transformBatch($rawProducts, 'summary');
    }

    // Strategy 2: If few results, try extracting key terms and searching again
    if (count($products) < 3) {
        $keywords = extractKeywords($message);
        foreach ($keywords as $keyword) {
            if (count($products) >= $maxResults) break;

            $rawExtra = $connector->searchProducts($keyword, min(5, $maxResults));
            $extraProducts = $transformer->transformBatch($rawExtra, 'summary');

            // Merge without duplicates
            $existingIds = array_column($products, 'id');
            foreach ($extraProducts as $p) {
                if (!in_array($p['id'], $existingIds) && count($products) < 8) {
                    $products[] = $p;
                    $existingIds[] = $p['id'];
                }
            }
        }
    }

    return $products;
}

/**
 * Extract meaningful keywords from a customer message.
 */
function extractKeywords(string $message): array
{
    // Remove common words that don't help search
    $stopWords = [
        'i', 'me', 'my', 'we', 'our', 'you', 'your', 'the', 'a', 'an',
        'is', 'are', 'was', 'were', 'be', 'been', 'am', 'do', 'does', 'did',
        'have', 'has', 'had', 'will', 'would', 'could', 'should', 'can',
        'need', 'want', 'looking', 'for', 'find', 'show', 'get', 'buy',
        'what', 'which', 'how', 'much', 'many', 'any', 'some', 'this', 'that',
        'with', 'from', 'about', 'into', 'and', 'or', 'but', 'not', 'no',
        'of', 'in', 'on', 'at', 'to', 'it', 'if', 'so', 'than', 'too',
        'also', 'just', 'like', 'please', 'help', 'tell', 'me', 'know',
        'there', 'here', 'where', 'when', 'who', 'all', 'each', 'every',
        'hi', 'hello', 'hey', 'thanks', 'thank', 'good', 'great',
    ];

    $words = preg_split('/[\s,.\-!?()]+/', strtolower($message));
    $words = array_filter($words, function ($w) use ($stopWords) {
        return strlen($w) >= 3 && !in_array($w, $stopWords);
    });

    return array_values(array_unique($words));
}

/**
 * Filter products to only those likely mentioned/relevant in the LLM response.
 */
function filterMentionedProducts(string $reply, array $products): array
{
    if (empty($products)) return [];

    $mentioned = [];
    $replyLower = strtolower($reply);

    foreach ($products as $p) {
        $titleWords = preg_split('/[\s,.\-!?()]+/', strtolower($p['title']));
        $titleWords = array_filter($titleWords, function ($w) { return strlen($w) >= 4; });

        // Check if enough title words appear in the reply
        $matchCount = 0;
        foreach ($titleWords as $word) {
            if (strpos($replyLower, $word) !== false) {
                $matchCount++;
            }
        }

        // Consider it mentioned if at least half the significant words match
        $threshold = max(1, count($titleWords) / 2);
        if ($matchCount >= $threshold) {
            $mentioned[] = $p;
        }
    }

    // If no products were detected as mentioned, return top 3 from context
    // (the LLM may have described them without using exact names)
    if (empty($mentioned) && !empty($products)) {
        return array_slice($products, 0, 3);
    }

    return array_slice($mentioned, 0, 5);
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
