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
 * EcomAIBridge - Action Interface
 *
 * All actions must implement this interface.
 */
interface ActionInterface
{
    /** Get action name (lowercase, underscores). */
    public static function getName(): string;

    /** Get human-readable action description. */
    public static function getDescription(): string;

    /** Get input schema definition. */
    public static function getInputSchema(): array;

    /** Validate input data. Returns array of errors (empty = valid). */
    public function validate(array $input): array;

    /** Execute the action. Returns result array. */
    public function execute(array $input, ConnectorInterface $connector): array;

    /** Whether authentication is required. */
    public static function requiresAuth(): bool;

    /** Whether the action is read-only (can run in read-only mode). */
    public static function isReadOnly(): bool;
}
