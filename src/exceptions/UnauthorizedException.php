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
 * Exception for authentication/authorization errors.
 */
class UnauthorizedException extends ActionException
{
    public function __construct(
        string $message = 'Unauthorized',
        string $errorCode = 'UNAUTHORIZED',
        ?array $details = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $errorCode, $details, 401, $previous);
    }
}
