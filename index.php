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
 * EcomAIBridge - Front Controller
 *
 * All requests are routed through this file via .htaccess rewrite rules.
 */

define('ECOM_AI_ENTRY', true);

// ---------------------------------------------------------------
// Config check: config.php must exist before anything works
// ---------------------------------------------------------------
$configFile = __DIR__ . '/config/config.php';

if (!file_exists($configFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error' => 'config_missing',
        'message' => 'Configuration file not found. Copy config/config.example.php to config/config.php and edit it with your settings.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// Derive basePath from actual file location to avoid Apache alias prefix-match issues
$docRoot  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$selfPath = str_replace('\\', '/', __FILE__);
$basePath = ($docRoot && str_starts_with($selfPath, $docRoot))
    ? rtrim(dirname(substr($selfPath, strlen($docRoot))), '/')
    : rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$requestPath = parse_url($requestUri, PHP_URL_PATH);

// Normalize: remove base path to get the route
$route = $requestPath;
if ($basePath !== '' && $basePath !== '/') {
    $route = substr($requestPath, strlen($basePath));
}
$route = '/' . ltrim($route, '/');

// ---------------------------------------------------------------
// Normal bootstrap (config.php exists)
// ---------------------------------------------------------------
require_once __DIR__ . '/src/core/bootstrap.php';

// Load router
require_once __DIR__ . '/src/core/router.php';

// Set common response headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// Initialize router with base path
$router = new Router($basePath);

// Register routes
// Discovery manifest
$router->get('/.well-known/ai-bridge.json', 'discovery.php');

// GET endpoints
$router->get('/ai/status.json', 'status.php');
$router->get('/ai/products.json', 'products.php');
$router->get('/ai/product/{id}.json', 'product.php');
$router->get('/ai/categories.json', 'categories.php');
$router->get('/ai/store.json', 'store.php');
$router->get('/ai/tools.json', 'tools.php');
$router->get('/ai/widget-config.json', 'widget_config.php');
$router->get('/ai/products/batch.json', 'batch.php');

// Cache management
$router->get('/ai/cache.json', 'cache.php');
$router->post('/ai/cache/clear', 'cache_clear.php');

// POST endpoints
$router->post('/ai/action', 'action.php');
$router->post('/ai/chat', 'chat.php');

// MCP Streamable HTTP endpoint (handles POST, GET, DELETE, OPTIONS)
if ($route === '/mcp' || $route === '/mcp/') {
    require_once ECOM_AI_API . '/mcp.php';
    exit;
}

// OPTIONS preflight for chat CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS' && $route === '/ai/chat') {
    $corsOrigins = Config::get('chat.allowed_origins', ['*']);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowOrigin = in_array('*', $corsOrigins) ? '*' : (in_array($origin, $corsOrigins) ? $origin : '');
    if ($allowOrigin) {
        header('Access-Control-Allow-Origin: ' . $allowOrigin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');
    }
    http_response_code(204);
    exit;
}

// Dispatch the request
$router->dispatch();
