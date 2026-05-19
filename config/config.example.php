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
 * EcomAIBridge Configuration
 *
 * Copy this file to config.php and edit the values below.
 * See docs/02-Control-Plane.md for full documentation.
 */

return [
    // ============================================
    // PLATFORM CONFIGURATION
    // ============================================
    'platform' => 'woocommerce',  // woocommerce | opencart | prestashop

    // ============================================
    // DATABASE CONFIGURATION
    // ============================================
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'your_database_name',
        'user' => 'your_db_user',
        'pass' => 'your_db_password',
        'prefix' => '',
        'charset' => 'utf8mb4',
        'persistent' => false,
        'timeout' => 30,
    ],

    // ============================================
    // SYSTEM MODE
    // ============================================
    'mode' => 'read-only',  // read-only | interactive

    // ============================================
    // SECURITY CONFIGURATION
    // ============================================
    'security' => [
        'api_key' => 'CHANGE_THIS_TO_SECURE_RANDOM_STRING',
        'allowed_ips' => [],
        'cors' => [
            'enabled' => false,
            'allowed_origins' => ['*'],
            'allowed_methods' => ['GET', 'POST'],
            'allowed_headers' => ['Content-Type', 'X-API-Key'],
        ],
    ],

    // ============================================
    // ACTION PERMISSIONS
    // ============================================
    'allowed_actions' => [
        'get_product',
        'search_products',
    ],

    // ============================================
    // CACHE CONFIGURATION
    // ============================================
    'cache' => [
        'enabled' => true,
        'driver' => 'file',
        'path' => __DIR__ . '/../cache/',
        'ttl' => [
            'products' => 300,
            'product' => 600,
            'status' => 60,
        ],
    ],

    // ============================================
    // API CONFIGURATION
    // ============================================
    'api' => [
        'base_url' => 'https://example.com',
        'response' => [
            'include_meta' => true,
            'pretty_print' => false,
            'compress' => true,
        ],
        'pagination' => [
            'default_limit' => 50,
            'max_limit' => 100,
        ],
    ],

    // ============================================
    // STORE METADATA (for AI Context)
    // ============================================
    'store' => [
        'name' => 'Your Store Name',
        'description' => '',
        'currency' => 'USD',
        'locale' => 'en_US',
        'timezone' => 'UTC',
    ],

    // ============================================
    // TRANSFORMATION CONFIGURATION
    // ============================================
    'transform' => [
        'text' => [
            'strip_html' => true,
            'decode_entities' => true,
            'trim_whitespace' => true,
            'max_length' => [
                'title' => 200,
                'description' => 2000,
                'short_description' => 500,
            ],
        ],
        'numbers' => [
            'decimal_places' => 2,
        ],
        'images' => [
            'include_thumbnails' => true,
            'max_images' => 10,
        ],
    ],

    // ============================================
    // PLATFORM-SPECIFIC CONFIGURATION
    // ============================================
    'platform_config' => [
        'woocommerce' => [
            'table_prefix' => 'wp_',
            'product_types' => ['simple', 'variable', 'grouped', 'external'],
            'include_variations' => false,
            'stock_status_map' => [
                'instock' => 'in_stock',
                'outofstock' => 'out_of_stock',
                'onbackorder' => 'preorder',
            ],
        ],
        'opencart' => [
            'table_prefix' => 'oc_',
            'language_id' => 1,
            'store_id' => 0,
            'image_base_url' => 'https://example.com',  // Your OpenCart store URL
            'stock_status_map' => [
                'In Stock' => 'in_stock',
                'Out Of Stock' => 'out_of_stock',
                'Pre-Order' => 'preorder',
                '2-3 Days' => 'in_stock',
            ],
        ],
    ],

    // ============================================
    // LOGGING CONFIGURATION
    // ============================================
    'logging' => [
        'enabled' => true,
        'path' => __DIR__ . '/../logs/',
        'level' => 'error',
        'files' => [
            'access' => 'access.log',
            'error' => 'error.log',
            'action' => 'action.log',
        ],
    ],

    // ============================================
    // FEATURE FLAGS
    // ============================================
    'features' => [
        'search' => true,
        'filtering' => true,
        'sorting' => true,
        'categories' => true,
    ],

    // ============================================
    // AI INTEGRATION PROTOCOLS
    // ============================================
    'ai_protocols' => [
        'discovery' => true,
        'tools_endpoint' => true,
        'openapi' => false,
        'mcp' => false,
        'compact_mode' => true,
    ],

    // ============================================
    // PERFORMANCE
    // ============================================
    'performance' => [
        'memory_limit' => '256M',
        'max_execution_time' => 30,
    ],

    // ============================================
    // AI CHAT WIDGET (Optional)
    // ============================================
    'chat' => [
        'enabled' => false,
        'provider' => 'claude',          // claude | openai | deepseek | glm | groq | mistral | custom
        'api_key' => '',                 // Your LLM API key
        'base_url' => '',               // Only needed for 'custom' provider (any OpenAI-compatible API)
        'model' => '',                   // Leave empty for provider default
        'max_tokens' => 1024,
        'rate_limit' => 10,              // Max requests per IP per minute (set to 0 to disable)
        'daily_cap'  => 10,              // Max messages per IP per day (set to 0 to disable; protects LLM budget)
        'allowed_origins' => ['*'],      // CORS origins for the widget
        'system_prompt' => '',           // Leave empty for default prompt
    ],

    // ============================================
    // WIDGET APPEARANCE
    // ============================================
    'widget' => [
        'theme' => '#2563eb',           // Theme color (hex) — used for header, buttons, accents
        'position' => 'right',          // 'right' or 'left'
        'title' => '',                  // Widget title (empty = store name)
        'welcome' => '',                // Welcome message (empty = default)
        'placeholder' => '',            // Input placeholder (empty = default)
    ],

    // ============================================
    // DEBUG (disable in production)
    // ============================================
    'debug' => [
        'enabled' => false,
        'log_queries' => false,
        'show_errors' => false,
        'profiling' => false,
    ],
];
