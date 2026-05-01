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
 * EcomAIBridge - AI Tool Definitions Endpoint
 *
 * GET /ai/tools.json
 * Returns tool-use schema definitions that AI agents can use to interact with this store.
 */

$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

$tools = [
    [
        'name' => 'get_products',
        'description' => 'Retrieve a list of products from the store. Supports filtering by category, pagination, and response modes.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Number of products to return (max ' . Config::get('api.pagination.max_limit', 100) . ')',
                    'default' => Config::get('api.pagination.default_limit', 50),
                ],
                'offset' => [
                    'type' => 'integer',
                    'description' => 'Number of products to skip for pagination',
                    'default' => 0,
                ],
                'category' => [
                    'type' => 'string',
                    'description' => 'Filter by category slug or name',
                ],
                'mode' => [
                    'type' => 'string',
                    'enum' => ['full', 'summary', 'compact'],
                    'description' => 'Response detail level. compact is most token-efficient.',
                    'default' => 'full',
                ],
            ],
        ],
        'endpoint' => "{$basePath}/ai/products.json",
        'method' => 'GET',
    ],
    [
        'name' => 'get_product',
        'description' => 'Retrieve detailed information about a specific product by its ID.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'id' => [
                    'type' => 'integer',
                    'description' => 'The product ID',
                ],
                'mode' => [
                    'type' => 'string',
                    'enum' => ['full', 'summary', 'compact'],
                    'description' => 'Response detail level',
                    'default' => 'full',
                ],
            ],
            'required' => ['id'],
        ],
        'endpoint' => "{$basePath}/ai/product/{id}.json",
        'method' => 'GET',
    ],
    [
        'name' => 'search_products',
        'description' => 'Search for products by name, description, or SKU.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Search query string',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Maximum number of results',
                    'default' => 20,
                ],
                'mode' => [
                    'type' => 'string',
                    'enum' => ['full', 'summary', 'compact'],
                    'default' => 'summary',
                ],
            ],
            'required' => ['query'],
        ],
        'endpoint' => "{$basePath}/ai/products.json?search={query}",
        'method' => 'GET',
    ],
    [
        'name' => 'get_categories',
        'description' => 'Retrieve the product category tree for the store.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [],
        ],
        'endpoint' => "{$basePath}/ai/categories.json",
        'method' => 'GET',
    ],
    [
        'name' => 'get_store_info',
        'description' => 'Get store metadata including name, currency, product count, and available capabilities.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [],
        ],
        'endpoint' => "{$basePath}/ai/store.json",
        'method' => 'GET',
    ],
    [
        'name' => 'batch_get_products',
        'description' => 'Retrieve multiple products by their IDs in a single request.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'ids' => [
                    'type' => 'string',
                    'description' => 'Comma-separated list of product IDs',
                ],
                'mode' => [
                    'type' => 'string',
                    'enum' => ['full', 'summary', 'compact'],
                    'default' => 'summary',
                ],
            ],
            'required' => ['ids'],
        ],
        'endpoint' => "{$basePath}/ai/products/batch.json?ids={ids}",
        'method' => 'GET',
    ],
];

$meta = [
    'count' => count($tools),
    'endpoint' => '/ai/tools.json',
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    'version' => ECOM_AI_BRIDGE_VERSION,
];

sendResponse($tools, $meta);
