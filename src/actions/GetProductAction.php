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
 * EcomAIBridge - Get Product Action
 *
 * Retrieves a single product by ID via the action engine.
 * Read-only action — works in any system mode.
 */
class GetProductAction extends BaseAction
{
    public static function getName(): string
    {
        return 'get_product';
    }

    public static function getDescription(): string
    {
        return 'Get a single product by its ID';
    }

    public static function getInputSchema(): array
    {
        return [
            'product_id' => [
                'type' => 'integer',
                'required' => true,
                'min' => 1,
            ],
            'mode' => [
                'type' => 'string',
                'required' => false,
                'enum' => ['full', 'summary', 'compact'],
            ],
        ];
    }

    public function execute(array $input, ConnectorInterface $connector): array
    {
        $productId = (int)$input['product_id'];
        $mode = $input['mode'] ?? 'full';

        $rawProduct = $connector->getProductById($productId);

        if ($rawProduct === null) {
            throw new NotFoundException("Product with ID {$productId} not found");
        }

        $transformer = new ProductTransformer();
        return $transformer->transform($rawProduct, $mode);
    }

    public static function requiresAuth(): bool
    {
        return true;
    }

    public static function isReadOnly(): bool
    {
        return true;
    }
}
