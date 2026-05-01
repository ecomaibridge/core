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
 * EcomAIBridge - System Constants
 */

// Version
define('ECOM_AI_BRIDGE_VERSION', '1.0.0');

// Paths
define('ECOM_AI_ROOT', dirname(dirname(__DIR__)));
define('ECOM_AI_SRC', ECOM_AI_ROOT . '/src');
define('ECOM_AI_CONFIG', ECOM_AI_ROOT . '/config');
define('ECOM_AI_CACHE', ECOM_AI_ROOT . '/cache');
define('ECOM_AI_LOGS', ECOM_AI_ROOT . '/logs');
define('ECOM_AI_API',  ECOM_AI_ROOT . '/api');
define('ECOM_AI_DATA', ECOM_AI_ROOT . '/data');

// System modes
define('MODE_READ_ONLY', 'read-only');
define('MODE_INTERACTIVE', 'interactive');

// Error codes
define('ERR_CONFIG', 'CONFIG_ERROR');
define('ERR_DB', 'DB_ERROR');
define('ERR_NOT_FOUND', 'NOT_FOUND');
define('ERR_VALIDATION', 'VALIDATION_ERROR');
define('ERR_UNAUTHORIZED', 'UNAUTHORIZED');
define('ERR_FORBIDDEN', 'FORBIDDEN');
define('ERR_SYSTEM', 'SYSTEM_ERROR');
define('ERR_METHOD_NOT_ALLOWED', 'METHOD_NOT_ALLOWED');

// HTTP status codes mapped to error codes
define('ERROR_HTTP_MAP', [
    ERR_CONFIG => 500,
    ERR_DB => 500,
    ERR_NOT_FOUND => 404,
    ERR_VALIDATION => 400,
    ERR_UNAUTHORIZED => 401,
    ERR_FORBIDDEN => 403,
    ERR_SYSTEM => 500,
    ERR_METHOD_NOT_ALLOWED => 405,
    // Action engine error codes
    'MISSING_API_KEY' => 401,
    'INVALID_API_KEY' => 401,
    'MISSING_ACTION_NAME' => 400,
    'INVALID_ACTION_NAME' => 400,
    'ACTION_NOT_FOUND' => 404,
    'ACTION_NOT_ALLOWED' => 403,
    'READ_ONLY_MODE' => 403,
    'EXECUTION_FAILED' => 500,
]);

// Supported platforms
define('PLATFORM_WOOCOMMERCE', 'woocommerce');
define('PLATFORM_OPENCART', 'opencart');
define('PLATFORM_PRESTASHOP', 'prestashop');
define('PLATFORM_CUSTOM', 'custom');
