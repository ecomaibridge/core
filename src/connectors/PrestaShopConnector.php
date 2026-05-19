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
 * EcomAIBridge - PrestaShop Connector
 *
 * Reads product data directly from PrestaShop database tables.
 * Tables used: product, product_lang, product_shop, image,
 *              category, category_lang, category_product,
 *              stock_available, specific_price, product_comment.
 *
 * Outputs data in the same normalized format as WooConnector so the
 * ProductTransformer works unchanged across platforms.
 */

class PrestaShopConnector extends BaseConnector
{
    /** @var array PrestaShop-specific config */
    private $psConfig;

    /** @var int Language ID for translations */
    private $languageId;

    /** @var int Shop ID for multi-shop support */
    private $shopId;

    /** @var string Base URL of the PrestaShop installation */
    private $baseUrl;

    /** @var string Image type name (e.g. "large_default") */
    private $imageType;

    public function __construct(PDO $db, array $psConfig)
    {
        $tablePrefix = $psConfig['table_prefix'] ?? 'ps_';
        parent::__construct($db, $tablePrefix);
        $this->psConfig  = $psConfig;
        $this->languageId = (int)($psConfig['language_id'] ?? 1);
        $this->shopId    = (int)($psConfig['shop_id'] ?? 1);
        $this->baseUrl   = rtrim($psConfig['base_url'] ?? '', '/');
        $this->imageType = $psConfig['image_type'] ?? 'large_default';
    }

    // =========================================================================
    // ConnectorInterface — public methods
    // =========================================================================

    public function getProducts(array $filters = []): array
    {
        $limit  = min(
            (int)($filters['limit']  ?? Config::get('api.pagination.default_limit', 50)),
            Config::get('api.pagination.max_limit', 100)
        );
        $offset   = max(0, (int)($filters['offset'] ?? 0));
        $category = $filters['category'] ?? null;
        $active   = ($filters['status'] ?? 'publish') === 'publish' ? 1 : 0;

        $sql = "
            SELECT p.id_product, p.reference, p.price,
                   p.width, p.height, p.depth AS length_val, p.weight,
                   p.active, p.date_add, p.date_upd, p.product_type,
                   p.out_of_stock AS oos_global,
                   pl.name, pl.description, pl.description_short, pl.link_rewrite
            FROM {$this->table('product')} p
            JOIN {$this->table('product_lang')} pl
                ON p.id_product = pl.id_product
               AND pl.id_lang = :lang_id
               AND pl.id_shop = :shop_id
            JOIN {$this->table('product_shop')} ps
                ON p.id_product = ps.id_product
               AND ps.id_shop = :shop_id2
        ";
        $params = [
            ':lang_id'  => $this->languageId,
            ':shop_id'  => $this->shopId,
            ':shop_id2' => $this->shopId,
        ];

        if ($category) {
            $sql .= "
                JOIN {$this->table('category_product')} cp ON p.id_product = cp.id_product
                JOIN {$this->table('category_lang')} cl
                    ON cp.id_category = cl.id_category
                   AND cl.id_lang = :cat_lang_id
                   AND cl.id_shop = :cat_shop_id
            ";
            $params[':cat_lang_id'] = $this->languageId;
            $params[':cat_shop_id'] = $this->shopId;
        }

        $sql .= " WHERE ps.active = :active";
        $params[':active'] = $active;

        if ($category) {
            $sql .= " AND cl.name = :cat_name";
            $params[':cat_name'] = $category;
        }

        $sql .= " GROUP BY p.id_product ORDER BY p.date_add DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $this->normalizeProducts($stmt->fetchAll());
    }

