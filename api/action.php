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
 * EcomAIBridge - Action Endpoint
 *
 * POST /ai/action
 *
 * Request body (JSON):
 * {
 *   "action": "get_product",
 *   "input": { "product_id": 123 }
 * }
 *
 * API key via X-API-Key header or "api_key" in request body.
 */

// Only POST allowed (router enforces this, but double-check)
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sendErrorResponse(ERR_METHOD_NOT_ALLOWED, 'Action endpoint requires POST method.', 405);
}

// Parse JSON body
$rawBody = file_get_contents('php://input');
$body = json_decode($rawBody, true);

if (!is_array($body)) {
    sendErrorResponse(ERR_VALIDATION, 'Invalid JSON request body.', 400);
}

// Extract action name and input
$actionName = $body['action'] ?? '';
$input = $body['input'] ?? [];

// Extract API key (header takes priority, then body)
$apiKey = $_SERVER['HTTP_X_API_KEY']
    ?? $body['api_key']
    ?? null;

// Build and execute through the action engine
$registry = new ActionRegistry();
$connector = ConnectorFactory::create();
$engine = new ActionEngine($registry, $connector);

$result = $engine->execute($actionName, $input, $apiKey);

// Determine HTTP status from result
$httpStatus = 200;
if (!$result['success']) {
    $code = $result['error']['code'] ?? 'SYSTEM_ERROR';
    $httpStatus = ERROR_HTTP_MAP[$code] ?? 500;
}

// Send response
if (!headers_sent()) {
    http_response_code($httpStatus);
    header('Content-Type: application/json; charset=utf-8');
}

$options = JSON_UNESCAPED_SLASHES;
if (Config::get('api.response.pretty_print', false)) {
    $options |= JSON_PRETTY_PRINT;
}

echo json_encode($result, $options);
exit;
