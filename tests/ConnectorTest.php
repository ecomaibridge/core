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
 * WooConnector unit tests (uses real test database).
 */

function runConnectorTests(TestRunner $t): void
{
    $t->suite('WooConnector');

    $db = getDatabase();
    $wooConfig = Config::get('platform_config.woocommerce', []);
    $connector = new WooConnector($db, $wooConfig);

    // Test connection
    $t->assert($connector->testConnection(), 'testConnection() returns true');

    // Test getStatus
    $status = $connector->getStatus();
    $t->assertArrayHasKey('product_count', $status, 'getStatus() includes product_count');
    $t->assertGreaterThan(0, $status['product_count'], 'Store has products');
    $t->assertEqual('woocommerce', $status['platform'], 'getStatus() reports correct platform');

    // Test getProducts
    $products = $connector->getProducts(['limit' => 5]);
    $t->assert(is_array($products), 'getProducts() returns array');
    $t->assertGreaterThan(0, count($products), 'getProducts() returns results');
    $t->assert(count($products) <= 5, 'getProducts() respects limit');

    // Check product structure
    $p = $products[0];
    $t->assertArrayHasKey('ID', $p, 'Product has ID');
    $t->assertArrayHasKey('post_title', $p, 'Product has post_title');
    $t->assertArrayHasKey('meta', $p, 'Product has meta (enriched)');
    $t->assertArrayHasKey('categories', $p, 'Product has categories (enriched)');
    $t->assertArrayHasKey('images', $p, 'Product has images (enriched)');
    $t->assertArrayHasKey('product_type', $p, 'Product has product_type (enriched)');

    // Test meta enrichment
    $t->assert(is_array($p['meta']), 'Product meta is array');
    $t->assertArrayHasKey('_sku', $p['meta'], 'Product meta includes _sku');
    $t->assertArrayHasKey('_price', $p['meta'], 'Product meta includes _price');
    $t->assertArrayHasKey('_stock_status', $p['meta'], 'Product meta includes _stock_status');

    // Test getProductById
    $id = (int)$p['ID'];
    $single = $connector->getProductById($id);
    $t->assertNotNull($single, 'getProductById() returns product for valid ID');
    $t->assertEqual($id, (int)$single['ID'], 'getProductById() returns correct product');

    // Test getProductById with invalid ID
    $missing = $connector->getProductById(999999);
    $t->assertNull($missing, 'getProductById() returns null for invalid ID');

    // Test searchProducts
    $results = $connector->searchProducts('hoodie', 10);
    $t->assert(is_array($results), 'searchProducts() returns array');
    $t->assertGreaterThan(0, count($results), 'searchProducts("hoodie") finds results');

    // Verify search relevance - titles should contain search term
    $firstTitle = strtolower($results[0]['post_title']);
    $t->assertContains('hoodie', $firstTitle, 'Search results are relevant');

    // Test getProductsByIds
    $ids = array_map(function ($p) { return (int)$p['ID']; }, array_slice($products, 0, 3));
    $batch = $connector->getProductsByIds($ids);
    $t->assertEqual(count($ids), count($batch), 'getProductsByIds() returns correct count');

    // Test getProductsByIds with empty array
    $empty = $connector->getProductsByIds([]);
    $t->assertEmpty($empty, 'getProductsByIds([]) returns empty array');

    // Test getCategories
    $categories = $connector->getCategories();
    $t->assert(is_array($categories), 'getCategories() returns array');
    $t->assertGreaterThan(0, count($categories), 'getCategories() returns results');

    // Check category tree structure
    $cat = $categories[0];
    $t->assertArrayHasKey('id', $cat, 'Category has id');
    $t->assertArrayHasKey('name', $cat, 'Category has name');
    $t->assertArrayHasKey('slug', $cat, 'Category has slug');
    $t->assertArrayHasKey('count', $cat, 'Category has count');

    // Check for nested children (Clothing should have children)
    $clothing = null;
    foreach ($categories as $c) {
        if ($c['slug'] === 'clothing') $clothing = $c;
    }
    if ($clothing) {
        $t->assert(isset($clothing['children']), 'Clothing category has children');
        $t->assertGreaterThan(0, count($clothing['children']), 'Clothing has subcategories');
    }

    // Test category filter
    $filtered = $connector->getProducts(['category' => 'hoodies', 'limit' => 50]);
    $t->assertGreaterThan(0, count($filtered), 'getProducts() with category filter returns results');
}
