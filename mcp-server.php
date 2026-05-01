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
<?php
/**
 * EcomAIBridge - MCP Server (stdio transport)
 *
 * Model Context Protocol server for local use with Claude Desktop.
 * Communicates via stdin/stdout using JSON-RPC 2.0.
 *
 * Usage:
 *   php mcp-server.php
 *
 * Claude Desktop config (for LOCAL use only):
 *   {
 *     "mcpServers": {
 *       "ecomaibridge": {
 *         "command": "php",
 *         "args": ["/path/to/ecomaibridge/mcp-server.php"]
 *       }
 *     }
 *   }
 *
 * For REMOTE stores, use the HTTP transport instead:
 *   {
 *     "mcpServers": {
 *       "store": {
 *         "url": "https://example.com/ecomaibridge/mcp"
 *       }
 *     }
 *   }
 */

// =========================================================================
// Preamble — set up CLI environment
// =========================================================================

define('ECOM_AI_ENTRY', true);

ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');

if (function_exists('ob_implicit_flush')) {
    ob_implicit_flush(true);
}
while (ob_get_level()) {
    ob_end_clean();
}

function mcpLog(string $msg): void
{
    fwrite(STDERR, '[MCP ' . date('H:i:s') . '] ' . $msg . "\n");
}

// Load bootstrap (capture any stray output)
ob_start();
require_once __DIR__ . '/src/core/bootstrap.php';
ob_end_clean();

// Override exception handler for CLI safety
set_exception_handler(function ($exception) {
    mcpLog('Uncaught exception: ' . $exception->getMessage());
});

// =========================================================================
// JSON-RPC helpers
// =========================================================================

function mcpRespond($id, $result): void
{
    $response = json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => $result,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    fwrite(STDOUT, $response . "\n");
    fflush(STDOUT);
}

function mcpError($id, int $code, string $message): void
{
    $response = json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'error' => ['code' => $code, 'message' => $message],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    fwrite(STDOUT, $response . "\n");
    fflush(STDOUT);
}

// =========================================================================
// Main Loop
// =========================================================================

mcpLog('Server starting (' . Config::get('store.name', 'Unknown Store') . ')');

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') continue;

    $request = json_decode($line, true);
    if ($request === null) {
        mcpError(null, -32700, 'Parse error: invalid JSON');
        continue;
    }

    if (($request['jsonrpc'] ?? '') !== '2.0') {
        mcpError($request['id'] ?? null, -32600, 'Invalid JSON-RPC: missing jsonrpc 2.0');
        continue;
    }

    $method = $request['method'] ?? '';
    $params = $request['params'] ?? [];
    $id = $request['id'] ?? null;

    mcpLog("→ {$method}" . ($id !== null ? " (id: {$id})" : ' (notification)'));

    // Notifications — no response
    if ($id === null) continue;

    try {
        switch ($method) {
            case 'initialize':
                $storeName = Config::get('store.name', 'Store');
                mcpRespond($id, [
                    'protocolVersion' => '2024-11-05',
                    'capabilities' => ['tools' => new \stdClass()],
                    'serverInfo' => [
                        'name' => 'ecomaibridge',
                        'version' => defined('ECOM_AI_BRIDGE_VERSION') ? ECOM_AI_BRIDGE_VERSION : '1.0.0',
                    ],
                ]);
                break;

            case 'tools/list':
                mcpRespond($id, ['tools' => McpTools::getDefinitions()]);
                break;

            case 'tools/call':
                $toolName = $params['name'] ?? '';
                $toolArgs = $params['arguments'] ?? [];
                mcpRespond($id, McpTools::call($toolName, $toolArgs));
                break;

            case 'ping':
                mcpRespond($id, new \stdClass());
                break;

            default:
                mcpError($id, -32601, "Method not found: {$method}");
        }
    } catch (\Exception $e) {
        mcpLog('Handler error: ' . $e->getMessage());
        mcpError($id, -32603, 'Internal error: ' . $e->getMessage());
    }
}

mcpLog('Server shutting down (stdin closed)');
