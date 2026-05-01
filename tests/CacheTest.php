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
 * FileCache unit tests.
 */

function runCacheTests(TestRunner $t): void
{
    $t->suite('FileCache');

    $cache = new FileCache();

    // Clear any existing cache first
    $cache->clear();

    // Test set and get
    $data = ['name' => 'Test Product', 'price' => 29.99];
    $result = $cache->set('test_item', $data, 'product');
    $t->assert($result === true, 'set() returns true on success');

    $retrieved = $cache->get('test_item');
    $t->assertNotNull($retrieved, 'get() returns data for valid key');
    $t->assertEqual('Test Product', $retrieved['name'], 'get() returns correct data');
    $t->assertEqual(29.99, $retrieved['price'], 'get() preserves numeric values');

    // Test cache miss
    $missing = $cache->get('nonexistent_key');
    $t->assertNull($missing, 'get() returns null for missing key');

    // Test delete
    $cache->set('delete_me', ['x' => 1]);
    $cache->delete('delete_me');
    $t->assertNull($cache->get('delete_me'), 'delete() removes the cache entry');

    // Test delete nonexistent key (should not error)
    $result = $cache->delete('never_existed');
    $t->assert($result === true, 'delete() returns true for nonexistent key');

    // Test TTL expiration
    $cache->set('expire_soon', ['temp' => true], null, 1); // 1 second TTL
    $t->assertNotNull($cache->get('expire_soon'), 'Entry exists immediately after set');
    sleep(2);
    $t->assertNull($cache->get('expire_soon'), 'Entry expired after TTL');

    // Test clear
    $cache->set('item1', ['a' => 1]);
    $cache->set('item2', ['b' => 2]);
    $cache->set('item3', ['c' => 3]);
    $count = $cache->clear();
    $t->assertGreaterThan(0, $count, 'clear() returns count of deleted files');
    $t->assertNull($cache->get('item1'), 'clear() removes all entries');
    $t->assertNull($cache->get('item2'), 'clear() removes all entries (2)');

    // Test getStats
    $cache->clear();
    $cache->set('stat_test_1', ['data' => 'value1']);
    $cache->set('stat_test_2', ['data' => 'value2']);
    $stats = $cache->getStats();

    $t->assert($stats['enabled'] === true, 'Stats: enabled is true');
    $t->assertEqual(2, $stats['entries'], 'Stats: entries count is correct');
    $t->assertEqual(0, $stats['expired'], 'Stats: no expired entries');
    $t->assertEqual(2, $stats['active'], 'Stats: active count is correct');
    $t->assertGreaterThan(0, $stats['total_size_bytes'], 'Stats: size > 0');
    $t->assert($stats['writable'] === true, 'Stats: cache directory is writable');

    // Test overwrite
    $cache->set('overwrite_test', ['version' => 1]);
    $cache->set('overwrite_test', ['version' => 2]);
    $ow = $cache->get('overwrite_test');
    $t->assertEqual(2, $ow['version'], 'set() overwrites existing key');

    // Cleanup
    $cache->clear();
}
