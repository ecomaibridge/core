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
 * EcomAIBridge - OpenCart Connector
 *
 * Reads product data directly from OpenCart database tables.
 * Tables used: product, product_description, product_image, product_to_category,
 *              category, category_description, seo_url, stock_status, review,
 *              manufacturer, product_discount.
 *
 * Outputs data in the same normalized format as WooConnector so the
 * ProductTransformer works unchanged across platforms.
 */

class OpenCartConnector extends BaseConnector
{
    /** @var array OpenCart-specific config */
    private $ocConfig;

    /** @var int Language ID for descriptions */
    private $languageId;

    /** @var int Store ID for multi-store support */
    private $storeId;

    /** @var string Base image URL */
    private $imageBaseUrl;

    /** @var array Stock status ID → canonical status mapping */
    private $stockStatusMap;

    public function __construct(PDO $db, array $ocConfig)
    {
        $tablePrefix = $ocConfig['table_prefix'] ?? 'oc_';
        parent::__construct($db, $tablePrefix);
        $this->ocConfig = $ocConfig;
        $this->languageId = (int)($ocConfig['language_id'] ?? 1);
        $this->storeId = (int)($ocConfig['store_id'] ?? 0);
        $this->imageBaseUrl = rtrim($ocConfig['image_base_url'] ?? '', '/');
        $this->stockStatusMap = $ocConfig['stock_status_map'] ?? [];
    }

    /**
     * Get products with optional filters.
     */
    public function getProducts(array $filters = []): array
    {
        $limit = min(
            (int)($filters['limit'] ?? Config::get('api.pagination.default_limit', 50)),
            Config::get('api.pagination.max_limit', 100)
        );
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $category = $filters['category'] ?? null;
        $status = ($filters['status'] ?? 'publish') === 'publish' ? 1 : 0;

        $sql = "
            SELECT p.product_id, p.model, p.sku, p.price, p.quantity,
                   p.stock_status_id, p.image, p.weight, p.length, p.width, p.height,
                   p.status, p.date_added, p.date_modified,
                   p.manufacturer_id, p.subtract,
                   pd.name, pd.description, pd.tag
            FROM {$this->table('product')} p
            LEFT JOIN {$this->table('product_description')} pd
                ON p.product_id = pd.product_id AND pd.language_id = :lang_id
        ";
        $params = [':lang_id' => $this->languageId];

        if ($category) {
            $sql .= "
                JOIN {$this->table('product_to_category')} p2c ON p.product_id = p2c.product_id
                JOIN {$this->table('category_description')} cd
                    ON p2c.category_id = cd.category_id AND cd.language_id = :cat_lang_id
            ";
            $params[':cat_lang_id'] = $this->languageId;
        }

        // Filter to products assigned to this store
        $sql .= "
            JOIN {$this->table('product_to_store')} p2s
                ON p.product_id = p2s.product_id AND p2s.store_id = :store_id
        ";
        $params[':store_id'] = $this->storeId;

        $sql .= " WHERE p.status = :status";
        $params[':status'] = $status;

        if ($category) {
            $sql .= " AND (cd.name = :cat_name)";
            $params[':cat_name'] = $category;
        }

        $sql .= " ORDER BY p.date_added DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $products = $stmt->fetchAll();
        return $this->normalizeProducts($products);
    }

    /**
     * Get a single product by ID.
     */
    public function getProductById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT p.product_id, p.model, p.sku, p.price, p.quantity,
                   p.stock_status_id, p.image, p.weight, p.length, p.width, p.height,
                   p.status, p.date_added, p.date_modified,
                   p.manufacturer_id, p.subtract,
                   pd.name, pd.description, pd.tag
            FROM {$this->table('product')} p
            LEFT JOIN {$this->table('product_description')} pd
                ON p.product_id = pd.product_id AND pd.language_id = :lang_id
            WHERE p.product_id = :id AND p.status = 1
        ");
        $stmt->execute([':id' => $id, ':lang_id' => $this->languageId]);
        $product = $stmt->fetch();

        if (!$product) {
            return null;
        }

