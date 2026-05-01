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
 * EcomAIBridge - Base Action
 *
 * Abstract base class with common validation logic.
 * All concrete actions extend this.
 */
abstract class BaseAction implements ActionInterface
{
    /** @var array Cached input schema */
    protected $schema;

    public function __construct()
    {
        $this->schema = static::getInputSchema();
    }

    /**
     * Validate input against the declared schema.
     * Returns associative array of field => [error messages].
     */
    public function validate(array $input): array
    {
        $errors = [];

        foreach ($this->schema as $field => $rules) {
            $required = $rules['required'] ?? false;

            // Check required
            if ($required && !isset($input[$field])) {
                $errors[$field][] = "Field '{$field}' is required";
                continue;
            }

            // Skip if not provided and not required
            if (!isset($input[$field])) {
                continue;
            }

            $value = $input[$field];

            // Type validation
            $type = $rules['type'] ?? 'string';
            if (!$this->validateType($value, $type)) {
                $errors[$field][] = "Field '{$field}' must be of type {$type}";
                continue; // skip further checks if type is wrong
            }

            // Min/max for numeric
            if (isset($rules['min']) && $value < $rules['min']) {
                $errors[$field][] = "Field '{$field}' must be at least {$rules['min']}";
            }
            if (isset($rules['max']) && $value > $rules['max']) {
                $errors[$field][] = "Field '{$field}' must be at most {$rules['max']}";
            }

            // String length
            if (isset($rules['min_length']) && is_string($value) && mb_strlen($value) < $rules['min_length']) {
                $errors[$field][] = "Field '{$field}' must be at least {$rules['min_length']} characters";
            }
            if (isset($rules['max_length']) && is_string($value) && mb_strlen($value) > $rules['max_length']) {
                $errors[$field][] = "Field '{$field}' must be at most {$rules['max_length']} characters";
            }

            // Enum
            if (isset($rules['enum']) && !in_array($value, $rules['enum'], true)) {
                $errors[$field][] = "Field '{$field}' must be one of: " . implode(', ', $rules['enum']);
            }
        }

        return $errors;
    }

    protected function validateType($value, string $type): bool
    {
        switch ($type) {
            case 'string':
                return is_string($value);
            case 'integer':
                return is_int($value) || (is_string($value) && ctype_digit($value));
            case 'float':
                return is_numeric($value);
            case 'boolean':
                return is_bool($value);
            case 'array':
                return is_array($value);
            default:
                return true;
        }
    }

    public static function requiresAuth(): bool
    {
        return true;
    }

    public static function isReadOnly(): bool
    {
        return false;
    }
}
