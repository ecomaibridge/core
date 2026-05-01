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
 * Action Engine, Registry, and Action unit tests.
 */

function runActionTests(TestRunner $t): void
{
    $t->suite('ActionRegistry');

    $registry = new ActionRegistry();

    // Test auto-discovery
    $names = $registry->getNames();
    $t->assert(in_array('get_product', $names), 'Registry discovers get_product action');
    $t->assert(in_array('search_products', $names), 'Registry discovers search_products action');

    // Test get
    $action = $registry->get('get_product');
    $t->assert($action instanceof ActionInterface, 'get() returns ActionInterface');
    $t->assertEqual('get_product', $action::getName(), 'Action getName() is correct');

    // Test has
    $t->assert($registry->has('get_product'), 'has() returns true for registered action');
    $t->assert(!$registry->has('nonexistent_action'), 'has() returns false for missing action');

    // Test get missing action throws
    try {
        $registry->get('nonexistent_action');
        $t->assert(false, 'get() should throw for missing action');
    } catch (ActionException $e) {
        $t->assertEqual('ACTION_NOT_FOUND', $e->getErrorCode(), 'Throws ACTION_NOT_FOUND for missing action');
    }

    // Test action definitions (for tools endpoint)
    $defs = $registry->getActionDefinitions();
    $t->assertGreaterThan(0, count($defs), 'getActionDefinitions() returns definitions');
    $t->assertArrayHasKey('name', $defs[0], 'Definition has name');
    $t->assertArrayHasKey('description', $defs[0], 'Definition has description');
    $t->assertArrayHasKey('input_schema', $defs[0], 'Definition has input_schema');

    // === GetProductAction ===
    $t->suite('GetProductAction');

    $gp = new GetProductAction();

    $t->assertEqual('get_product', $gp::getName(), 'getName() returns get_product');
    $t->assert($gp::isReadOnly(), 'isReadOnly() returns true');
    $t->assert($gp::requiresAuth(), 'requiresAuth() returns true');

    // Validate valid input
    $errors = $gp->validate(['product_id' => 17]);
    $t->assertEmpty($errors, 'validate() passes for valid input');

    // Validate missing required field
    $errors = $gp->validate([]);
    $t->assertNotEmpty($errors, 'validate() fails for missing product_id');
    $t->assert(isset($errors['product_id']), 'Error on product_id field');

    // Validate invalid type
    $errors = $gp->validate(['product_id' => 'abc']);
    $t->assertNotEmpty($errors, 'validate() fails for non-integer product_id');

    // Validate min constraint
    $errors = $gp->validate(['product_id' => 0]);
    $t->assertNotEmpty($errors, 'validate() fails for product_id < 1');

    // Execute against real DB
    $connector = ConnectorFactory::create();
    $result = $gp->execute(['product_id' => 17], $connector);
    $t->assertArrayHasKey('id', $result, 'execute() returns product with id');
    $t->assertEqual(17, $result['id'], 'execute() returns correct product');
    $t->assertArrayHasKey('title', $result, 'execute() returns title');

    // Execute with invalid ID
    try {
        $gp->execute(['product_id' => 999999], $connector);
        $t->assert(false, 'execute() should throw for invalid ID');
    } catch (NotFoundException $e) {
        $t->assert(true, 'execute() throws NotFoundException for invalid ID');
    }

    // === SearchProductsAction ===
    $t->suite('SearchProductsAction');

    $sp = new SearchProductsAction();

    $t->assertEqual('search_products', $sp::getName(), 'getName() returns search_products');
    $t->assert($sp::isReadOnly(), 'isReadOnly() returns true');

    // Validate valid input
    $errors = $sp->validate(['query' => 'hoodie']);
    $t->assertEmpty($errors, 'validate() passes for valid search query');

    // Validate missing query
    $errors = $sp->validate([]);
    $t->assertNotEmpty($errors, 'validate() fails for missing query');

    // Validate too short query
    $errors = $sp->validate(['query' => 'a']);
    $t->assertNotEmpty($errors, 'validate() fails for query shorter than min_length');

    // Execute search
    $result = $sp->execute(['query' => 'hoodie', 'limit' => 2], $connector);
    $t->assertArrayHasKey('products', $result, 'Search result has products');
    $t->assertArrayHasKey('count', $result, 'Search result has count');
    $t->assertGreaterThan(0, $result['count'], 'Search found results');

    // === ActionEngine ===
    $t->suite('ActionEngine');

    $engine = new ActionEngine($registry, $connector);
    $apiKey = Config::get('security.api_key');

    // Successful execution
    $resp = $engine->execute('get_product', ['product_id' => 17], $apiKey);
    $t->assert($resp['success'] === true, 'Engine: successful execution');
    $t->assertEqual('get_product', $resp['action'], 'Engine: action name in response');
    $t->assertArrayHasKey('result', $resp, 'Engine: result in response');
    $t->assertArrayHasKey('meta', $resp, 'Engine: meta in response');
    $t->assertArrayHasKey('request_id', $resp['meta'], 'Engine: request_id in meta');

    // Missing API key
    $resp = $engine->execute('get_product', ['product_id' => 17], null);
    $t->assert($resp['success'] === false, 'Engine: fails without API key');
    $t->assertEqual('MISSING_API_KEY', $resp['error']['code'], 'Engine: MISSING_API_KEY error code');

    // Invalid API key
    $resp = $engine->execute('get_product', ['product_id' => 17], 'wrong_key');
    $t->assert($resp['success'] === false, 'Engine: fails with wrong API key');
    $t->assertEqual('INVALID_API_KEY', $resp['error']['code'], 'Engine: INVALID_API_KEY error code');

    // Invalid action name format
    $resp = $engine->execute('DROP TABLE;', [], $apiKey);
    $t->assert($resp['success'] === false, 'Engine: rejects malicious action name');
    $t->assertEqual('INVALID_ACTION_NAME', $resp['error']['code'], 'Engine: INVALID_ACTION_NAME code');

    // Action not found
    $resp = $engine->execute('nonexistent_action', [], $apiKey);
    $t->assert($resp['success'] === false, 'Engine: fails for unknown action');
    $t->assertEqual('ACTION_NOT_FOUND', $resp['error']['code'], 'Engine: ACTION_NOT_FOUND code');

    // Validation error
    $resp = $engine->execute('get_product', [], $apiKey);
    $t->assert($resp['success'] === false, 'Engine: fails for validation error');
    $t->assertEqual('VALIDATION_ERROR', $resp['error']['code'], 'Engine: VALIDATION_ERROR code');

    // Product not found via engine
    $resp = $engine->execute('get_product', ['product_id' => 999999], $apiKey);
    $t->assert($resp['success'] === false, 'Engine: fails for nonexistent product');
    $t->assertEqual('NOT_FOUND', $resp['error']['code'], 'Engine: NOT_FOUND code');
}
