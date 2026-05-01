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
 * EcomAIBridge - Products List Endpoint
 *
 * GET /ai/products.json
 * GET /ai/products.json?mode=compact
 * GET /ai/products.json?search=hoodie
 * GET /ai/products.json?category=clothing&limit=10&offset=0
 */

$mode   = $_GET['mode']   ?? 'full';
$search = $_GET['search'] ?? null;

// Apply configured limits
$maxLimit = (int)Config::get('api.pagination.max_limit', 100);
$defaultLimit = (int)Config::get('api.pagination.default_limit', 50);
$requestedLimit = isset($_GET['limit']) ? (int)$_GET['limit'] : null;
$effectiveLimit = $requestedLimit !== null
    ? min($requestedLimit, $maxLimit)
    : $defaultLimit;

$filters = [
    'limit'    => $effectiveLimit,
    'offset'   => $_GET['offset']   ?? null,
    'category' => $_GET['category'] ?? null,
];

// Clean out null filters
$filters = array_filter($filters, function ($v) { return $v !== null; });

try {
    $cache = new FileCache();

    // Build a cache key from the request parameters
    // Skip cache for searches (too many permutations)
    $useCache = ($search === null || $search === '');
    $cacheKey = null;

    if ($useCache) {
        $cacheKey = 'products_' . md5($mode . '|' . serialize($filters));
        $cached = $cache->get($cacheKey);
        if ($cached !== null) {
            $meta = [
                'count' => count($cached),
                'mode' => $mode,
                'source' => 'cache',
                'endpoint' => '/ai/products.json',
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
            if (!empty($filters['category'])) {
                $meta['filter_category'] = $filters['category'];
            }
            sendResponse($cached, $meta);
        }
    }

    $connector = ConnectorFactory::create();
    $transformer = new ProductTransformer();

    // Use search if provided, otherwise list products
    if ($search !== null && $search !== '') {
        $searchLimit = min((int)($filters['limit'] ?? $maxLimit), $maxLimit);
        $rawProducts = $connector->searchProducts($search, $searchLimit);
    } else {
        $rawProducts = $connector->getProducts($filters);
    }
    $products = $transformer->transformBatch($rawProducts, $mode);

    // Cache the result (only for non-search requests)
    if ($useCache && $cacheKey) {
        $cacheTtl = (int)Config::get('cache.ttl.products', 300);
        $cache->set($cacheKey, $products, 'products', $cacheTtl);
    }

    $meta = [
        'count' => count($products),
        'mode' => $mode,
        'source' => 'database',
        'endpoint' => '/ai/products.json',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    if ($search !== null) {
        $meta['search_query'] = $search;
    }
    if (!empty($filters['category'])) {
        $meta['filter_category'] = $filters['category'];
    }

    sendResponse($products, $meta);

} catch (ConnectorException $e) {
    sendErrorResponse(ERR_DB, 'Failed to retrieve products.', 500);
} catch (Exception $e) {
    logError('Products endpoint error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, 'An error occurred retrieving products.', 500);
}