        $normalized = $this->normalizeProducts([$product]);
        return $normalized[0] ?? null;
    }

    /**
     * Search products by query with optional price / category / stock filters.
     */
    public function searchProducts(
        string $query,
        int $limit = 20,
        bool $excludeOutOfStock = true,
        ?float $minPrice = null,
        ?float $maxPrice = null,
        ?string $category = null
    ): array {
        $limit = min($limit, Config::get('api.pagination.max_limit', 100));
        $searchTerm = '%' . $query . '%';

        $extraWhere    = [];
        $extraBindings = [];

        if ($minPrice !== null) {
            $extraWhere[]                = 'p.price >= :min_price';
            $extraBindings[':min_price'] = $minPrice;
        }
        if ($maxPrice !== null) {
            $extraWhere[]                = 'p.price <= :max_price';
            $extraBindings[':max_price'] = $maxPrice;
        }
        if ($excludeOutOfStock) {
            // OpenCart marks subtract=0 for items with untracked stock — keep those.
            $extraWhere[] = '(p.quantity > 0 OR p.subtract = 0)';
        }
        if ($category !== null && $category !== '') {
            $extraWhere[]                = 'cd.name LIKE :category';
            $extraBindings[':category'] = '%' . $category . '%';
        }

        $extraWhereSql = $extraWhere ? ' AND ' . implode(' AND ', $extraWhere) : '';

        $sql = "
            SELECT DISTINCT p.product_id, p.model, p.sku, p.price, p.quantity,
                   p.stock_status_id, p.image, p.weight, p.length, p.width, p.height,
                   p.status, p.date_added, p.date_modified,
                   p.manufacturer_id, p.subtract,
                   pd.name, pd.description, pd.tag
            FROM {$this->table('product')} p
            LEFT JOIN {$this->table('product_description')} pd
                ON p.product_id = pd.product_id AND pd.language_id = :lang_id
            LEFT JOIN {$this->table('product_to_category')} p2c
                ON p.product_id = p2c.product_id
            LEFT JOIN {$this->table('category_description')} cd
                ON p2c.category_id = cd.category_id AND cd.language_id = :lang_id2
            WHERE p.status = 1
              AND (
                  pd.name LIKE :q1
                  OR pd.description LIKE :q2
                  OR pd.tag LIKE :q3
                  OR p.model LIKE :q4
                  OR p.sku LIKE :q5
                  OR cd.name LIKE :q6
              )
              {$extraWhereSql}
            ORDER BY
                CASE WHEN pd.name LIKE :q7 THEN 0 ELSE 1 END,
                pd.name ASC
            LIMIT :limit
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':lang_id', $this->languageId, PDO::PARAM_INT);
        $stmt->bindValue(':lang_id2', $this->languageId, PDO::PARAM_INT);
        $stmt->bindValue(':q1', $searchTerm);
        $stmt->bindValue(':q2', $searchTerm);
        $stmt->bindValue(':q3', $searchTerm);
        $stmt->bindValue(':q4', $searchTerm);
        $stmt->bindValue(':q5', $searchTerm);
        $stmt->bindValue(':q6', $searchTerm);
        $stmt->bindValue(':q7', $searchTerm);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        foreach ($extraBindings as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->execute();

        $products = $stmt->fetchAll();
        return $this->normalizeProducts($products);
    }

    /**
     * Get products by multiple IDs.
     */
    public function getProductsByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $ids = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT p.product_id, p.model, p.sku, p.price, p.quantity,
                   p.stock_status_id, p.image, p.weight, p.length, p.width, p.height,
                   p.status, p.date_added, p.date_modified,
                   p.manufacturer_id, p.subtract,
                   pd.name, pd.description, pd.tag
            FROM {$this->table('product')} p
            LEFT JOIN {$this->table('product_description')} pd
                ON p.product_id = pd.product_id AND pd.language_id = ?
            WHERE p.product_id IN ({$placeholders})
              AND p.status = 1
        ");
        $stmt->execute(array_merge([$this->languageId], $ids));

        $products = $stmt->fetchAll();
        return $this->normalizeProducts($products);
    }

    /**
     * Get category tree.
     */
    public function getCategories(): array
    {
        $stmt = $this->db->prepare("
            SELECT c.category_id as id, cd.name, c.parent_id as parent,
                   c.status,
                   (SELECT COUNT(*) FROM {$this->table('product_to_category')} p2c
                    WHERE p2c.category_id = c.category_id) as count
            FROM {$this->table('category')} c
            JOIN {$this->table('category_description')} cd
                ON c.category_id = cd.category_id AND cd.language_id = :lang_id
            WHERE c.status = 1
            ORDER BY cd.name ASC
        ");
        $stmt->execute([':lang_id' => $this->languageId]);

        $flat = $stmt->fetchAll();

        // Generate slugs from names (OpenCart doesn't have built-in slugs on categories)
        foreach ($flat as &$cat) {
            $cat['slug'] = $this->generateSlug($cat['name']);
        }

        return $this->buildCategoryTree($flat);
    }

    /**
     * Get connection and store status.
     */
    public function getStatus(): array
    {
        $stmt = $this->db->query("
            SELECT COUNT(*) as total
            FROM {$this->table('product')}
            WHERE status = 1
        ");
        $total = (int)$stmt->fetchColumn();

        return [
            'connected' => true,
            'product_count' => $total,
            'platform' => 'opencart',
            'table_prefix' => $this->tablePrefix,
        ];
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Normalize OpenCart product rows into the format the ProductTransformer expects.
     *
     * Maps OpenCart fields → WooCommerce-equivalent keys so the transformer
     * works unchanged across platforms.
     */
    private function normalizeProducts(array $products): array
    {
        if (empty($products)) {
            return [];
        }

        $ids = array_column($products, 'product_id');

        $categoryMap = $this->getCategoriesForProducts($ids);
        $imageMap = $this->getImagesForProducts($ids);
        $seoMap = $this->getSeoUrlsForProducts($ids);
        $specialMap = $this->getSpecialPricesForProducts($ids);
        $reviewMap = $this->getReviewStatsForProducts($ids);
        $stockStatusNames = $this->getStockStatusNames();

        $normalized = [];
        foreach ($products as $product) {
            $pid = $product['product_id'];
            $special = $specialMap[$pid] ?? null;
            $reviews = $reviewMap[$pid] ?? ['average' => 0, 'count' => 0];
            $slug = $seoMap[$pid] ?? $this->generateSlug($product['name'] ?? $product['model']);

            // Build the main image URL
            $mainImage = null;
            if (!empty($product['image'])) {
                $mainImage = $this->buildImageUrl($product['image']);
            }

            // Build gallery images (main + additional)
            $images = [];
            if ($mainImage) {
                $images[] = $mainImage;
            }
            foreach ($imageMap[$pid] ?? [] as $img) {
                $url = $this->buildImageUrl($img);
                if ($url && !in_array($url, $images)) {
                    $images[] = $url;
                }
            }

            // Map stock_status_id to canonical status string
            $stockStatusId = (int)$product['stock_status_id'];
            $stockStatusName = $stockStatusNames[$stockStatusId] ?? 'In Stock';
            $stockStatus = $this->mapStockStatus($stockStatusName);

            // Normalize to WooConnector-compatible format
            $normalized[] = [
                'ID' => (int)$pid,
                'post_title' => $product['name'] ?? '',
                'post_content' => $product['description'] ?? '',
                'post_excerpt' => $product['tag'] ?? '',
                'post_name' => $slug,
                'post_status' => $product['status'] == 1 ? 'publish' : 'draft',
                'post_date' => $product['date_added'],
                'post_modified' => $product['date_modified'],
                'product_type' => 'simple',
                'meta' => [
                    '_price' => $special ?? $product['price'],
                    '_regular_price' => $product['price'],
                    '_sale_price' => $special,
                    '_sku' => $product['sku'] ?: $product['model'],
                    '_stock_status' => $stockStatus,
                    '_stock' => $product['quantity'],
                    '_manage_stock' => $product['subtract'] ? 'yes' : 'no',
                    '_weight' => $product['weight'] > 0 ? (string)$product['weight'] : null,
                    '_length' => $product['length'] > 0 ? (string)$product['length'] : null,
                    '_width' => $product['width'] > 0 ? (string)$product['width'] : null,
                    '_height' => $product['height'] > 0 ? (string)$product['height'] : null,
                    '_wc_average_rating' => $reviews['average'] > 0 ? (string)$reviews['average'] : '0',
                    '_wc_review_count' => (string)$reviews['count'],
                ],
                'categories' => $categoryMap[$pid] ?? [],
                'images' => $images,
            ];
        }

        return $normalized;
    }

    /**
     * Fetch categories for a set of product IDs.
     */
    private function getCategoriesForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT p2c.product_id, c.category_id as term_id, cd.name,
                   c.parent_id
            FROM {$this->table('product_to_category')} p2c
            JOIN {$this->table('category')} c ON p2c.category_id = c.category_id
            JOIN {$this->table('category_description')} cd
                ON c.category_id = cd.category_id AND cd.language_id = ?
            WHERE p2c.product_id IN ({$placeholders})
              AND c.status = 1
            ORDER BY cd.name ASC
        ");
        $stmt->execute(array_merge([$this->languageId], $ids));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['product_id']][] = [
                'id' => (int)$row['term_id'],
                'name' => $row['name'],
                'slug' => $this->generateSlug($row['name']),
            ];
        }

        return $map;
    }

    /**
     * Fetch additional images for a set of product IDs.
     */
    private function getImagesForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT product_id, image
            FROM {$this->table('product_image')}
            WHERE product_id IN ({$placeholders})
            ORDER BY sort_order ASC
        ");
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['product_id']][] = $row['image'];
        }

        return $map;
    }

    /**
     * Fetch SEO-friendly URL slugs for products.
     */
    private function getSeoUrlsForProducts(array $ids): array
    {
        // Detect SEO URL storage:
        // - OC4: seo_url with key/value columns
        // - OC3: seo_url with query column ('product_id=42')
        // - OC 2.3.x leftover: url_alias table (same shape as OC3 seo_url, no store/language)
        $seoTable = $this->table('seo_url');
        $hasStoreFilter = true;

        try {
            $cols = $this->db->query("SHOW COLUMNS FROM {$seoTable}")->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            $seoTable = $this->table('url_alias');
            try {
                $cols = $this->db->query("SHOW COLUMNS FROM {$seoTable}")->fetchAll(PDO::FETCH_COLUMN);
                $hasStoreFilter = false;
            } catch (PDOException $e2) {
                return [];
            }
        }

        $isOc3 = in_array('query', $cols) && !in_array('key', $cols);

        if ($isOc3) {
            // OC3 / url_alias format: query column contains 'product_id=123'
            $conditions = [];
            $params = $hasStoreFilter ? [$this->storeId, $this->languageId] : [];
            foreach ($ids as $id) {
                $conditions[] = '?';
                $params[] = 'product_id=' . (int)$id;
            }
            $inClause = implode(',', $conditions);

            $sql = "SELECT `query`, `keyword` FROM {$seoTable} WHERE ";
            if ($hasStoreFilter) {
                $sql .= "store_id = ? AND language_id = ? AND ";
            }
            $sql .= "`query` IN ({$inClause})";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);

            $map = [];
            foreach ($stmt->fetchAll() as $row) {
                if (preg_match('/product_id=(\d+)/', $row['query'], $m)) {
                    $map[(int)$m[1]] = $row['keyword'];
                }
            }
            return $map;
        }

        // OC4 format: key/value columns
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT `value`, `keyword`
            FROM {$seoTable}
            WHERE `key` = 'product_id'
              AND store_id = ?
              AND language_id = ?
              AND `value` IN ({$placeholders})
        ");
        $stmt->execute(array_merge([$this->storeId, $this->languageId], array_map('strval', $ids)));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['value']] = $row['keyword'];
        }

        return $map;
    }

    /**
     * Fetch active special/sale prices for products.
     * Returns the lowest active special price per product.
     * Supports both OC3 (product_special) and OC4 (product_discount with special flag).
     */
    private function getSpecialPricesForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // Try product_special first (OC3), fall back to product_discount (OC4)
        $specialTable = $this->table('product_special');
        $discountTable = $this->table('product_discount');

        try {
            $this->db->query("SELECT 1 FROM {$specialTable} LIMIT 0");
            $stmt = $this->db->prepare("
                SELECT product_id, MIN(price) as special_price
                FROM {$specialTable}
                WHERE product_id IN ({$placeholders})
                  AND (date_start = '0000-00-00' OR date_start <= CURDATE())
                  AND (date_end = '0000-00-00' OR date_end >= CURDATE())
                GROUP BY product_id
            ");
        } catch (PDOException $e) {
            $stmt = $this->db->prepare("
                SELECT product_id, MIN(price) as special_price
                FROM {$discountTable}
                WHERE product_id IN ({$placeholders})
                  AND special = 1
                  AND (date_start = '0000-00-00' OR date_start <= CURDATE())
                  AND (date_end = '0000-00-00' OR date_end >= CURDATE())
                GROUP BY product_id
            ");
        }
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['product_id']] = $row['special_price'];
        }

        return $map;
    }

    /**
     * Fetch review statistics (average rating, count) for products.
     */
    private function getReviewStatsForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT product_id, AVG(rating) as avg_rating, COUNT(*) as review_count
            FROM {$this->table('review')}
            WHERE product_id IN ({$placeholders})
              AND status = 1
            GROUP BY product_id
        ");
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['product_id']] = [
                'average' => round((float)$row['avg_rating'], 1),
                'count' => (int)$row['review_count'],
            ];
        }

        return $map;
    }

    /**
     * Load stock status names from database.
     */
    private function getStockStatusNames(): array
    {
        $stmt = $this->db->prepare("
            SELECT stock_status_id, name
            FROM {$this->table('stock_status')}
            WHERE language_id = :lang_id
        ");
        $stmt->execute([':lang_id' => $this->languageId]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['stock_status_id']] = $row['name'];
        }

        return $map;
    }

    /**
     * Map OpenCart stock status name to canonical availability string.
     */
    private function mapStockStatus(string $statusName): string
    {
        $lower = strtolower(trim($statusName));

        // Check config mapping first
        if (!empty($this->stockStatusMap)) {
            foreach ($this->stockStatusMap as $pattern => $canonical) {
                if ($lower === strtolower($pattern)) {
                    return $canonical;
                }
            }
        }

        // Default mapping based on common OpenCart stock status names
        if (strpos($lower, 'out') !== false) {
            return 'outofstock';
        }
        if (strpos($lower, 'pre') !== false) {
            return 'onbackorder';
        }

        // "In Stock", "2-3 Days", etc. all mean available
        return 'instock';
    }

    /**
     * Build full image URL from OpenCart relative path.
     */
    private function buildImageUrl(string $imagePath): ?string
    {
        if (empty($imagePath)) {
            return null;
        }

        if ($this->imageBaseUrl) {
            return $this->imageBaseUrl . '/image/' . $imagePath;
        }

        // Fallback: use api base_url
        $baseUrl = rtrim(Config::get('api.base_url', ''), '/');
        return $baseUrl . '/image/' . $imagePath;
    }

    /**
     * Generate a URL-friendly slug from a string.
     */
    private function generateSlug(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug);
        $slug = preg_replace('/[\s-]+/', '-', $slug);
        return trim($slug, '-');
    }

    /**
     * Build a nested category tree from flat category list.
     */
    private function buildCategoryTree(array $flat, int $parentId = 0): array
    {
        $tree = [];
        foreach ($flat as $cat) {
            if ((int)$cat['parent'] === $parentId) {
                $node = [
                    'id' => (int)$cat['id'],
                    'name' => $cat['name'],
                    'slug' => $cat['slug'],
                    'count' => (int)$cat['count'],
                ];
                $children = $this->buildCategoryTree($flat, (int)$cat['id']);
                if (!empty($children)) {
                    $node['children'] = $children;
                }
                $tree[] = $node;
            }
        }
        return $tree;
    }
}
