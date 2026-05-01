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
 * EcomAIBridge - Single Product Endpoint
 *
 * GET /ai/product/{id}.json
 * GET /ai/product/{id}.json?mode=compact
 */

$params = $_REQUEST['_route_params'] ?? [];
$id = isset($params['id']) ? (int)$params['id'] : 0;
$mode = $_GET['mode'] ?? 'full';

if ($id <= 0) {
    sendErrorResponse(ERR_VALIDATION, 'Invalid product ID.', 400);
}

try {
    $cache = new FileCache();
    $cacheKey = "product_{$id}_{$mode}";

    // Check cache
    $cached = $cache->get($cacheKey);
    if ($cached !== null) {
        $meta = [
            'mode' => $mode,
            'source' => 'cache',
            'endpoint' => "/ai/product/{$id}.json",
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        sendResponse($cached, $meta);
    }

    $connector = ConnectorFactory::create();
    $transformer = new ProductTransformer();

    $rawProduct = $connector->getProductById($id);

    if ($rawProduct === null) {
        sendErrorResponse(ERR_NOT_FOUND, "Product with ID {$id} not found.", 404);
    }

    $product = $transformer->transform($rawProduct, $mode);

    // Cache the result
    $cache->set($cacheKey, $product, 'product');

    $meta = [
        'mode' => $mode,
        'source' => 'database',
        'endpoint' => "/ai/product/{$id}.json",
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    sendResponse($product, $meta);

} catch (ConnectorException $e) {
    sendErrorResponse(ERR_DB, 'Failed to retrieve product.', 500);
} catch (Exception $e) {
    logError('Product endpoint error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, 'An error occurred retrieving the product.', 500);
}
