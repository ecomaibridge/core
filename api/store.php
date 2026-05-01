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
 * EcomAIBridge - Store Metadata Endpoint
 *
 * GET /ai/store.json
 * Returns store context information for AI agents.
 */

try {
    $connector = ConnectorFactory::create();
    $status = $connector->getStatus();

    $storeConfig = Config::get('store', []);

    $data = [
        'name' => $storeConfig['name'] ?? 'Unknown Store',
        'description' => $storeConfig['description'] ?? '',
        'platform' => Config::get('platform'),
        'currency' => $storeConfig['currency'] ?? 'USD',
        'locale' => $storeConfig['locale'] ?? 'en_US',
        'timezone' => $storeConfig['timezone'] ?? 'UTC',
        'product_count' => $status['product_count'] ?? 0,
        'mode' => Config::get('mode'),
        'capabilities' => [
            'read_products' => true,
            'search_products' => Config::get('features.search', true),
            'categories' => Config::get('features.categories', true),
            'batch_retrieve' => true,
            'compact_mode' => Config::get('ai_protocols.compact_mode', true),
            'actions' => Config::get('mode') === MODE_INTERACTIVE,
        ],
        'endpoints' => [
            'products' => '/ai/products.json',
            'product' => '/ai/product/{id}.json',
            'categories' => '/ai/categories.json',
            'store' => '/ai/store.json',
            'tools' => '/ai/tools.json',
            'batch' => '/ai/products/batch.json?ids=1,2,3',
            'status' => '/ai/status.json',
            'action' => '/ai/action',
        ],
        'support_email' => $storeConfig['support_email'] ?? '',
        'support_url' => $storeConfig['support_url'] ?? '',
        'return_policy_url' => $storeConfig['return_policy_url'] ?? '',
        'shipping_info' => $storeConfig['shipping_info'] ?? '',
        'business_hours' => $storeConfig['business_hours'] ?? '',
    ];

    // Remove empty optional fields
    foreach (['support_email', 'support_url', 'return_policy_url', 'shipping_info', 'business_hours', 'description'] as $field) {
        if (empty($data[$field])) {
            unset($data[$field]);
        }
    }

    $meta = [
        'endpoint' => '/ai/store.json',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'version' => ECOM_AI_BRIDGE_VERSION,
    ];

    sendResponse($data, $meta);

} catch (Exception $e) {
    logError('Store endpoint error: ' . $e->getMessage());
    sendErrorResponse(ERR_SYSTEM, 'An error occurred retrieving store info.', 500);
}
