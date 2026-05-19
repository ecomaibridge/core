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
 * EcomAIBridge - Product Transformer
 *
 * Transforms raw WooCommerce product data into the canonical AI-optimized schema.
 * Pure transformation logic — no database access, no side effects.
 */

class ProductTransformer implements TransformerInterface
{
    /** @var array Transform config */
    private $config;

    /** @var string Base URL for product links */
    private $baseUrl;

    /** @var array Stock status mapping */
    private $stockMap;

    public function __construct()
    {
        $this->config = Config::get('transform', []);
        $this->baseUrl = rtrim(Config::get('api.base_url', ''), '/');
        $platform = Config::get('platform', 'woocommerce');
        $this->stockMap = Config::get("platform_config.{$platform}.stock_status_map", [
            'instock' => 'in_stock',
            'outofstock' => 'out_of_stock',
            'onbackorder' => 'preorder',
        ]);
    }

    /**
     * Transform a single raw product to canonical schema.
     */
    public function transform(array $raw, string $mode = 'full'): array
    {
        $meta = $raw['meta'] ?? [];
        $id = (int)$raw['ID'];

        // Compact mode — minimal fields for token efficiency
        if ($mode === 'compact') {
            return [
                'id' => $id,
                'title' => $this->cleanText($raw['post_title'], 'title'),
                'price' => $this->formatPrice($meta['_price'] ?? $meta['_regular_price'] ?? null),
                'availability' => $this->mapAvailability($meta['_stock_status'] ?? 'instock'),
            ];
        }

        // Summary mode — key fields without full description
        if ($mode === 'summary') {
            return [
                'id' => $id,
                'title' => $this->cleanText($raw['post_title'], 'title'),
                'short_description' => $this->cleanText($raw['post_excerpt'] ?? '', 'short_description'),
                'price' => $this->formatPrice($meta['_price'] ?? $meta['_regular_price'] ?? null),
                'regular_price' => $this->formatPrice($meta['_regular_price'] ?? null),
                'sale_price' => $this->formatPrice($meta['_sale_price'] ?? null),
                'currency' => Config::get('store.currency', 'USD'),
                'availability' => $this->mapAvailability($meta['_stock_status'] ?? 'instock'),
                'sku' => $meta['_sku'] ?? null,
                'url' => $raw['permalink'] ?? $this->buildProductUrl($raw['post_name']),
                'image' => $raw['images'][0] ?? null,
                'categories' => array_column($raw['categories'] ?? [], 'name'),
            ];
        }

        // Full mode — complete product data
        $product = [
            'id' => $id,
            'title' => $this->cleanText($raw['post_title'], 'title'),
            'description' => $this->cleanText($raw['post_content'] ?? '', 'description'),
            'short_description' => $this->cleanText($raw['post_excerpt'] ?? '', 'short_description'),
            'slug' => $raw['post_name'],
            'url' => $raw['permalink'] ?? $this->buildProductUrl($raw['post_name']),
            'type' => $raw['product_type'] ?? 'simple',
            'sku' => $meta['_sku'] ?? null,
            'price' => $this->formatPrice($meta['_price'] ?? $meta['_regular_price'] ?? null),
            'regular_price' => $this->formatPrice($meta['_regular_price'] ?? null),
            'sale_price' => $this->formatPrice($meta['_sale_price'] ?? null),
            'on_sale' => $this->isOnSale($meta),
            'currency' => Config::get('store.currency', 'USD'),
            'availability' => $this->mapAvailability($meta['_stock_status'] ?? 'instock'),
            'stock_quantity' => ($meta['_manage_stock'] ?? 'no') === 'yes' ? (int)($meta['_stock'] ?? 0) : null,
            'images' => $this->limitImages($raw['images'] ?? []),
            'categories' => $raw['categories'] ?? [],
            'weight' => $this->formatDimension($meta['_weight'] ?? null),
            'dimensions' => $this->formatDimensions($meta),
            'rating' => $this->formatRating($meta),
            'date_created' => $this->formatDate($raw['post_date'] ?? null),
            'date_modified' => $this->formatDate($raw['post_modified'] ?? null),
        ];

        // Remove null values for cleaner output
        return array_filter($product, function ($v) {
            return $v !== null;
        });
    }

