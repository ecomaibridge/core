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
 * EcomAIBridge - Action Engine
 *
 * Safely executes AI-driven actions through an 11-step validation pipeline:
 * 1. Parse request → 2. Validate API key → 3. Validate format →
 * 4. Load action → 5. Check mode → 6. Check permissions →
 * 7. Validate input → 8. Execute → 9. Transform → 10. Log → 11. Respond
 */
class ActionEngine
{
    /** @var ActionRegistry */
    private $registry;

    /** @var ConnectorInterface */
    private $connector;

    public function __construct(ActionRegistry $registry, ConnectorInterface $connector)
    {
        $this->registry = $registry;
        $this->connector = $connector;
    }

    /**
     * Execute an action through the full validation pipeline.
     *
     * @param string $actionName Action to execute
     * @param array $input Input parameters
     * @param string|null $apiKey API key for authentication
     * @return array Response array with success/error
     */
    public function execute(string $actionName, array $input, ?string $apiKey = null): array
    {
        $requestId = $this->generateRequestId();

        try {
            // Step 2: Validate API Key
            $this->validateApiKey($apiKey);

            // Step 3: Validate Request Format
            $this->validateRequestFormat($actionName);

            // Step 4: Load Action Handler
            $action = $this->registry->get($actionName);

            // Step 5: Check System Mode
            $this->checkSystemMode($action);

            // Step 6: Check Action Permissions
            $this->checkPermissions($actionName);

            // Step 7: Validate Input Schema
            $this->validateInput($action, $input);

            // Step 8: Execute Action
            $result = $action->execute($input, $this->connector);

            // Step 10: Log Success
            $this->logAction($requestId, $actionName, $input, $result);

            // Step 11: Return Success Response
            return [
                'success' => true,
                'action' => $actionName,
                'result' => $result,
                'meta' => [
                    'request_id' => $requestId,
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                ],
            ];

        } catch (ActionException $e) {
            $this->logAction($requestId, $actionName, $input, null, $e);

            return [
                'success' => false,
                'error' => [
                    'code' => $e->getErrorCode(),
                    'message' => $e->getMessage(),
                    'details' => $e->getDetails(),
                ],
                'meta' => [
                    'request_id' => $requestId,
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                ],
            ];

        } catch (NotFoundException $e) {
            $this->logAction($requestId, $actionName, $input, null, $e);

            return [
                'success' => false,
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => $e->getMessage(),
                ],
                'meta' => [
                    'request_id' => $requestId,
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                ],
            ];

        } catch (Exception $e) {
            $this->logAction($requestId, $actionName, $input, null, $e);

            return [
                'success' => false,
                'error' => [
                    'code' => 'EXECUTION_FAILED',
                    'message' => Config::get('debug.show_errors', false)
                        ? $e->getMessage()
                        : 'Action execution failed.',
                ],
                'meta' => [
                    'request_id' => $requestId,
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                ],
            ];
        }
    }

    /**
     * Get the action registry (for introspection).
     */
    public function getRegistry(): ActionRegistry
    {
        return $this->registry;
    }

    // =========================================================================
    // Pipeline steps
    // =========================================================================

    private function validateApiKey(?string $apiKey): void
    {
        $configuredKey = Config::get('security.api_key');

        if (empty($apiKey)) {
            throw new ActionException(
                'API key is required for action execution',
                'MISSING_API_KEY',
                null,
                401
            );
        }

        if (!hash_equals($configuredKey, $apiKey)) {
            throw new ActionException(
                'Invalid API key',
                'INVALID_API_KEY',
                null,
                401
            );
        }
    }

    private function validateRequestFormat(string $actionName): void
    {
        if (empty($actionName)) {
            throw new ActionException(
                'Action name is required',
                'MISSING_ACTION_NAME',
                null,
                400
            );
        }

        if (!preg_match('/^[a-z][a-z0-9_]*$/', $actionName)) {
            throw new ActionException(
                'Invalid action name format. Use lowercase letters, numbers, and underscores.',
                'INVALID_ACTION_NAME',
                null,
                400
            );
        }
    }

    private function checkSystemMode(ActionInterface $action): void
    {
        // Read-only actions bypass mode check
        if ($action::isReadOnly()) {
            return;
        }

        if (Config::get('mode') === MODE_READ_ONLY) {
            throw new ActionException(
                'Write actions are not allowed in read-only mode',
                'READ_ONLY_MODE',
                ['mode' => Config::get('mode')],
                403
            );
        }
    }

    private function checkPermissions(string $actionName): void
    {
        $allowed = Config::get('allowed_actions', []);

        if (!in_array($actionName, $allowed, true)) {
            throw new ActionException(
                "Action '{$actionName}' is not allowed",
                'ACTION_NOT_ALLOWED',
                ['action' => $actionName, 'allowed_actions' => $allowed],
                403
            );
        }
    }

    private function validateInput(ActionInterface $action, array $input): void
    {
        $errors = $action->validate($input);

        if (!empty($errors)) {
            throw new ActionException(
                'Input validation failed',
                'VALIDATION_ERROR',
                ['errors' => $errors],
                400
            );
        }
    }

    // =========================================================================
    // Logging
    // =========================================================================

    private function logAction(
        string $requestId,
        string $actionName,
        array $input,
        ?array $result = null,
        ?Exception $error = null
    ): void {
        if (!Config::get('logging.enabled', true)) {
            return;
        }

        $logData = [
            'request_id' => $requestId,
            'action' => $actionName,
            'input' => $this->sanitizeForLog($input),
            'success' => $error === null,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        if ($result !== null) {
            $json = json_encode($result);
            $logData['result'] = strlen($json) > 5000
                ? ['_truncated' => true, 'size' => strlen($json)]
                : $result;
        }

        if ($error !== null) {
            $logData['error'] = [
                'class' => get_class($error),
                'message' => $error->getMessage(),
            ];
        }

        $logPath = Config::get('logging.path', ECOM_AI_LOGS . '/');
        $logFile = $logPath . Config::get('logging.files.action', 'action.log');
        $line = '[' . gmdate('Y-m-d H:i:s') . '] ' . json_encode($logData, JSON_UNESCAPED_SLASHES) . "\n";
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }

    private function sanitizeForLog(array $input): array
    {
        $sensitive = ['password', 'token', 'secret', 'credit_card', 'api_key'];
        foreach ($sensitive as $field) {
            if (isset($input[$field])) {
                $input[$field] = '***REDACTED***';
            }
        }
        return $input;
    }

    private function generateRequestId(): string
    {
        return 'req_' . bin2hex(random_bytes(8));
    }
}
