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
 * EcomAIBridge - Status Endpoint
 *
 * GET /ai/status.json
 * Returns system health and configuration status.
 * Always fresh — no caching on this endpoint.
 */

$startTime = microtime(true);

// Test database connection
$dbStatus = 'ok';
$dbError = null;
$productCount = 0;

try {
    $connector = ConnectorFactory::create();
    $connectorStatus = $connector->getStatus();
    $productCount = $connectorStatus['product_count'] ?? 0;
} catch (Exception $e) {
    $dbStatus = 'error';
    $dbError = Config::get('debug.show_errors', false) ? $e->getMessage() : 'Connection failed';
}

// Cache stats
$cache = new FileCache();
$cacheStats = $cache->getStats();

// Check logs directory
$logsWritable = is_writable(Config::get('logging.path', ECOM_AI_LOGS));

$responseTime = round((microtime(true) - $startTime) * 1000, 2);

$data = [
    'status' => ($dbStatus === 'ok') ? 'ok' : 'degraded',
    'version' => ECOM_AI_BRIDGE_VERSION,
    'platform' => Config::get('platform'),
    'mode' => Config::get('mode'),
    'products_indexed' => $productCount,
    'cache' => $cacheStats,
    'logs_writable' => $logsWritable,
    'database' => $dbStatus,
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    'response_time_ms' => $responseTime,
];

if ($dbError) {
    $data['database_error'] = $dbError;
}

$meta = [
    'endpoint' => '/ai/status.json',
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
];

sendResponse($data, $meta);
