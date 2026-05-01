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
 * EcomAIBridge - Categories Endpoint
 *
 * GET /ai/categories.json
 * Returns the product category tree.
 */

try {
    $cache = new FileCache();
    $cacheKey = 'categories';

    // Check cache
    $cached = $cache->get($cacheKey);
    if ($cached !== null) {
        $meta = [
            'count' => count($cached),
            'source' => 'cache',
            'endpoint' => '/ai/categories.json',
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        sendResponse($cached, $meta);
    }

    $connector = ConnectorFactory::create();
    $categories = $connector->getCategories();

    // Cache with 'categories' TTL (falls back to default 300s)
    $cache->set($cacheKey, $categories, 'categories');

    $meta = [
        'count' => count($categories),
        'source' => 'database',
        'endpoint' => '/ai/categories.json',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    sendResponse($categories, $meta);

} catch (ConnectorException $e) {
    sendErrorResponse(ERR_DB, 'Failed to retrieve categories.', 500);
} catch (Exception $e) {
    logError('Categories endpoint error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, 'An error occurred retrieving categories.', 500);
}
