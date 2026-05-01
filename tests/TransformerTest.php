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
 * ProductTransformer unit tests.
 */

function runTransformerTests(TestRunner $t): void
{
    $t->suite('ProductTransformer');

    $transformer = new ProductTransformer();

    // Build a raw product fixture
    $raw = [
        'ID' => 42,
        'post_title' => 'Test Product',
        'post_content' => '<p><strong>Bold</strong> description with <em>HTML</em> tags.</p>',
        'post_excerpt' => '<p>Short desc</p>',
        'post_name' => 'test-product',
        'post_status' => 'publish',
        'post_date' => '2026-01-15 10:30:00',
        'post_modified' => '2026-02-20 14:00:00',
        'product_type' => 'simple',
        'meta' => [
            '_price' => '29.99',
            '_regular_price' => '39.99',
            '_sale_price' => '29.99',
            '_sku' => 'TEST-001',
            '_stock_status' => 'instock',
            '_stock' => '50',
            '_manage_stock' => 'yes',
            '_weight' => '1.5',
            '_length' => '10',
            '_width' => '5',
            '_height' => '3',
            '_wc_average_rating' => '4.5',
            '_wc_review_count' => '12',
        ],
        'categories' => [
            ['id' => 1, 'name' => 'Electronics', 'slug' => 'electronics'],
        ],
        'images' => [
            'http://example.com/img1.jpg',
            'http://example.com/img2.jpg',
        ],
    ];

    // === Full mode ===
    $full = $transformer->transform($raw, 'full');

    $t->assertEqual(42, $full['id'], 'Full: id is correct');
    $t->assertEqual('Test Product', $full['title'], 'Full: title is correct');
    $t->assertNotContains('<', $full['description'], 'Full: HTML stripped from description');
    $t->assertContains('Bold', $full['description'], 'Full: text preserved after HTML strip');
    $t->assertNotContains('<', $full['short_description'], 'Full: HTML stripped from short_description');
    $t->assertEqual('test-product', $full['slug'], 'Full: slug is correct');
    $t->assertEqual('simple', $full['type'], 'Full: type is correct');
    $t->assertEqual('TEST-001', $full['sku'], 'Full: sku is correct');
    $t->assertEqual(29.99, $full['price'], 'Full: price formatted correctly');
    $t->assertEqual(39.99, $full['regular_price'], 'Full: regular_price formatted');
    $t->assertEqual(29.99, $full['sale_price'], 'Full: sale_price formatted');
    $t->assert($full['on_sale'] === true, 'Full: on_sale is true when sale_price set');
    $t->assertEqual('USD', $full['currency'], 'Full: currency is correct');
    $t->assertEqual('in_stock', $full['availability'], 'Full: availability mapped from instock');
    $t->assertEqual(50, $full['stock_quantity'], 'Full: stock_quantity when manage_stock=yes');
    $t->assertEqual(2, count($full['images']), 'Full: images count correct');
    $t->assertEqual(1, count($full['categories']), 'Full: categories count correct');
    $t->assertEqual(1.5, $full['weight'], 'Full: weight formatted');
    $t->assertNotNull($full['dimensions'], 'Full: dimensions present');
    $t->assertEqual(10.0, $full['dimensions']['length'], 'Full: dimension length');
    $t->assertNotNull($full['rating'], 'Full: rating present');
    $t->assertEqual(4.5, $full['rating']['average'], 'Full: rating average');
    $t->assertEqual(12, $full['rating']['count'], 'Full: rating count');
    $t->assertContains('2026-01-15', $full['date_created'], 'Full: date_created formatted');
    $t->assertContains('product/test-product', $full['url'], 'Full: url built from slug');

    // === Summary mode ===
    $summary = $transformer->transform($raw, 'summary');

    $t->assertEqual(42, $summary['id'], 'Summary: id present');
    $t->assertEqual('Test Product', $summary['title'], 'Summary: title present');
    $t->assertEqual(29.99, $summary['price'], 'Summary: price present');
    $t->assertEqual('in_stock', $summary['availability'], 'Summary: availability present');
    $t->assertEqual('TEST-001', $summary['sku'], 'Summary: sku present');
    $t->assertArrayHasKey('url', $summary, 'Summary: url present');
    $t->assertArrayHasKey('image', $summary, 'Summary: image (single) present');
    $t->assert(!isset($summary['description']), 'Summary: no full description');
    $t->assert(!isset($summary['dimensions']), 'Summary: no dimensions');

    // === Compact mode ===
    $compact = $transformer->transform($raw, 'compact');

    $t->assertEqual(42, $compact['id'], 'Compact: id present');
    $t->assertEqual('Test Product', $compact['title'], 'Compact: title present');
    $t->assertEqual(29.99, $compact['price'], 'Compact: price present');
    $t->assertEqual('in_stock', $compact['availability'], 'Compact: availability present');
    $t->assertEqual(4, count($compact), 'Compact: only 4 fields (id, title, price, availability)');

    // === Batch transform ===
    $batch = $transformer->transformBatch([$raw, $raw], 'compact');
    $t->assertEqual(2, count($batch), 'transformBatch() returns correct count');

    // === Edge cases ===

    // Missing price
    $noPriceMeta = $raw;
    $noPriceMeta['meta'] = ['_stock_status' => 'outofstock', '_sku' => 'X'];
    $noPrice = $transformer->transform($noPriceMeta, 'compact');
    $t->assertNull($noPrice['price'], 'Compact: null price when no price meta');
    $t->assertEqual('out_of_stock', $noPrice['availability'], 'Availability: outofstock maps to out_of_stock');

    // Backorder
    $backorderMeta = $raw;
    $backorderMeta['meta']['_stock_status'] = 'onbackorder';
    $backorder = $transformer->transform($backorderMeta, 'compact');
    $t->assertEqual('preorder', $backorder['availability'], 'Availability: onbackorder maps to preorder');

    // No manage_stock
    $noManage = $raw;
    $noManage['meta']['_manage_stock'] = 'no';
    $noManageResult = $transformer->transform($noManage, 'full');
    $t->assert(!isset($noManageResult['stock_quantity']), 'Full: no stock_quantity when manage_stock=no');

    // Empty description
    $emptyDesc = $raw;
    $emptyDesc['post_content'] = '';
    $emptyDescResult = $transformer->transform($emptyDesc, 'full');
    $t->assert(!isset($emptyDescResult['description']) || $emptyDescResult['description'] === '', 'Full: handles empty description');
}
