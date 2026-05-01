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
 * EcomAIBridge - Lightweight Test Runner
 *
 * Zero-dependency test framework. Run: php tests/TestRunner.php
 */

class TestRunner
{
    private $passed = 0;
    private $failed = 0;
    private $errors = [];
    private $currentSuite = '';

    public function suite(string $name): void
    {
        $this->currentSuite = $name;
        echo "\n\033[1;36m=== {$name} ===\033[0m\n";
    }

    public function assert(bool $condition, string $description): void
    {
        if ($condition) {
            $this->passed++;
            echo "  \033[32m✓\033[0m {$description}\n";
        } else {
            $this->failed++;
            $this->errors[] = "[{$this->currentSuite}] {$description}";
            echo "  \033[31m✗\033[0m {$description}\n";
        }
    }

    public function assertEqual($expected, $actual, string $description): void
    {
        $match = $expected === $actual;
        if (!$match) {
            $description .= " (expected: " . var_export($expected, true) . ", got: " . var_export($actual, true) . ")";
        }
        $this->assert($match, $description);
    }

    public function assertNotNull($value, string $description): void
    {
        $this->assert($value !== null, $description);
    }

    public function assertNull($value, string $description): void
    {
        $this->assert($value === null, $description);
    }

    public function assertCount(int $expected, $array, string $description): void
    {
        $this->assert(is_array($array) && count($array) === $expected, $description);
    }

    public function assertGreaterThan(int $min, $value, string $description): void
    {
        $this->assert($value > $min, $description . " (got: {$value})");
    }

    public function assertArrayHasKey(string $key, array $array, string $description): void
    {
        $this->assert(array_key_exists($key, $array), $description);
    }

    public function assertContains(string $needle, string $haystack, string $description): void
    {
        $this->assert(strpos($haystack, $needle) !== false, $description);
    }

    public function assertNotContains(string $needle, string $haystack, string $description): void
    {
        $this->assert(strpos($haystack, $needle) === false, $description);
    }

    public function assertEmpty($value, string $description): void
    {
        $this->assert(empty($value), $description);
    }

    public function assertNotEmpty($value, string $description): void
    {
        $this->assert(!empty($value), $description);
    }

    public function summary(): int
    {
        $total = $this->passed + $this->failed;
        echo "\n\033[1m" . str_repeat('=', 50) . "\033[0m\n";
        echo "\033[1mResults: {$total} tests, \033[32m{$this->passed} passed\033[0m, ";
        if ($this->failed > 0) {
            echo "\033[31m{$this->failed} failed\033[0m\n";
            echo "\n\033[31mFailures:\033[0m\n";
            foreach ($this->errors as $err) {
                echo "  - {$err}\n";
            }
        } else {
            echo "\033[32m0 failed\033[0m\n";
        }
        echo "\n";
        return $this->failed > 0 ? 1 : 0;
    }
}
