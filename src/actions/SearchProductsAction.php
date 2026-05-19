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
 * EcomAIBridge - Search Products Action
 *
 * Searches products by query string via the action engine.
 * Read-only action — works in any system mode.
 */
class SearchProductsAction extends BaseAction
{
    public static function getName(): string
    {
        return 'search_products';
    }

    public static function getDescription(): string
    {
        return 'Search products by name, description, or SKU';
    }

    public static function getInputSchema(): array
    {
        return [
            'query' => [
                'type' => 'string',
                'required' => true,
                'min_length' => 2,
                'max_length' => 100,
            ],
            'limit' => [
                'type' => 'integer',
                'required' => false,
                'min' => 1,
                'max' => 100,
            ],
            'mode' => [
                'type' => 'string',
                'required' => false,
                'enum' => ['full', 'summary', 'compact'],
            ],
            'min_price' => [
                'type' => 'number',
                'required' => false,
            ],
            'max_price' => [
                'type' => 'number',
                'required' => false,
            ],
            'category' => [
                'type' => 'string',
                'required' => false,
            ],
            'exclude_out_of_stock' => [
                'type' => 'boolean',
                'required' => false,
            ],
        ];
    }

    public function execute(array $input, ConnectorInterface $connector): array
    {
        $query             = $input['query'];
        $limit             = (int)($input['limit'] ?? 20);
        $mode              = $input['mode'] ?? 'summary';
        $excludeOutOfStock = isset($input['exclude_out_of_stock']) ? (bool)$input['exclude_out_of_stock'] : true;
        $minPrice          = isset($input['min_price']) && is_numeric($input['min_price']) ? (float)$input['min_price'] : null;
        $maxPrice          = isset($input['max_price']) && is_numeric($input['max_price']) ? (float)$input['max_price'] : null;
        $category          = (isset($input['category']) && $input['category'] !== '' && $input['category'] !== null)
            ? (string)$input['category']
            : null;

        $rawProducts = $connector->searchProducts($query, $limit, $excludeOutOfStock, $minPrice, $maxPrice, $category);

        $transformer = new ProductTransformer();
        $products    = $transformer->transformBatch($rawProducts, $mode);

        return [
            'query'    => $query,
            'count'    => count($products),
            'products' => $products,
        ];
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
