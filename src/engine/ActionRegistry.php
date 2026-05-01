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
 * EcomAIBridge - Action Registry
 *
 * Loads and manages all available action handlers from the actions directory.
 */
class ActionRegistry
{
    /** @var ActionInterface[] Registered actions keyed by name */
    private $actions = [];

    /** @var string Path to actions directory */
    private $actionsPath;

    public function __construct(?string $actionsPath = null)
    {
        $this->actionsPath = $actionsPath ?? ECOM_AI_SRC . '/actions/';
        $this->loadActions();
    }

    /**
     * Auto-discover and load all action classes from the actions directory.
     */
    private function loadActions(): void
    {
        if (!is_dir($this->actionsPath)) {
            return;
        }

        $files = glob($this->actionsPath . '*Action.php');

        foreach ($files as $file) {
            $className = basename($file, '.php');

            // Skip interfaces and base classes
            if ($className === 'ActionInterface' || $className === 'BaseAction') {
                continue;
            }

            // Require if not already loaded by autoloader
            if (!class_exists($className, false)) {
                require_once $file;
            }

            if (!class_exists($className)) {
                continue;
            }

            $reflection = new ReflectionClass($className);
            if ($reflection->isAbstract() || $reflection->isInterface()) {
                continue;
            }

            if (!$reflection->implementsInterface('ActionInterface')) {
                continue;
            }

            $action = new $className();
            $this->actions[$className::getName()] = $action;
        }
    }

    /**
     * Get an action by name.
     *
     * @throws ActionException if action not found
     */
    public function get(string $name): ActionInterface
    {
        if (!isset($this->actions[$name])) {
            throw new ActionException(
                "Action '{$name}' not found",
                'ACTION_NOT_FOUND',
                ['action' => $name],
                404
            );
        }

        return $this->actions[$name];
    }

    public function has(string $name): bool
    {
        return isset($this->actions[$name]);
    }

    /** @return ActionInterface[] */
    public function getAll(): array
    {
        return $this->actions;
    }

    /** @return string[] */
    public function getNames(): array
    {
        return array_keys($this->actions);
    }

    /**
     * Get metadata for all registered actions (for tools endpoint).
     */
    public function getActionDefinitions(): array
    {
        $definitions = [];
        foreach ($this->actions as $name => $action) {
            $definitions[] = [
                'name' => $name,
                'description' => $action::getDescription(),
                'input_schema' => $action::getInputSchema(),
                'requires_auth' => $action::requiresAuth(),
                'read_only' => $action::isReadOnly(),
            ];
        }
        return $definitions;
    }
}
