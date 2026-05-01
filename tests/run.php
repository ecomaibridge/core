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
 * EcomAIBridge - Test Runner Entry Point
 *
 * Usage: php tests/run.php [suite]
 *
 * Suites: config, connector, transformer, cache, action, integration, security, performance, all (default)
 */

// Bootstrap the application
define('ECOM_AI_ENTRY', true);
require_once __DIR__ . '/../src/core/bootstrap.php';

// Load the test framework
require_once __DIR__ . '/TestRunner.php';

// Load all test files
require_once __DIR__ . '/ConfigTest.php';
require_once __DIR__ . '/ConnectorTest.php';
require_once __DIR__ . '/TransformerTest.php';
require_once __DIR__ . '/CacheTest.php';
require_once __DIR__ . '/ActionTest.php';
require_once __DIR__ . '/IntegrationTest.php';
require_once __DIR__ . '/SecurityTest.php';
require_once __DIR__ . '/PerformanceTest.php';

// Determine which suites to run
$suite = $argv[1] ?? 'all';
$t = new TestRunner();

echo "\033[1;35m╔══════════════════════════════════════════╗\033[0m\n";
echo "\033[1;35m║     EcomAIBridge Test Suite               ║\033[0m\n";
echo "\033[1;35m╚══════════════════════════════════════════╝\033[0m\n";
echo "Running: {$suite}\n";

$suites = [
    'config'      => 'runConfigTests',
    'connector'   => 'runConnectorTests',
    'transformer' => 'runTransformerTests',
    'cache'       => 'runCacheTests',
    'action'      => 'runActionTests',
    'integration' => 'runIntegrationTests',
    'security'    => 'runSecurityTests',
    'performance' => 'runPerformanceTests',
];

if ($suite === 'all') {
    // Re-init config with the real config (ConfigTest resets it)
    // Run config tests first since they reset config, then re-init for the rest
    runConfigTests($t);

    // Re-initialize config for remaining tests
    $configFile = ECOM_AI_CONFIG . '/config.php';
    $configData = require $configFile;
    Config::init($configData);

    // Run remaining unit tests
    runConnectorTests($t);
    runTransformerTests($t);
    runCacheTests($t);
    runActionTests($t);

    // Run integration, security, performance tests
    runIntegrationTests($t);
    runSecurityTests($t);
    runPerformanceTests($t);
} elseif (isset($suites[$suite])) {
    if ($suite !== 'config') {
        // Config is already initialized by bootstrap
    }
    $suites[$suite]($t);
} else {
    echo "\033[31mUnknown suite: {$suite}\033[0m\n";
    echo "Available: " . implode(', ', array_keys($suites)) . ", all\n";
    exit(1);
}

exit($t->summary());
