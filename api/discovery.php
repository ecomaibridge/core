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
 * EcomAIBridge - Discovery Manifest
 *
 * GET /.well-known/ai-bridge.json
 *
 * Returns a machine-readable manifest describing the bridge's capabilities,
 * endpoints, and authentication requirements. Follows RFC 8615 (.well-known URIs).
 */

$storeUrl = rtrim(Config::get('api.base_url', ''), '/');

// Build the bridge's own URL dynamically
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$bridgeUrl = $protocol . '://' . $host . $basePath;

// Load action registry for capabilities
$registry = new ActionRegistry();

$manifest = [
    'schema_version' => '1.0',
    'bridge' => [
        'name' => 'EcomAIBridge',
        'version' => ECOM_AI_BRIDGE_VERSION,
        'description' => 'Config-driven AI middleware for ecommerce data access',
        'url' => $bridgeUrl,
    ],
    'store' => [
        'name' => Config::get('store.name', ''),
        'url' => $storeUrl,
        'platform' => Config::get('platform'),
        'currency' => Config::get('store.currency', 'USD'),
        'locale' => Config::get('store.locale', 'en_US'),
    ],
    'capabilities' => [
        'read' => true,
        'write' => Config::get('mode') === MODE_INTERACTIVE,
        'search' => Config::get('features.search', true),
        'actions' => $registry->getNames(),
    ],
    'endpoints' => [
        'base_url' => $bridgeUrl . '/ai',
        'products' => $basePath . '/ai/products.json',
        'product' => $basePath . '/ai/product/{id}.json',
        'categories' => $basePath . '/ai/categories.json',
        'search' => $basePath . '/ai/products.json?search={query}',
        'batch' => $basePath . '/ai/products/batch.json?ids={ids}',
        'status' => $basePath . '/ai/status.json',
        'store_context' => $basePath . '/ai/store.json',
        'tools' => $basePath . '/ai/tools.json',
        'action' => $basePath . '/ai/action',
    ],
    'authentication' => [
        'read_endpoints' => 'none',
        'action_endpoint' => 'api_key',
        'header' => 'X-API-Key',
    ],
    'response_modes' => ['compact', 'summary', 'full'],
];

sendResponse($manifest, ['generated_at' => gmdate('Y-m-d\TH:i:s\Z')]);
