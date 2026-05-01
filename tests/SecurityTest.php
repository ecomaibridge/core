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
 * Security tests — SQL injection, auth bypass, path traversal, etc.
 */

function runSecurityTests(TestRunner $t): void
{
    $t->suite('Security');

    $base = 'http://localhost/ecomaibridge';
    $apiKey = Config::get('security.api_key');

    $get = function (string $path) use ($base) {
        $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
        $raw = @file_get_contents($base . $path, false, $ctx);
        return $raw ? json_decode($raw, true) : null;
    };

    $post = function (string $path, array $body, ?string $key = null) use ($base) {
        $headers = "Content-Type: application/json\r\n";
        if ($key) $headers .= "X-API-Key: {$key}\r\n";
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $headers,
                'content' => json_encode($body),
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($base . $path, false, $ctx);
        return $raw ? json_decode($raw, true) : null;
    };

    // === SQL Injection attempts ===

    // Via product ID
    $r = $get('/ai/product/1%20OR%201=1.json');
    $t->assert($r === null || $r['success'] === false, 'SQL injection via product ID blocked');

    // Via search
    $r = $get('/ai/products.json?search=\'+OR+1=1+--');
    $t->assert($r['success'] === true, 'SQL injection via search handled safely');
    // Should return 0 results, not all products
    $t->assert($r['meta']['count'] <= 18, 'Search injection does not return unexpected results');

    // Via category
    $r = $get('/ai/products.json?category=\'+OR+1=1+--');
    $t->assert($r !== null, 'SQL injection via category does not crash');

    // === Authentication bypass ===

    // Action without API key
    $r = $post('/ai/action', ['action' => 'get_product', 'input' => ['product_id' => 17]], null);
    $t->assert($r['success'] === false, 'Action without API key is rejected');
    $t->assertEqual('MISSING_API_KEY', $r['error']['code'], 'Missing key returns correct error');

    // Action with wrong API key
    $r = $post('/ai/action', ['action' => 'get_product', 'input' => ['product_id' => 17]], 'wrong');
    $t->assert($r['success'] === false, 'Action with wrong API key is rejected');
    $t->assertEqual('INVALID_API_KEY', $r['error']['code'], 'Invalid key returns correct error');

    // Cache clear without API key
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => '{}',
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($base . '/ai/cache/clear', false, $ctx);
    $r = json_decode($raw, true);
    $t->assert($r['success'] === false, 'Cache clear without API key is rejected');

    // === Action name injection ===
    $r = $post('/ai/action', ['action' => 'get_product; DROP TABLE wp_posts', 'input' => []], $apiKey);
    $t->assert($r['success'] === false, 'Malicious action name rejected');

    $r = $post('/ai/action', ['action' => '../../../etc/passwd', 'input' => []], $apiKey);
    $t->assert($r['success'] === false, 'Path traversal action name rejected');

    // === Protected directories ===
    $ctx403 = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);

    $raw = @file_get_contents($base . '/config/config.php', false, $ctx403);
    $t->assert($raw === false || strpos($raw, 'platform') === false, 'config/config.php not accessible via HTTP');

    $raw = @file_get_contents($base . '/src/core/bootstrap.php', false, $ctx403);
    $t->assert($raw === false || strpos($raw, '<?php') === false, 'src/ directory not accessible via HTTP');

    $raw = @file_get_contents($base . '/logs/error.log', false, $ctx403);
    $t->assert($raw === false || strpos($raw, 'ERROR') === false, 'logs/ directory not accessible via HTTP');

    $raw = @file_get_contents($base . '/tests/run.php', false, $ctx403);
    $t->assert($raw === false || strpos($raw, '<?php') === false, 'tests/ directory not accessible via HTTP');

    // === Response headers ===
    $headers = get_headers($base . '/ai/status.json', true);
    if ($headers) {
        $xContentType = $headers['X-Content-Type-Options'] ?? '';
        $t->assertEqual('nosniff', $xContentType, 'X-Content-Type-Options: nosniff header set');

        $xFrame = $headers['X-Frame-Options'] ?? '';
        $t->assertEqual('DENY', $xFrame, 'X-Frame-Options: DENY header set');

        $referrer = $headers['Referrer-Policy'] ?? '';
        $t->assertEqual('strict-origin-when-cross-origin', $referrer, 'Referrer-Policy header set');

        $csp = $headers['Content-Security-Policy'] ?? '';
        $t->assertContains("default-src 'none'", $csp, 'Content-Security-Policy header set');
    }

    // === Read-only mode enforcement ===
    // Our system is in read-only mode, so only read-only actions should work
    $t->assertEqual('read-only', Config::get('mode'), 'System is in read-only mode');

    // Read-only actions work fine
    $r = $post('/ai/action', ['action' => 'get_product', 'input' => ['product_id' => 17]], $apiKey);
    $t->assert($r['success'] === true, 'Read-only action works in read-only mode');

    // === Invalid JSON body ===
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-API-Key: {$apiKey}\r\n",
            'content' => 'not json at all',
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($base . '/ai/action', false, $ctx);
    $r = json_decode($raw, true);
    $t->assert($r['success'] === false, 'Invalid JSON body rejected');
}
