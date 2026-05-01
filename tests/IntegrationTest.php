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
 * Integration tests — hit real HTTP endpoints end-to-end.
 */

function runIntegrationTests(TestRunner $t): void
{
    $t->suite('Integration: HTTP Endpoints');

    $base = 'http://localhost/ecomaibridge';
    $apiKey = Config::get('security.api_key');

    // Helper to fetch JSON
    $get = function (string $path) use ($base) {
        $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
        $raw = file_get_contents($base . $path, false, $ctx);
        return json_decode($raw, true);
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
        $raw = file_get_contents($base . $path, false, $ctx);
        return json_decode($raw, true);
    };

    // --- GET /ai/status.json ---
    $r = $get('/ai/status.json');
    $t->assert($r['success'] === true, 'GET /ai/status.json succeeds');
    $t->assertEqual('ok', $r['data']['status'], 'Status is ok');
    $t->assertGreaterThan(0, $r['data']['products_indexed'], 'Products indexed > 0');

    // --- GET /ai/products.json ---
    $r = $get('/ai/products.json?mode=compact&limit=3');
    $t->assert($r['success'] === true, 'GET /ai/products.json succeeds');
    $t->assertEqual(3, $r['meta']['count'], 'Products list respects limit');
    $t->assertArrayHasKey('id', $r['data'][0], 'Product has id');
    $t->assertArrayHasKey('title', $r['data'][0], 'Product has title');

    // --- GET /ai/products.json?search= ---
    $r = $get('/ai/products.json?search=hoodie&mode=compact');
    $t->assert($r['success'] === true, 'Search endpoint succeeds');
    $t->assertGreaterThan(0, $r['meta']['count'], 'Search returns results');
    $t->assertEqual('hoodie', $r['meta']['search_query'], 'Search query in meta');

    // --- GET /ai/products.json?category= ---
    $r = $get('/ai/products.json?category=hoodies&mode=compact');
    $t->assert($r['success'] === true, 'Category filter succeeds');
    $t->assertGreaterThan(0, $r['meta']['count'], 'Category filter returns results');

    // --- GET /ai/product/{id}.json ---
    $r = $get('/ai/product/17.json');
    $t->assert($r['success'] === true, 'GET /ai/product/17.json succeeds');
    $t->assertEqual(17, $r['data']['id'], 'Correct product returned');
    $t->assertArrayHasKey('title', $r['data'], 'Product has title');
    $t->assertArrayHasKey('description', $r['data'], 'Full mode has description');

    // --- GET /ai/product/{id}.json (404) ---
    $r = $get('/ai/product/999999.json');
    $t->assert($r['success'] === false, 'GET nonexistent product returns error');
    $t->assertEqual('NOT_FOUND', $r['error']['code'], '404 returns NOT_FOUND code');

    // --- GET /ai/categories.json ---
    $r = $get('/ai/categories.json');
    $t->assert($r['success'] === true, 'GET /ai/categories.json succeeds');
    $t->assertGreaterThan(0, $r['meta']['count'], 'Categories returned');

    // --- GET /ai/store.json ---
    $r = $get('/ai/store.json');
    $t->assert($r['success'] === true, 'GET /ai/store.json succeeds');
    $t->assertArrayHasKey('name', $r['data'], 'Store has name');
    $t->assertArrayHasKey('capabilities', $r['data'], 'Store has capabilities');
    $t->assertArrayHasKey('endpoints', $r['data'], 'Store has endpoints list');

    // --- GET /ai/tools.json ---
    $r = $get('/ai/tools.json');
    $t->assert($r['success'] === true, 'GET /ai/tools.json succeeds');
    $t->assertGreaterThan(0, $r['meta']['count'], 'Tools returned');
    $t->assertArrayHasKey('name', $r['data'][0], 'Tool has name');
    $t->assertArrayHasKey('input_schema', $r['data'][0], 'Tool has input_schema');

    // --- GET /ai/products/batch.json ---
    $r = $get('/ai/products/batch.json?ids=15,16,17&mode=compact');
    $t->assert($r['success'] === true, 'Batch endpoint succeeds');
    $t->assertEqual(3, $r['meta']['found'], 'Batch returns 3 products');

    // Batch with missing IDs
    $r = $get('/ai/products/batch.json?ids=15,999999&mode=compact');
    $t->assert($r['success'] === true, 'Batch with missing ID still succeeds');
    $t->assertEqual(1, $r['meta']['found'], 'Batch found 1 of 2');
    $t->assert(in_array(999999, $r['meta']['missing_ids']), 'Missing ID reported in meta');

    // --- GET /ai/cache.json ---
    $r = $get('/ai/cache.json');
    $t->assert($r['success'] === true, 'GET /ai/cache.json succeeds');
    $t->assertArrayHasKey('entries', $r['data'], 'Cache stats have entries');

    // --- POST /ai/action ---
    $r = $post('/ai/action', [
        'action' => 'get_product',
        'input' => ['product_id' => 17],
    ], $apiKey);
    $t->assert($r['success'] === true, 'POST /ai/action get_product succeeds');
    $t->assertEqual(17, $r['result']['id'], 'Action returns correct product');

    $r = $post('/ai/action', [
        'action' => 'search_products',
        'input' => ['query' => 'shirt', 'limit' => 2],
    ], $apiKey);
    $t->assert($r['success'] === true, 'POST /ai/action search_products succeeds');
    $t->assertGreaterThan(0, $r['result']['count'], 'Search action returns results');

    // --- GET /.well-known/ai-bridge.json ---
    $r = $get('/.well-known/ai-bridge.json');
    $t->assert($r['success'] === true, 'GET /.well-known/ai-bridge.json succeeds');
    $t->assertEqual('1.0', $r['data']['schema_version'], 'Discovery: schema_version is 1.0');
    $t->assertArrayHasKey('bridge', $r['data'], 'Discovery: has bridge info');
    $t->assertArrayHasKey('store', $r['data'], 'Discovery: has store info');
    $t->assertArrayHasKey('capabilities', $r['data'], 'Discovery: has capabilities');
    $t->assertArrayHasKey('endpoints', $r['data'], 'Discovery: has endpoints');
    $t->assertArrayHasKey('authentication', $r['data'], 'Discovery: has authentication');
    $t->assert($r['data']['capabilities']['read'] === true, 'Discovery: read capability is true');
    $t->assert(in_array('get_product', $r['data']['capabilities']['actions']), 'Discovery: lists get_product action');

    // --- 404 endpoint ---
    $r = $get('/ai/nonexistent.json');
    $t->assert($r['success'] === false, '404 for unknown endpoint');
    $t->assertEqual('NOT_FOUND', $r['error']['code'], '404 error code correct');
}