    /**
     * Transform a batch of products.
     */
    public function transformBatch(array $rawProducts, string $mode = 'full'): array
    {
        return array_map(function ($raw) use ($mode) {
            return $this->transform($raw, $mode);
        }, $rawProducts);
    }

    // =========================================================================
    // Private transformation helpers
    // =========================================================================

    /**
     * Clean text: strip HTML, decode entities, trim whitespace, enforce max length.
     */
    private function cleanText(?string $text, string $field = 'description'): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $textConfig = $this->config['text'] ?? [];

        // Decode entities first so that entity-encoded HTML (e.g. &lt;p&gt;)
        // is converted to real tags before strip_tags can remove them.
        if ($textConfig['decode_entities'] ?? true) {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if ($textConfig['strip_html'] ?? true) {
            // Remove <script>/<style> blocks and HTML comments first — strip_tags()
            // drops the tags but keeps their inner text, which leaks CSS rules and
            // Word/Outlook conditional comments injected by visual page builders.
            $text = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $text);
            $text = preg_replace('/<!--.*?-->/s', '', $text);
            $text = strip_tags($text);
        }

        if ($textConfig['trim_whitespace'] ?? true) {
            $text = preg_replace('/\s+/', ' ', $text);
            $text = trim($text);
        }

        $maxLengths = $textConfig['max_length'] ?? [];
        $maxLen = $maxLengths[$field] ?? null;
        if ($maxLen && mb_strlen($text) > $maxLen) {
            $text = mb_substr($text, 0, $maxLen - 3) . '...';
        }

        return $text;
    }

    /**
     * Format a price value to float with configured decimal places.
     */
    private function formatPrice($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decimals = $this->config['numbers']['decimal_places'] ?? 2;
        return round((float)$value, $decimals);
    }

    /**
     * Map WooCommerce stock status to canonical availability.
     */
    private function mapAvailability(string $stockStatus): string
    {
        return $this->stockMap[$stockStatus] ?? 'in_stock';
    }

    /**
     * Determine if product is on sale.
     */
    private function isOnSale(array $meta): bool
    {
        $salePrice = $meta['_sale_price'] ?? '';
        return $salePrice !== '' && $salePrice !== null;
    }

    /**
     * Build the product URL from slug.
     */
    private function buildProductUrl(string $slug): string
    {
        return $this->baseUrl . '/product/' . $slug . '/';
    }

    /**
     * Limit number of images per config.
     */
    private function limitImages(array $images): array
    {
        $max = $this->config['images']['max_images'] ?? 10;
        return array_slice($images, 0, $max);
    }

    /**
     * Format a dimension value.
     */
    private function formatDimension(?string $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return (float)$value;
    }

    /**
     * Format dimensions into an object.
     */
    private function formatDimensions(array $meta): ?array
    {
        $l = $this->formatDimension($meta['_length'] ?? null);
        $w = $this->formatDimension($meta['_width'] ?? null);
        $h = $this->formatDimension($meta['_height'] ?? null);

        if ($l === null && $w === null && $h === null) {
            return null;
        }

        return ['length' => $l, 'width' => $w, 'height' => $h];
    }

    /**
     * Format rating data.
     */
    private function formatRating(array $meta): ?array
    {
        $avg = $meta['_wc_average_rating'] ?? null;
        $count = $meta['_wc_review_count'] ?? null;

        if (($avg === null || $avg === '0') && ($count === null || $count === '0')) {
            return null;
        }

        return [
            'average' => round((float)$avg, 1),
            'count' => (int)$count,
        ];
    }

    /**
     * Format a date to ISO 8601.
     */
    private function formatDate(?string $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return null;
        }
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }
}
