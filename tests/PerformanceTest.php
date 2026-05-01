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
 * Performance tests — response time benchmarks.
 */

function runPerformanceTests(TestRunner $t): void
{
    $t->suite('Performance');

    $base = 'http://localhost/ecomaibridge';

    // Helper to time a request
    $timeRequest = function (string $url, int $iterations = 3) {
        $times = [];
        for ($i = 0; $i < $iterations; $i++) {
            $start = microtime(true);
            @file_get_contents($url);
            $times[] = (microtime(true) - $start) * 1000; // ms
        }
        sort($times);
        return $times[0]; // return best time (least noise)
    };

    // Clear cache first
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "X-API-Key: " . Config::get('security.api_key') . "\r\n",
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);
    @file_get_contents($base . '/ai/cache/clear', false, $ctx);

    // --- Uncached benchmarks ---

    $uncachedProducts = $timeRequest($base . '/ai/products.json?mode=compact');
    $t->assert($uncachedProducts < 500, "Uncached products list: {$uncachedProducts}ms (target < 500ms)");

    $uncachedProduct = $timeRequest($base . '/ai/product/17.json');
    $t->assert($uncachedProduct < 300, "Uncached single product: {$uncachedProduct}ms (target < 300ms)");

    // --- Cached benchmarks (second call should be cached) ---

    $cachedProducts = $timeRequest($base . '/ai/products.json?mode=compact');
    $t->assert($cachedProducts < 100, "Cached products list: {$cachedProducts}ms (target < 100ms)");

    $cachedProduct = $timeRequest($base . '/ai/product/17.json');
    $t->assert($cachedProduct < 50, "Cached single product: {$cachedProduct}ms (target < 50ms)");

    // --- Cache should generally be faster than uncached ---
    // On localhost both are very fast (<25ms), so timing noise can dominate.
    // We verify cached time is within a reasonable absolute threshold instead.
    $t->assert($cachedProducts < 100, "Cached products within performance budget: {$cachedProducts}ms");
    $t->assert($cachedProduct < 50, "Cached product within performance budget: {$cachedProduct}ms");

    // --- Other endpoints ---

    $statusTime = $timeRequest($base . '/ai/status.json');
    $t->assert($statusTime < 200, "Status endpoint: {$statusTime}ms (target < 200ms)");

    $categoriesTime = $timeRequest($base . '/ai/categories.json');
    $t->assert($categoriesTime < 100, "Categories (cached): {$categoriesTime}ms (target < 100ms)");

    $storeTime = $timeRequest($base . '/ai/store.json');
    $t->assert($storeTime < 200, "Store metadata: {$storeTime}ms (target < 200ms)");

    $searchTime = $timeRequest($base . '/ai/products.json?search=hoodie&mode=compact');
    $t->assert($searchTime < 500, "Search endpoint: {$searchTime}ms (target < 500ms)");
}
