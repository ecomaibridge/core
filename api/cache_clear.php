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
 * EcomAIBridge - Cache Clear Endpoint
 *
 * POST /ai/cache/clear              — Clear all cache
 * POST /ai/cache/clear?key=products — Clear specific cache key
 *
 * Requires API key via X-API-Key header or api_key body param.
 */

// Verify API key
$apiKey = $_SERVER['HTTP_X_API_KEY']
    ?? $_POST['api_key']
    ?? null;

$configKey = Config::get('security.api_key');

if (!$apiKey || !hash_equals($configKey, $apiKey)) {
    sendErrorResponse(ERR_UNAUTHORIZED, 'Valid API key required to clear cache.', 401);
}

$cache = new FileCache();
$specificKey = $_GET['key'] ?? $_POST['key'] ?? null;

if ($specificKey) {
    $cache->delete($specificKey);
    sendResponse([
        'cleared' => $specificKey,
        'message' => "Cache key '{$specificKey}' cleared.",
    ], [
        'endpoint' => '/ai/cache/clear',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
} else {
    $count = $cache->clear();
    sendResponse([
        'cleared' => $count,
        'message' => "All {$count} cache entries cleared.",
    ], [
        'endpoint' => '/ai/cache/clear',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
}
