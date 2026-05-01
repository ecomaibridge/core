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
 * Config class unit tests.
 */

function runConfigTests(TestRunner $t): void
{
    $t->suite('Config');

    // Reset before tests
    Config::reset();

    // Test init and get
    Config::init([
        'platform' => 'woocommerce',
        'db' => ['host' => 'localhost', 'name' => 'testdb', 'user' => 'root', 'pass' => ''],
        'mode' => 'read-only',
        'security' => ['api_key' => 'test_key_123'],
        'cache' => ['enabled' => true, 'ttl' => ['products' => 300]],
    ]);

    $t->assertEqual('woocommerce', Config::get('platform'), 'get() returns top-level value');
    $t->assertEqual('localhost', Config::get('db.host'), 'get() returns nested value via dot notation');
    $t->assertEqual('testdb', Config::get('db.name'), 'get() returns db.name');
    $t->assertEqual(300, Config::get('cache.ttl.products'), 'get() returns deeply nested value');

    // Test defaults
    $t->assertEqual('fallback', Config::get('nonexistent.key', 'fallback'), 'get() returns default for missing key');
    $t->assertNull(Config::get('nonexistent.key'), 'get() returns null for missing key without default');

    // Test has
    $t->assert(Config::has('platform'), 'has() returns true for existing key');
    $t->assert(Config::has('db.host'), 'has() returns true for nested key');
    $t->assert(!Config::has('nonexistent'), 'has() returns false for missing key');

    // Test getAll
    $all = Config::getAll();
    $t->assert(is_array($all), 'getAll() returns array');
    $t->assertArrayHasKey('platform', $all, 'getAll() contains platform');

    // Test validation - valid config
    $errors = Config::validate();
    $t->assertEmpty($errors, 'validate() passes for valid config');

    // Test validation - missing required field
    Config::reset();
    Config::init(['platform' => 'woocommerce']);
    $errors = Config::validate();
    $t->assertNotEmpty($errors, 'validate() fails when required fields missing');

    // Test validation - invalid platform
    Config::reset();
    Config::init([
        'platform' => 'invalid_platform',
        'db' => ['host' => 'localhost', 'name' => 'db', 'user' => 'u', 'pass' => ''],
        'mode' => 'read-only',
        'security' => ['api_key' => 'key123'],
    ]);
    $errors = Config::validate();
    $found = false;
    foreach ($errors as $e) {
        if ($e['field'] === 'platform') $found = true;
    }
    $t->assert($found, 'validate() catches invalid platform');

    // Test validation - default API key
    Config::reset();
    Config::init([
        'platform' => 'woocommerce',
        'db' => ['host' => 'localhost', 'name' => 'db', 'user' => 'u', 'pass' => ''],
        'mode' => 'read-only',
        'security' => ['api_key' => 'CHANGE_THIS_TO_SECURE_RANDOM_STRING'],
    ]);
    $errors = Config::validate();
    $found = false;
    foreach ($errors as $e) {
        if ($e['field'] === 'security.api_key') $found = true;
    }
    $t->assert($found, 'validate() catches default API key');

    // Test reset
    Config::reset();
    try {
        Config::get('platform');
        $t->assert(false, 'get() throws after reset');
    } catch (RuntimeException $e) {
        $t->assert(true, 'get() throws RuntimeException after reset');
    }
}
