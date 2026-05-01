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
 * EcomAIBridge - Bootstrap
 *
 * System initialization entry point. Loads constants, config,
 * sets up autoloading, error handling, and database connection.
 */

// Prevent direct access
if (php_sapi_name() !== 'cli' && !defined('ECOM_AI_ENTRY')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

// Load constants
require_once __DIR__ . '/constants.php';

// Load core classes
require_once __DIR__ . '/Config.php';

// Set up class autoloader
spl_autoload_register(function ($class) {
    $paths = [
        ECOM_AI_SRC . '/connectors/',
        ECOM_AI_SRC . '/transformers/',
        ECOM_AI_SRC . '/engine/',
        ECOM_AI_SRC . '/actions/',
        ECOM_AI_SRC . '/exceptions/',
        ECOM_AI_SRC . '/helpers/',
    ];

    foreach ($paths as $path) {
        $file = $path . $class . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

// Load and validate configuration
$configFile = ECOM_AI_CONFIG . '/config.php';

if (!file_exists($configFile)) {
    sendErrorResponse(ERR_CONFIG, 'Configuration file not found. Copy config.example.php to config.php and edit it.', 500);
}

$configData = require $configFile;

if (!is_array($configData)) {
    sendErrorResponse(ERR_CONFIG, 'Configuration file must return an array.', 500);
}

Config::init($configData);

// Validate configuration
$configErrors = Config::validate();
if (!empty($configErrors)) {
    sendErrorResponse(ERR_CONFIG, 'Invalid configuration', 500, ['details' => $configErrors]);
}

// Set PHP settings from config
$memoryLimit = Config::get('performance.memory_limit', '256M');
$maxExecTime = Config::get('performance.max_execution_time', 30);
ini_set('memory_limit', $memoryLimit);
set_time_limit($maxExecTime);

// Error handling
$debugEnabled = Config::get('debug.enabled', false);
$showErrors = Config::get('debug.show_errors', false);

if ($debugEnabled) {
    error_reporting(E_ALL);
    ini_set('display_errors', $showErrors ? '1' : '0');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}

// Set up error and exception handlers
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function ($exception) {
    logError($exception->getMessage(), [
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString(),
    ]);

    $showErrors = Config::get('debug.show_errors', false);
    $message = $showErrors ? $exception->getMessage() : 'An internal error occurred.';
    sendErrorResponse(ERR_SYSTEM, $message, 500);
});

// Database connection (lazy — connected on first use)
$GLOBALS['ecom_ai_db'] = null;

/**
 * Get the PDO database connection (lazy initialization).
 */
function getDatabase(): PDO
{
    if ($GLOBALS['ecom_ai_db'] !== null) {
        return $GLOBALS['ecom_ai_db'];
    }

    $host = Config::get('db.host');
    $port = Config::get('db.port', 3306);
    $name = Config::get('db.name');
    $user = Config::get('db.user');
    $pass = Config::get('db.pass', '');
    $charset = Config::get('db.charset', 'utf8mb4');
    $timeout = Config::get('db.timeout', 30);

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => $timeout,
    ];

    if (Config::get('db.persistent', false)) {
        $options[PDO::ATTR_PERSISTENT] = true;
    }

    try {
        $GLOBALS['ecom_ai_db'] = new PDO($dsn, $user, $pass, $options);
        return $GLOBALS['ecom_ai_db'];
    } catch (PDOException $e) {
        logError('Database connection failed: ' . $e->getMessage());
        sendErrorResponse(ERR_DB, 'Database connection failed.', 500);
        exit; // sendErrorResponse exits, but just in case
    }
}

/**
 * Send a JSON error response and exit.
 */
function sendErrorResponse(string $code, string $message, int $httpStatus = 500, array $extra = []): void
{
    if (!headers_sent()) {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
    }

    $response = [
        'success' => false,
        'error' => array_merge([
            'code' => $code,
            'message' => $message,
        ], $extra),
    ];

    echo json_encode($response, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Send a JSON success response and exit.
 */
function sendResponse(array $data, array $meta = []): void
{
    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
    }

    $response = ['success' => true, 'data' => $data];

    if (Config::get('api.response.include_meta', true) && !empty($meta)) {
        $response['meta'] = $meta;
    }

    $options = JSON_UNESCAPED_SLASHES;
    if (Config::get('api.response.pretty_print', false)) {
        $options |= JSON_PRETTY_PRINT;
    }

    echo json_encode($response, $options);
    exit;
}

/**
 * Log an error message to the error log file.
 */
function logError(string $message, array $context = []): void
{
    if (!Config::get('logging.enabled', true)) {
        return;
    }

    $logPath = Config::get('logging.path', ECOM_AI_LOGS . '/');
    $logFile = $logPath . Config::get('logging.files.error', 'error.log');

    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' ' . json_encode($context) : '';
    $line = "[{$timestamp}] ERROR: {$message}{$contextStr}\n";

    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

/**
 * Log an info/access message.
 */
function logAccess(string $message): void
{
    if (!Config::get('logging.enabled', true)) {
        return;
    }

    $logPath = Config::get('logging.path', ECOM_AI_LOGS . '/');
    $logFile = $logPath . Config::get('logging.files.access', 'access.log');

    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'CLI';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $line = "[{$timestamp}] {$ip} {$method} {$uri} - {$message}\n";

    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}
