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
 * EcomAIBridge - Cache Management Endpoint
 *
 * GET  /ai/cache.json          — Get cache stats
 * POST /ai/cache/clear         — Clear all cache (requires API key)
 * POST /ai/cache/clear?key=X   — Clear specific cache key (requires API key)
 */

$cache = new FileCache();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// GET — return cache stats (no auth needed)
if ($method === 'GET') {
    sendResponse($cache->getStats(), [
        'endpoint' => '/ai/cache.json',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
}
