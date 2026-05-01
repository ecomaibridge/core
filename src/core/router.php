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
 * EcomAIBridge - Request Router
 *
 * Parses incoming requests and routes them to the appropriate API handler.
 */

class Router
{
    private $routes = [];
    private $basePath = '';

    public function __construct(string $basePath = '')
    {
        $this->basePath = rtrim($basePath, '/');
    }

    /**
     * Register a GET route.
     */
    public function get(string $pattern, string $handler): void
    {
        $this->routes[] = [
            'method' => 'GET',
            'pattern' => $pattern,
            'handler' => $handler,
        ];
    }

    /**
     * Register a POST route.
     */
    public function post(string $pattern, string $handler): void
    {
        $this->routes[] = [
            'method' => 'POST',
            'pattern' => $pattern,
            'handler' => $handler,
        ];
    }

    /**
     * Dispatch the current request to the matching route handler.
     */
    public function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $this->getCleanUri();

        // Log the access
        logAccess("Route: {$method} {$uri}");

        // Find matching route
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            $params = $this->match($route['pattern'], $uri);
            if ($params !== false) {
                if ($route['method'] !== $method) {
                    $methodMismatch = true;
                    continue;
                }

                $handlerFile = ECOM_AI_API . '/' . $route['handler'];
                if (!file_exists($handlerFile)) {
                    sendErrorResponse(ERR_SYSTEM, 'Endpoint handler not found.', 500);
                }

                // Make route params available to handler
                $_REQUEST['_route_params'] = $params;

                require $handlerFile;
                return;
            }
        }

        // URI matched but wrong HTTP method
        if ($methodMismatch) {
            sendErrorResponse(ERR_METHOD_NOT_ALLOWED, "Method {$method} not allowed.", 405);
        }

        sendErrorResponse(ERR_NOT_FOUND, "Endpoint not found: {$uri}", 404);
    }

    /**
     * Extract the clean URI path relative to the application base.
     */
    private function getCleanUri(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        // Remove query string
        $uri = strtok($uri, '?');

        // Remove base path (e.g., /ecomaibridge)
        if ($this->basePath && strpos($uri, $this->basePath) === 0) {
            $uri = substr($uri, strlen($this->basePath));
        }

        // Normalize
        $uri = '/' . trim($uri, '/');

        return $uri;
    }

    /**
     * Match a URI against a route pattern. Returns params array on match, false otherwise.
     *
     * Supports {param} placeholders, e.g. /ai/product/{id}.json
     */
    private function match(string $pattern, string $uri)
    {
        // Convert pattern to regex
        $regex = preg_replace('/\{(\w+)\}/', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $uri, $matches)) {
            // Extract named params only
            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }
            return $params;
        }

        return false;
    }
}
