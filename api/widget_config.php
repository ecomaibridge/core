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
 * EcomAIBridge - Widget Configuration Endpoint
 *
 * GET /ai/widget-config.json
 * Returns configuration for the embeddable chat widget.
 * This allows the widget to auto-configure from the bridge
 * with zero client-side setup.
 */

$chatConfig = Config::get('chat', []);
$storeConfig = Config::get('store', []);
$widgetConfig = Config::get('widget', []);

$data = [
    'enabled' => !empty($chatConfig['enabled']) && !empty($chatConfig['api_key']),
    'title' => !empty($widgetConfig['title']) ? $widgetConfig['title'] : ($storeConfig['name'] ?? 'Shopping Assistant'),
    'theme' => !empty($widgetConfig['theme']) ? $widgetConfig['theme'] : '#2563eb',
    'position' => !empty($widgetConfig['position']) ? $widgetConfig['position'] : 'right',
    'welcome' => !empty($widgetConfig['welcome']) ? $widgetConfig['welcome'] : '',
    'placeholder' => !empty($widgetConfig['placeholder']) ? $widgetConfig['placeholder'] : '',
];

// CORS — widget loads from store domain
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
$corsOrigins = Config::get('chat.allowed_origins', ['*']);
$allowOrigin = in_array('*', $corsOrigins) ? '*' : (in_array($origin, $corsOrigins) ? $origin : '');
if ($allowOrigin) {
    header('Access-Control-Allow-Origin: ' . $allowOrigin);
}

// Cache for 5 minutes (config doesn't change often)
header('Cache-Control: public, max-age=300');

$meta = [
    'endpoint' => '/ai/widget-config.json',
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
];

sendResponse($data, $meta);
