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
 * EcomAIBridge - MCP Streamable HTTP Transport Endpoint
 *
 * Implements the Model Context Protocol over HTTP so that
 * AI clients (Claude Desktop, etc.) can connect to this store
 * remotely via a URL.
 *
 * Claude Desktop config:
 *   { "mcpServers": { "store": { "url": "https://example.com/ecomaibridge/mcp" } } }
 *
 * Spec: https://modelcontextprotocol.io/specification/2025-03-26/basic/transports
 */

// =========================================================================
// CORS — allow any origin for MCP (AI clients may come from anywhere)
// =========================================================================
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Methods: POST, GET, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Session-Id');
header('Access-Control-Expose-Headers: Mcp-Session-Id');
header('Access-Control-Max-Age: 86400');

// OPTIONS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// =========================================================================
// Session management (simple file-based)
// =========================================================================
$sessionDir = ECOM_AI_CACHE . '/mcp_sessions/';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0755, true);
}

/**
 * Generate a new MCP session ID.
 */
function mcpNewSession(): string
{
    return bin2hex(random_bytes(16));
}

/**
 * Validate a session ID exists and is active.
 */
function mcpValidateSession(string $sessionId): bool
{
    global $sessionDir;
    $file = $sessionDir . $sessionId . '.json';
    if (!file_exists($file)) {
        return false;
    }
    // Touch to update last-access time
    @touch($file);
    return true;
}

/**
 * Create a session file.
 */
function mcpCreateSession(string $sessionId): void
{
    global $sessionDir;
    $file = $sessionDir . $sessionId . '.json';
    @file_put_contents($file, json_encode([
        'created' => time(),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    ]), LOCK_EX);
}

/**
 * Delete a session.
 */
function mcpDeleteSession(string $sessionId): void
{
    global $sessionDir;
    $file = $sessionDir . $sessionId . '.json';
    if (file_exists($file)) {
        @unlink($file);
    }
}

/**
 * Clean up expired sessions (older than 1 hour).
 */
function mcpCleanupSessions(): void
{
    global $sessionDir;
    $files = glob($sessionDir . '*.json');
    $expire = time() - 3600;
    foreach ($files as $f) {
        if (filemtime($f) < $expire) {
            @unlink($f);
        }
    }
}

// Periodically clean up (1 in 20 chance per request)
if (mt_rand(1, 20) === 1) {
    mcpCleanupSessions();
}

// =========================================================================
// JSON-RPC helpers
// =========================================================================

/**
 * Send a single JSON-RPC response.
 */
function mcpJsonResponse($id, array $result, ?string $sessionId = null): void
{
    header('Content-Type: application/json');
    if ($sessionId) {
        header('Mcp-Session-Id: ' . $sessionId);
    }

    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => $result,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send a JSON-RPC error response.
 */
function mcpJsonError($id, int $code, string $message, ?string $sessionId = null): void
{
    // Map JSON-RPC error codes to HTTP status
    $httpStatus = 200; // JSON-RPC errors still use 200 per spec
    if ($code === -32700 || $code === -32600) {
        $httpStatus = 400;
    }

    if (!headers_sent()) {
        http_response_code($httpStatus);
        header('Content-Type: application/json');
        if ($sessionId) {
            header('Mcp-Session-Id: ' . $sessionId);
        }
    }

    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'error' => ['code' => $code, 'message' => $message],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// Handle DELETE — session termination
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $sessionId = $_SERVER['HTTP_MCP_SESSION_ID'] ?? '';
    if ($sessionId) {
        mcpDeleteSession($sessionId);
    }
    http_response_code(200);
    exit;
}

// =========================================================================
// Handle GET — SSE stream (not implemented, return 405)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Server-initiated messages via SSE are optional
    // We don't need them for our use case (request-response only)
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'SSE stream not supported. Use POST for requests.']);
    exit;
}

// =========================================================================
// Handle POST — main MCP request handler
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Parse the JSON-RPC request
$body = file_get_contents('php://input');

// mod_security workaround: some hosts block application/json POST bodies
// If body is empty but we have form data, try to reconstruct from POST
if (empty($body) && !empty($_POST)) {
    // Check if the JSON was sent as a form field
    if (isset($_POST['jsonrpc'])) {
        $body = json_encode($_POST);
    } elseif (isset($_POST['data'])) {
        $body = $_POST['data'];
    }
}

// Log MCP requests for debugging
if (Config::get('debug.enabled', false)) {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? 'unknown';
    $bodyLen = strlen($body ?: '');
    logError("MCP request: method={$_SERVER['REQUEST_METHOD']}, ct={$contentType}, bodyLen={$bodyLen}, body=" . mb_substr($body ?: '(empty)', 0, 200));
}

$request = json_decode($body, true);

if ($request === null) {
    mcpJsonError(null, -32700, 'Parse error: invalid JSON. Body length: ' . strlen($body ?: '') . ', Content-Type: ' . ($_SERVER['CONTENT_TYPE'] ?? 'not set'));
}

// Validate JSON-RPC 2.0
if (($request['jsonrpc'] ?? '') !== '2.0') {
    mcpJsonError($request['id'] ?? null, -32600, 'Invalid JSON-RPC: missing jsonrpc 2.0');
}

$method = $request['method'] ?? '';
$params = $request['params'] ?? [];
$id = $request['id'] ?? null;

// Session ID from header
$sessionId = $_SERVER['HTTP_MCP_SESSION_ID'] ?? '';

// -------------------------------------------------------------------------
// Route: initialize (no session required)
// -------------------------------------------------------------------------
if ($method === 'initialize') {
    $newSessionId = mcpNewSession();
    mcpCreateSession($newSessionId);

    $storeName = Config::get('store.name', 'Store');

    mcpJsonResponse($id, [
        'protocolVersion' => '2024-11-05',
        'capabilities' => [
            'tools' => new \stdClass(),
        ],
        'serverInfo' => [
            'name' => 'ecomaibridge-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $storeName)),
            'version' => defined('ECOM_AI_BRIDGE_VERSION') ? ECOM_AI_BRIDGE_VERSION : '1.0.0',
        ],
    ], $newSessionId);
}

// -------------------------------------------------------------------------
// All other methods require a valid session
// -------------------------------------------------------------------------
if ($method !== 'initialize') {
    // Notifications (no id) — accept silently
    if ($id === null) {
        http_response_code(202);
        if ($sessionId) {
            header('Mcp-Session-Id: ' . $sessionId);
        }
        exit;
    }

    // Validate session for non-initialize requests
    if (!empty($sessionId) && !mcpValidateSession($sessionId)) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Session expired or invalid. Send a new initialize request.']);
        exit;
    }
}

// -------------------------------------------------------------------------
// Route: tools/list
// -------------------------------------------------------------------------
if ($method === 'tools/list') {
    mcpJsonResponse($id, [
        'tools' => McpTools::getDefinitions(),
    ], $sessionId);
}

// -------------------------------------------------------------------------
// Route: tools/call
// -------------------------------------------------------------------------
if ($method === 'tools/call') {
    $toolName = $params['name'] ?? '';
    $toolArgs = $params['arguments'] ?? [];

    $result = McpTools::call($toolName, $toolArgs);
    mcpJsonResponse($id, $result, $sessionId);
}

// -------------------------------------------------------------------------
// Route: ping
// -------------------------------------------------------------------------
if ($method === 'ping') {
    mcpJsonResponse($id, new \stdClass(), $sessionId);
}

// -------------------------------------------------------------------------
// Unknown method
// -------------------------------------------------------------------------
mcpJsonError($id, -32601, "Method not found: {$method}", $sessionId);
