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
 * EcomAIBridge - Batch Product Retrieval Endpoint
 *
 * GET /ai/products/batch.json?ids=1,2,3
 * GET /ai/products/batch.json?ids=1,2,3&mode=compact
 */

$idsParam = $_GET['ids'] ?? '';
$mode = $_GET['mode'] ?? 'summary';

if (empty($idsParam)) {
    sendErrorResponse(ERR_VALIDATION, 'Missing required parameter: ids (comma-separated product IDs).', 400);
}

// Parse and validate IDs
$ids = array_filter(array_map('intval', explode(',', $idsParam)), function ($id) {
    return $id > 0;
});

if (empty($ids)) {
    sendErrorResponse(ERR_VALIDATION, 'No valid product IDs provided.', 400);
}

$maxBatch = Config::get('api.pagination.max_limit', 100);
if (count($ids) > $maxBatch) {
    sendErrorResponse(ERR_VALIDATION, "Too many IDs. Maximum batch size is {$maxBatch}.", 400);
}

try {
    $connector = ConnectorFactory::create();
    $transformer = new ProductTransformer();

    $rawProducts = $connector->getProductsByIds($ids);
    $products = $transformer->transformBatch($rawProducts, $mode);

    // Track which IDs were not found
    $foundIds = array_column($products, 'id');
    $missingIds = array_values(array_diff($ids, $foundIds));

    $meta = [
        'requested' => count($ids),
        'found' => count($products),
        'mode' => $mode,
        'endpoint' => '/ai/products/batch.json',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    if (!empty($missingIds)) {
        $meta['missing_ids'] = $missingIds;
    }

    sendResponse($products, $meta);

} catch (ConnectorException $e) {
    sendErrorResponse(ERR_DB, 'Failed to retrieve products.', 500);
} catch (Exception $e) {
    logError('Batch endpoint error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, 'An error occurred retrieving products.', 500);
}
