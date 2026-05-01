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
 * EcomAIBridge - Configuration Manager
 *
 * Provides dot-notation access to configuration values.
 * Loaded once during bootstrap and available globally.
 */

class Config
{
    private static $config = [];
    private static $initialized = false;

    /**
     * Initialize configuration from array.
     */
    public static function init(array $config): void
    {
        self::$config = $config;
        self::$initialized = true;
    }

    /**
     * Get a configuration value using dot notation.
     *
     * @param string $key Dot-notated key (e.g. 'db.host')
     * @param mixed $default Default value if key not found
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        if (!self::$initialized) {
            throw new RuntimeException('Config not initialized. Call Config::init() first.');
        }

        $keys = explode('.', $key);
        $value = self::$config;

        foreach ($keys as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Get the entire configuration array.
     */
    public static function getAll(): array
    {
        return self::$config;
    }

    /**
     * Check if a configuration key exists.
     */
    public static function has(string $key): bool
    {
        $keys = explode('.', $key);
        $value = self::$config;

        foreach ($keys as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return false;
            }
            $value = $value[$segment];
        }

        return true;
    }

    /**
     * Validate required configuration fields.
     *
     * @return array List of validation errors (empty = valid)
     */
    public static function validate(): array
    {
        $errors = [];

        $required = [
            'platform' => 'Platform must be specified',
            'db.host' => 'Database host is required',
            'db.name' => 'Database name is required',
            'db.user' => 'Database user is required',
            'mode' => 'System mode is required',
            'security.api_key' => 'API key is required',
        ];

        foreach ($required as $key => $message) {
            $value = self::get($key);
            if ($value === null || $value === '') {
                $errors[] = ['field' => $key, 'issue' => $message];
            }
        }

        // Validate platform value
        $platform = self::get('platform');
        if ($platform && !in_array($platform, [PLATFORM_WOOCOMMERCE, PLATFORM_OPENCART, PLATFORM_PRESTASHOP, PLATFORM_CUSTOM])) {
            $errors[] = ['field' => 'platform', 'issue' => 'Invalid platform: ' . $platform];
        }

        // Validate mode value
        $mode = self::get('mode');
        if ($mode && !in_array($mode, [MODE_READ_ONLY, MODE_INTERACTIVE])) {
            $errors[] = ['field' => 'mode', 'issue' => 'Invalid mode: ' . $mode];
        }

        // Validate API key is not the default
        $apiKey = self::get('security.api_key');
        if ($apiKey === 'CHANGE_THIS_TO_SECURE_RANDOM_STRING') {
            $errors[] = ['field' => 'security.api_key', 'issue' => 'API key must be changed from default value'];
        }

        return $errors;
    }

    /**
     * Reset configuration (for testing).
     */
    public static function reset(): void
    {
        self::$config = [];
        self::$initialized = false;
    }
}