    public function getProductById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT p.id_product, p.reference, p.price,
                   p.width, p.height, p.depth AS length_val, p.weight,
                   p.active, p.date_add, p.date_upd, p.product_type,
                   p.out_of_stock AS oos_global,
                   pl.name, pl.description, pl.description_short, pl.link_rewrite
            FROM {$this->table('product')} p
            JOIN {$this->table('product_lang')} pl
                ON p.id_product = pl.id_product
               AND pl.id_lang = :lang_id
               AND pl.id_shop = :shop_id
            JOIN {$this->table('product_shop')} ps
                ON p.id_product = ps.id_product
               AND ps.id_shop = :shop_id2
            WHERE p.id_product = :id AND ps.active = 1
        ");
        $stmt->execute([
            ':id'       => $id,
            ':lang_id'  => $this->languageId,
            ':shop_id'  => $this->shopId,
            ':shop_id2' => $this->shopId,
        ]);
        $product = $stmt->fetch();

        if (!$product) {
            return null;
        }

        $normalized = $this->normalizeProducts([$product]);
        return $normalized[0] ?? null;
    }

    public function searchProducts(
        string $query,
        int $limit = 20,
        bool $excludeOutOfStock = true,
        ?float $minPrice = null,
        ?float $maxPrice = null,
        ?string $category = null
    ): array {
        $limit      = min($limit, Config::get('api.pagination.max_limit', 100));
        $searchTerm = '%' . $query . '%';

        $stockTable           = $this->table('stock_available');
        $categoryProductTable = $this->table('category_product');
        $categoryLangTable    = $this->table('category_lang');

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
            $extraWhere[] = "EXISTS (
                SELECT 1 FROM {$stockTable} sa
                WHERE sa.id_product = p.id_product
                  AND sa.id_product_attribute = 0
                  AND sa.quantity > 0
            )";
        }
        if ($category !== null && $category !== '') {
            $extraWhere[] = "EXISTS (
                SELECT 1 FROM {$categoryProductTable} cp
                JOIN {$categoryLangTable} cl
                    ON cp.id_category = cl.id_category
                   AND cl.id_lang = :cat_lang_id
                WHERE cp.id_product = p.id_product
                  AND (cl.name LIKE :category OR cl.link_rewrite LIKE :category)
            )";
            $extraBindings[':cat_lang_id'] = $this->languageId;
            $extraBindings[':category']    = '%' . $category . '%';
        }

        $extraWhereSql = $extraWhere ? ' AND ' . implode(' AND ', $extraWhere) : '';

        $sql = "
            SELECT DISTINCT p.id_product, p.reference, p.price,
                   p.width, p.height, p.depth AS length_val, p.weight,
                   p.active, p.date_add, p.date_upd, p.product_type,
                   p.out_of_stock AS oos_global,
                   pl.name, pl.description, pl.description_short, pl.link_rewrite
            FROM {$this->table('product')} p
            JOIN {$this->table('product_lang')} pl
                ON p.id_product = pl.id_product
               AND pl.id_lang = :lang_id
               AND pl.id_shop = :shop_id
            JOIN {$this->table('product_shop')} ps
                ON p.id_product = ps.id_product
               AND ps.id_shop = :shop_id2
            WHERE ps.active = 1
              AND (
                  pl.name             LIKE :q1
                  OR pl.description   LIKE :q2
                  OR pl.description_short LIKE :q3
                  OR p.reference      LIKE :q4
              )
              {$extraWhereSql}
            ORDER BY
                CASE WHEN pl.name LIKE :q5 THEN 0 ELSE 1 END,
                pl.name ASC
            LIMIT :limit
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':lang_id',  $this->languageId, PDO::PARAM_INT);
        $stmt->bindValue(':shop_id',  $this->shopId,     PDO::PARAM_INT);
        $stmt->bindValue(':shop_id2', $this->shopId,     PDO::PARAM_INT);
        $stmt->bindValue(':q1', $searchTerm);
        $stmt->bindValue(':q2', $searchTerm);
        $stmt->bindValue(':q3', $searchTerm);
        $stmt->bindValue(':q4', $searchTerm);
        $stmt->bindValue(':q5', $searchTerm);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        foreach ($extraBindings as $name => $value) {
            if ($name === ':cat_lang_id') {
                $stmt->bindValue($name, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($name, $value);
            }
        }
        $stmt->execute();

        return $this->normalizeProducts($stmt->fetchAll());
    }

    public function getProductsByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $ids         = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT DISTINCT p.id_product, p.reference, p.price,
                   p.width, p.height, p.depth AS length_val, p.weight,
                   p.active, p.date_add, p.date_upd, p.product_type,
                   p.out_of_stock AS oos_global,
                   pl.name, pl.description, pl.description_short, pl.link_rewrite
            FROM {$this->table('product')} p
            JOIN {$this->table('product_lang')} pl
                ON p.id_product = pl.id_product
               AND pl.id_lang = ?
               AND pl.id_shop = ?
            JOIN {$this->table('product_shop')} ps
                ON p.id_product = ps.id_product
               AND ps.id_shop = ?
            WHERE p.id_product IN ({$placeholders})
              AND ps.active = 1
        ");
        $stmt->execute(array_merge([$this->languageId, $this->shopId, $this->shopId], $ids));

        return $this->normalizeProducts($stmt->fetchAll());
    }

    public function getCategories(): array
    {
        $stmt = $this->db->prepare("
            SELECT c.id_category AS id, cl.name, cl.link_rewrite AS slug,
                   c.id_parent AS parent, c.active,
                   (SELECT COUNT(*) FROM {$this->table('category_product')} cp
                    WHERE cp.id_category = c.id_category) AS count
            FROM {$this->table('category')} c
            JOIN {$this->table('category_lang')} cl
                ON c.id_category = cl.id_category
               AND cl.id_lang = :lang_id
               AND cl.id_shop = :shop_id
            WHERE c.active = 1
              AND c.is_root_category = 0
              AND c.id_parent >= 2
            ORDER BY cl.name ASC
        ");
        $stmt->execute([':lang_id' => $this->languageId, ':shop_id' => $this->shopId]);

        $flat = $stmt->fetchAll();
        return $this->buildCategoryTree($flat);
    }

    public function getStatus(): array
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) AS total
            FROM {$this->table('product')} p
            JOIN {$this->table('product_shop')} ps
                ON p.id_product = ps.id_product AND ps.id_shop = :shop_id
            WHERE ps.active = 1
        ");
        $stmt->execute([':shop_id' => $this->shopId]);
        $total = (int)$stmt->fetchColumn();

        return [
            'connected'     => true,
            'product_count' => $total,
            'platform'      => 'prestashop',
            'table_prefix'  => $this->tablePrefix,
        ];
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Normalize PrestaShop product rows into the format ProductTransformer expects.
     */
    private function normalizeProducts(array $products): array
    {
        if (empty($products)) {
            return [];
        }

        $ids = array_column($products, 'id_product');

        $categoryMap = $this->getCategoriesForProducts($ids);
        $imageMap    = $this->getImagesForProducts($ids);
        $saleMap     = $this->getSalePricesForProducts($ids);
        $stockMap    = $this->getStockForProducts($ids);
        $reviewMap   = $this->getReviewStatsForProducts($ids);

        $normalized = [];
        foreach ($products as $product) {
            $pid      = (int)$product['id_product'];
            $price    = (float)$product['price'];
            $saleData = $saleMap[$pid] ?? null;
            $stock    = $stockMap[$pid] ?? ['quantity' => 0, 'out_of_stock' => 0];
            $reviews  = $reviewMap[$pid] ?? ['average' => 0, 'count' => 0];

            // Compute sale price
            $salePrice = null;
            if ($saleData) {
                if ($saleData['price'] >= 0) {
                    // Fixed price override
                    $salePrice = (float)$saleData['price'];
                } elseif ($saleData['reduction_type'] === 'percentage') {
                    $salePrice = round($price * (1 - (float)$saleData['reduction']), 6);
                } elseif ($saleData['reduction_type'] === 'amount') {
                    $salePrice = round($price - (float)$saleData['reduction'], 6);
                }
            }

            // Determine stock status
            $qty       = (int)$stock['quantity'];
            $oosPolicy = (int)$stock['out_of_stock'];
            if ($qty > 0) {
                $stockStatus = 'instock';
            } elseif ($oosPolicy === 1) {
                $stockStatus = 'onbackorder';
            } else {
                $stockStatus = 'outofstock';
            }

            // Images (cover first, then gallery)
            $images = $imageMap[$pid] ?? [];

            $linkRewrite = $product['link_rewrite'] ?? $this->generateSlug($product['name'] ?? '');
            $normalized[] = [
                'ID'            => $pid,
                'post_title'    => $product['name'] ?? '',
                'post_content'  => $product['description'] ?? '',
                'post_excerpt'  => $product['description_short'] ?? '',
                'post_name'     => $linkRewrite,
                'permalink'     => $this->baseUrl . '/index.php?id_product=' . $pid . '&controller=product',
                'post_status'   => $product['active'] == 1 ? 'publish' : 'draft',
                'post_date'     => $product['date_add'],
                'post_modified' => $product['date_upd'],
                'product_type'  => $this->mapProductType($product['product_type'] ?? ''),
                'meta' => [
                    '_price'           => $salePrice ?? $price,
                    '_regular_price'   => $price,
                    '_sale_price'      => $salePrice,
                    '_sku'             => $product['reference'] ?? '',
                    '_stock_status'    => $stockStatus,
                    '_stock'           => $qty,
                    '_manage_stock'    => 'yes',
                    '_weight'          => $product['weight'] > 0  ? (string)$product['weight']    : null,
                    '_length'          => $product['length_val'] > 0 ? (string)$product['length_val'] : null,
                    '_width'           => $product['width'] > 0   ? (string)$product['width']     : null,
                    '_height'          => $product['height'] > 0  ? (string)$product['height']    : null,
                    '_wc_average_rating' => $reviews['average'] > 0 ? (string)$reviews['average'] : '0',
                    '_wc_review_count'   => (string)$reviews['count'],
                ],
                'categories' => $categoryMap[$pid] ?? [],
                'images'     => $images,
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
            SELECT cp.id_product AS product_id, c.id_category AS term_id,
                   cl.name, cl.link_rewrite AS slug
            FROM {$this->table('category_product')} cp
            JOIN {$this->table('category')} c ON cp.id_category = c.id_category
            JOIN {$this->table('category_lang')} cl
                ON c.id_category = cl.id_category
               AND cl.id_lang = ?
               AND cl.id_shop = ?
            WHERE cp.id_product IN ({$placeholders})
              AND c.active = 1
              AND c.id_parent >= 2
            ORDER BY cl.name ASC
        ");
        $stmt->execute(array_merge([$this->languageId, $this->shopId], $ids));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['product_id']][] = [
                'id'   => (int)$row['term_id'],
                'name' => $row['name'],
                'slug' => $row['slug'] ?: $this->generateSlug($row['name']),
            ];
        }

        return $map;
    }

    /**
     * Fetch images for a set of product IDs.
     * Returns cover image first, then gallery images, as full URLs.
     */
    private function getImagesForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT id_product, id_image, cover
            FROM {$this->table('image')}
            WHERE id_product IN ({$placeholders})
            ORDER BY cover DESC, position ASC
        ");
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $url = $this->buildImageUrl((int)$row['id_image']);
            if ($url) {
                $map[$row['id_product']][] = $url;
            }
        }

        return $map;
    }

    /**
     * Fetch active sale/specific prices for products.
     * Returns the best (lowest effective) price per product for all customers.
     */
    private function getSalePricesForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // Only base product prices (not combinations), for all customers
        $stmt = $this->db->prepare("
            SELECT id_product, price, reduction, reduction_type
            FROM {$this->table('specific_price')}
            WHERE id_product IN ({$placeholders})
              AND id_product_attribute = 0
              AND id_customer = 0
              AND id_cart = 0
              AND from_quantity = 1
              AND (id_shop = 0 OR id_shop = ?)
              AND (`from` = '0000-00-00 00:00:00' OR `from` <= NOW())
              AND (`to`   = '0000-00-00 00:00:00' OR `to`   >= NOW())
            ORDER BY id_specific_price ASC
        ");
        $stmt->execute(array_merge($ids, [$this->shopId]));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $pid = (int)$row['id_product'];
            // Keep first match (lowest priority already sorted by id)
            if (!isset($map[$pid])) {
                $map[$pid] = [
                    'price'          => (float)$row['price'],
                    'reduction'      => (float)$row['reduction'],
                    'reduction_type' => $row['reduction_type'],
                ];
            }
        }

        return $map;
    }

    /**
     * Fetch stock quantity and out-of-stock policy for base products.
     */
    private function getStockForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT id_product, quantity, out_of_stock
            FROM {$this->table('stock_available')}
            WHERE id_product IN ({$placeholders})
              AND id_product_attribute = 0
              AND (id_shop = 0 OR id_shop = ?)
        ");
        $stmt->execute(array_merge($ids, [$this->shopId]));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $pid = (int)$row['id_product'];
            // Prefer shop-specific over global (id_shop > 0)
            if (!isset($map[$pid]) || $row['id_shop'] > 0) {
                $map[$pid] = [
                    'quantity'    => (int)$row['quantity'],
                    'out_of_stock' => (int)$row['out_of_stock'],
                ];
            }
        }

        return $map;
    }

    /**
     * Fetch review statistics for products.
     */
    private function getReviewStatsForProducts(array $ids): array
    {
        // Only if the product_comment table exists
        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            $stmt = $this->db->prepare("
                SELECT id_product, AVG(grade) AS avg_grade, COUNT(*) AS review_count
                FROM {$this->table('product_comment')}
                WHERE id_product IN ({$placeholders})
                  AND validate = 1
                  AND deleted = 0
                GROUP BY id_product
            ");
            $stmt->execute($ids);

            $map = [];
            foreach ($stmt->fetchAll() as $row) {
                $map[(int)$row['id_product']] = [
                    'average' => round((float)$row['avg_grade'], 1),
                    'count'   => (int)$row['review_count'],
                ];
            }

            return $map;
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Build PrestaShop image URL from image ID.
     *
     * PrestaShop stores images as: /img/p/{d1}/{d2}/{d3}/{id}-{type}.jpg
     * where d1, d2, d3 are the individual digits of the image ID.
     */
    private function buildImageUrl(int $imageId): ?string
    {
        if ($imageId <= 0) {
            return null;
        }

        $digits  = str_split((string)$imageId);
        $dirPath = implode('/', $digits);

        return $this->baseUrl . '/img/p/' . $dirPath . '/' . $imageId . '-' . $this->imageType . '.jpg';
    }

    /**
     * Map PrestaShop product_type to canonical type string.
     */
    private function mapProductType(string $type): string
    {
        switch ($type) {
            case 'combinations': return 'variable';
            case 'pack':         return 'grouped';
            case 'virtual':      return 'virtual';
            default:             return 'simple';
        }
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
     * Build a nested category tree from flat list.
     * PrestaShop root category is id=1, home is id=2 — we start from id_parent=2.
     */
    private function buildCategoryTree(array $flat, int $parentId = 2): array
    {
        $tree = [];
        foreach ($flat as $cat) {
            if ((int)$cat['parent'] === $parentId) {
                $node = [
                    'id'    => (int)$cat['id'],
                    'name'  => $cat['name'],
                    'slug'  => $cat['slug'],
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
