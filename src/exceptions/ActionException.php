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
 * Base exception for action-related errors.
 * Uses string error codes and optional details array.
 */
class ActionException extends RuntimeException
{
    /** @var string Error code string */
    private $errorCode;

    /** @var array|null Additional error details */
    private $details;

    /** @var int HTTP status code */
    private $httpCode;

    public function __construct(
        string $message = '',
        string $errorCode = 'ACTION_ERROR',
        ?array $details = null,
        int $httpCode = 500,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->details = $details;
        $this->httpCode = $httpCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getDetails(): ?array
    {
        return $this->details;
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }
}
