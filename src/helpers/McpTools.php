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
 * EcomAIBridge - MCP Tool Definitions & Implementations
 *
 * Shared between stdio (mcp-server.php) and HTTP (api/mcp.php) transports.
 */

class McpTools
{
    /**
     * Get the tool definitions exposed to the LLM during in-widget chat.
     *
     * Distinct from getDefinitions() (broader MCP catalog): chat exposes only
     * `search_products` with price + category filters. Optional fields are
     * typed as `["<type>", "null"]` because smaller LLMs (e.g. llama-3.1-8b)
     * serialise unused arguments as JSON `null` rather than omitting them.
     */
    public static function getChatTools(): array
    {
        return [
            [
                'name'        => 'search_products',
                'description' => 'Search the store catalog. Call this whenever the customer asks about products — including general browsing, specific items, recommendations, or product availability. Extract filters from the user\'s message: if they mention a price like "under $100" use max_price=100; if they say "above $50" use min_price=50; if they name a category use category. Always include a query keyword (e.g. "jacket", "shoes"). Do NOT call this for greetings, store policies, shipping, returns, or off-topic questions.',
                'parameters'  => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => [
                        'query'     => [
                            'type'        => 'string',
                            'description' => 'Keyword(s) describing the product the customer wants — usually a noun like "jacket", "running shoes", "blue shirt".',
                        ],
                        'min_price' => [
                            'type'        => ['number', 'null'],
                            'description' => 'Minimum price (inclusive). Omit or pass null if not specified by the customer.',
                        ],
                        'max_price' => [
                            'type'        => ['number', 'null'],
                            'description' => 'Maximum price (inclusive). Omit or pass null if not specified by the customer.',
                        ],
                        'category'  => [
                            'type'        => ['string', 'null'],
                            'description' => 'Restrict results to a category by slug or name. Omit or pass null unless the customer explicitly named a category.',
                        ],
                        'limit'     => [
                            'type'        => ['integer', 'null'],
                            'description' => 'Maximum number of results (1-10). Default 6 if omitted/null.',
                            'minimum'     => 1,
                            'maximum'     => 10,
                        ],
                    ],
                    'required'             => ['query'],
                ],
            ],
        ];
    }

    /**
     * Get MCP tool definitions for tools/list.
     */
    public static function getDefinitions(): array
    {
        return [
            [
                'name' => 'search_products',
                'description' => 'Search for products by name, description, or SKU. Returns matching products with prices and availability.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Search query (product name, keyword, or SKU)',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Maximum number of results (default 20, max 50)',
                            'default' => 20,
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'list_products',
                'description' => 'List products with optional filtering by category and pagination. Use this to browse the catalog.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category' => [
                            'type' => 'string',
                            'description' => 'Filter by category name or slug',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Number of products to return (default 20, max 100)',
                            'default' => 20,
                        ],
                        'offset' => [
                            'type' => 'integer',
                            'description' => 'Number of products to skip for pagination',
                            'default' => 0,
                        ],
                    ],
                ],
            ],
            [
                'name' => 'get_product',
                'description' => 'Get full details for a specific product by its ID, including description, images, price, stock, and reviews.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => [
                            'type' => 'integer',
                            'description' => 'The product ID',
                        ],
                    ],
                    'required' => ['id'],
                ],
            ],
            [
                'name' => 'list_categories',
                'description' => 'Get the product category tree for the store, including category names, IDs, and product counts.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                ],
            ],
            [
                'name' => 'get_store_info',
                'description' => 'Get store metadata including name, description, currency, total product count, and available capabilities.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                ],
            ],
        ];
    }

    /**
     * Dispatch a tool call by name.
     */
    public static function call(string $name, array $args): array
    {
        switch ($name) {
            case 'search_products':
                return self::searchProducts($args);
            case 'list_products':
                return self::listProducts($args);
            case 'get_product':
                return self::getProduct($args);
            case 'list_categories':
                return self::listCategories($args);
            case 'get_store_info':
                return self::getStoreInfo($args);
            default:
                return self::errorResult("Unknown tool: {$name}");
        }
    }

    // =====================================================================
    // Tool implementations
    // =====================================================================

    private static function searchProducts(array $args): array
    {
        try {
            $query = $args['query'] ?? '';
            if (empty($query)) {
                return self::errorResult('Missing required parameter: query');
            }

            $limit = min((int)($args['limit'] ?? 20), 50);
            $connector = self::getConnector();
            $transformer = new ProductTransformer();

            $rawProducts = $connector->searchProducts($query, $limit);
            $products = $transformer->transformBatch($rawProducts, 'summary');

            if (empty($products)) {
                return self::textResult("No products found matching \"{$query}\".");
            }

            $output = "Found " . count($products) . " product(s) matching \"{$query}\":\n\n";
            $output .= self::formatProductList($products);
            return self::textResult($output);

        } catch (\Exception $e) {
            return self::errorResult('Failed to search products: ' . $e->getMessage());
        }
    }

    private static function listProducts(array $args): array
    {
        try {
            $filters = [];
            if (!empty($args['category'])) {
                $filters['category'] = $args['category'];
            }
            $filters['limit'] = min((int)($args['limit'] ?? 20), 100);
            $filters['offset'] = (int)($args['offset'] ?? 0);

            $connector = self::getConnector();
            $transformer = new ProductTransformer();

            $rawProducts = $connector->getProducts($filters);
            $products = $transformer->transformBatch($rawProducts, 'summary');

            if (empty($products)) {
                $msg = !empty($args['category'])
                    ? "No products found in category \"{$args['category']}\"."
                    : "No products found.";
                return self::textResult($msg);
            }

            $header = count($products) . " product(s)";
            if (!empty($args['category'])) {
                $header .= " in category \"{$args['category']}\"";
            }
            if ($filters['offset'] > 0) {
                $header .= " (offset: {$filters['offset']})";
            }

            $output = $header . ":\n\n";
            $output .= self::formatProductList($products);
            return self::textResult($output);

        } catch (\Exception $e) {
            return self::errorResult('Failed to list products: ' . $e->getMessage());
        }
    }

    private static function getProduct(array $args): array
    {
        try {
            $id = (int)($args['id'] ?? 0);
            if ($id <= 0) {
                return self::errorResult('Missing or invalid required parameter: id');
            }

            $connector = self::getConnector();
            $transformer = new ProductTransformer();

            $rawProduct = $connector->getProductById($id);
            if (empty($rawProduct)) {
                return self::textResult("Product with ID {$id} not found.");
            }

            $product = $transformer->transform($rawProduct, 'full');
            $output = self::formatProductDetail($product);
            return self::textResult($output);

        } catch (\Exception $e) {
            return self::errorResult('Failed to get product: ' . $e->getMessage());
        }
    }

    private static function listCategories(array $args): array
    {
        try {
            $connector = self::getConnector();
            $categories = $connector->getCategories();

            if (empty($categories)) {
                return self::textResult("No categories found.");
            }

            $output = count($categories) . " categories:\n\n";
            foreach ($categories as $cat) {
                $name = $cat['name'] ?? 'Unknown';
                $id = $cat['id'] ?? '';
                $count = $cat['product_count'] ?? 0;
                $indent = (!empty($cat['parent_id']) && $cat['parent_id'] > 0) ? '  ' : '';
                $output .= "{$indent}- {$name} (ID: {$id}, {$count} products)\n";
            }
            return self::textResult($output);

        } catch (\Exception $e) {
            return self::errorResult('Failed to list categories: ' . $e->getMessage());
        }
    }

    private static function getStoreInfo(array $args): array
    {
        try {
            $connector = self::getConnector();
            $status = $connector->getStatus();
            $storeConfig = Config::get('store', []);

            $output = "Store: " . ($storeConfig['name'] ?? 'Unknown') . "\n";
            if (!empty($storeConfig['description'])) {
                $output .= "Description: {$storeConfig['description']}\n";
            }
            $output .= "Platform: " . Config::get('platform') . "\n";
            $output .= "Currency: " . ($storeConfig['currency'] ?? 'USD') . "\n";
            $output .= "Products: " . ($status['product_count'] ?? 0) . "\n";
            $output .= "Mode: " . Config::get('mode') . "\n";
            $output .= "\nCapabilities:\n";
            $output .= "- Search products: " . (Config::get('features.search', true) ? 'Yes' : 'No') . "\n";
            $output .= "- Categories: " . (Config::get('features.categories', true) ? 'Yes' : 'No') . "\n";

            return self::textResult($output);

        } catch (\Exception $e) {
            return self::errorResult('Failed to get store info: ' . $e->getMessage());
        }
    }

    // =====================================================================
    // Helpers
    // =====================================================================

    private static function getConnector()
    {
        try {
            return ConnectorFactory::create();
        } catch (\PDOException $e) {
            $GLOBALS['ecom_ai_db'] = null;
            return ConnectorFactory::create();
        }
    }

    public static function textResult(string $text): array
    {
        return [
            'content' => [
                ['type' => 'text', 'text' => $text],
            ],
        ];
    }

    public static function errorResult(string $message): array
    {
        return [
            'content' => [
                ['type' => 'text', 'text' => 'Error: ' . $message],
            ],
            'isError' => true,
        ];
    }

    private static function formatProductList(array $products): string
    {
        $currency = Config::get('store.currency', 'USD');
        $output = '';

        foreach ($products as $p) {
            $title = $p['title'] ?? 'Untitled';
            $id = $p['id'] ?? '?';
            $price = isset($p['price']) ? $currency . ' ' . number_format($p['price'], 2) : 'N/A';
            $availability = $p['availability'] ?? 'unknown';
            $sku = !empty($p['sku']) ? " | SKU: {$p['sku']}" : '';
            $url = !empty($p['url']) ? " | {$p['url']}" : '';

            $output .= "**{$title}** (ID: {$id})\n";
            $output .= "  Price: {$price} | Stock: {$availability}{$sku}{$url}\n";

            if (!empty($p['short_description'])) {
                $desc = mb_substr($p['short_description'], 0, 150);
                $output .= "  {$desc}\n";
            }
            $output .= "\n";
        }

        return $output;
    }

    private static function formatProductDetail(array $p): string
    {
        $currency = Config::get('store.currency', 'USD');

        $title = $p['title'] ?? 'Untitled';
        $output = "# {$title}\n\n";
        $output .= "- **ID**: {$p['id']}\n";

        if (!empty($p['sku'])) {
            $output .= "- **SKU**: {$p['sku']}\n";
        }

        $price = $p['price'] ?? $p['regular_price'] ?? null;
        if ($price !== null) {
            $output .= "- **Price**: {$currency} " . number_format((float)$price, 2);
            $regular = $p['regular_price'] ?? null;
            if ($regular !== null && (float)$regular != (float)$price) {
                $output .= " (was {$currency} " . number_format((float)$regular, 2) . ")";
            }
            $output .= "\n";
        }

        $output .= "- **Availability**: " . ($p['availability'] ?? 'unknown') . "\n";

        if (!empty($p['categories'])) {
            $cats = is_array($p['categories']) ? $p['categories'] : [$p['categories']];
            $catNames = array_map(function ($c) {
                return is_array($c) ? ($c['name'] ?? json_encode($c)) : (string)$c;
            }, $cats);
            $output .= "- **Categories**: " . implode(', ', $catNames) . "\n";
        }

        if (!empty($p['url'])) {
            $output .= "- **URL**: {$p['url']}\n";
        }

        $desc = $p['description'] ?? $p['short_description'] ?? '';
        if (!empty($desc) && is_string($desc)) {
            $output .= "\n## Description\n{$desc}\n";
        }

        if (!empty($p['images']) && is_array($p['images'])) {
            $output .= "\n## Images\n";
            foreach ($p['images'] as $img) {
                if (is_string($img)) {
                    $output .= "- {$img}\n";
                } elseif (is_array($img) && !empty($img['url'])) {
                    $output .= "- {$img['url']}\n";
                }
            }
        }

        if (!empty($p['reviews']) && is_array($p['reviews'])) {
            $output .= "\n## Reviews\n";
            $output .= "- Average rating: " . ($p['reviews']['average_rating'] ?? 'N/A') . "\n";
            $output .= "- Review count: " . ($p['reviews']['review_count'] ?? 0) . "\n";
        }

        return $output;
    }
}
