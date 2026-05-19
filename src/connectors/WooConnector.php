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
 * EcomAIBridge - WooCommerce Connector
 *
 * Reads product data directly from WordPress/WooCommerce database tables.
 * Tables used: posts, postmeta, terms, term_taxonomy, term_relationships.
 */

class WooConnector extends BaseConnector
{
    /** @var array WooCommerce-specific config */
    private $wooConfig;

    public function __construct(PDO $db, array $wooConfig)
    {
        $tablePrefix = $wooConfig['table_prefix'] ?? 'wp_';
        parent::__construct($db, $tablePrefix);
        $this->wooConfig = $wooConfig;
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
        $status = $filters['status'] ?? 'publish';

        $sql = "
            SELECT p.ID, p.post_title, p.post_content, p.post_excerpt,
                   p.post_name, p.post_status, p.post_date, p.post_modified
            FROM {$this->table('posts')} p
        ";
        $params = [];

        if ($category) {
            $sql .= "
                JOIN {$this->table('term_relationships')} tr ON p.ID = tr.object_id
                JOIN {$this->table('term_taxonomy')} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                JOIN {$this->table('terms')} t ON tt.term_id = t.term_id
            ";
        }

        $sql .= " WHERE p.post_type = 'product' AND p.post_status = :status";
        $params[':status'] = $status;

        if ($category) {
            $sql .= " AND tt.taxonomy = 'product_cat' AND (t.slug = :cat OR t.name = :cat_name)";
            $params[':cat'] = $category;
            $params[':cat_name'] = $category;
        }

        $sql .= " ORDER BY p.post_date DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $products = $stmt->fetchAll();
        return $this->enrichProducts($products);
    }

    /**
     * Get a single product by ID.
     */
    public function getProductById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT p.ID, p.post_title, p.post_content, p.post_excerpt,
                   p.post_name, p.post_status, p.post_date, p.post_modified
            FROM {$this->table('posts')} p
            WHERE p.ID = :id AND p.post_type = 'product' AND p.post_status = 'publish'
        ");
        $stmt->execute([':id' => $id]);
        $product = $stmt->fetch();

        if (!$product) {
            return null;
        }

        $enriched = $this->enrichProducts([$product]);
        return $enriched[0] ?? null;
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

        $postmetaTable          = $this->table('postmeta');
        $termRelationshipsTable = $this->table('term_relationships');
        $termTaxonomyTable      = $this->table('term_taxonomy');
        $termsTable             = $this->table('terms');

        $extraWhere    = [];
        $extraBindings = [];

        if ($minPrice !== null) {
            $extraWhere[] = "EXISTS (SELECT 1 FROM {$postmetaTable} pmp
                WHERE pmp.post_id = p.ID
                  AND pmp.meta_key = '_price'
                  AND pmp.meta_value != ''
                  AND CAST(pmp.meta_value AS DECIMAL(10,2)) >= :min_price)";
            $extraBindings[':min_price'] = $minPrice;
        }
        if ($maxPrice !== null) {
            $extraWhere[] = "EXISTS (SELECT 1 FROM {$postmetaTable} pmm
                WHERE pmm.post_id = p.ID
                  AND pmm.meta_key = '_price'
                  AND pmm.meta_value != ''
                  AND CAST(pmm.meta_value AS DECIMAL(10,2)) <= :max_price)";
            $extraBindings[':max_price'] = $maxPrice;
        }
        if ($excludeOutOfStock) {
            $extraWhere[] = "NOT EXISTS (SELECT 1 FROM {$postmetaTable} pms
                WHERE pms.post_id = p.ID
                  AND pms.meta_key = '_stock_status'
                  AND pms.meta_value = 'outofstock')";
        }
        if ($category !== null && $category !== '') {
            $extraWhere[] = "EXISTS (
                SELECT 1 FROM {$termRelationshipsTable} tr2
                JOIN {$termTaxonomyTable} tt2 ON tr2.term_taxonomy_id = tt2.term_taxonomy_id
                    AND tt2.taxonomy = 'product_cat'
                JOIN {$termsTable} t2 ON tt2.term_id = t2.term_id
                WHERE tr2.object_id = p.ID
                  AND (t2.name LIKE :category OR t2.slug LIKE :category)
            )";
            $extraBindings[':category'] = '%' . $category . '%';
        }

        $extraWhereSql = $extraWhere ? ' AND ' . implode(' AND ', $extraWhere) : '';

        $sql = "
            SELECT DISTINCT p.ID, p.post_title, p.post_content, p.post_excerpt,
                   p.post_name, p.post_status, p.post_date, p.post_modified
            FROM {$this->table('posts')} p
            LEFT JOIN {$postmetaTable} pm ON p.ID = pm.post_id AND pm.meta_key = '_sku'
            LEFT JOIN {$termRelationshipsTable} tr ON p.ID = tr.object_id
            LEFT JOIN {$termTaxonomyTable} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                AND tt.taxonomy = 'product_cat'
            LEFT JOIN {$termsTable} t ON tt.term_id = t.term_id
            WHERE p.post_type = 'product'
              AND p.post_status = 'publish'
              AND (
                  p.post_title LIKE :q1
                  OR p.post_content LIKE :q2
                  OR p.post_excerpt LIKE :q3
                  OR pm.meta_value LIKE :q4
                  OR t.name LIKE :q5
              )
              {$extraWhereSql}
            ORDER BY
                CASE WHEN p.post_title LIKE :q6 THEN 0 ELSE 1 END,
                p.post_title ASC
            LIMIT :limit
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':q1', $searchTerm);
        $stmt->bindValue(':q2', $searchTerm);
        $stmt->bindValue(':q3', $searchTerm);
        $stmt->bindValue(':q4', $searchTerm);
        $stmt->bindValue(':q5', $searchTerm);
        $stmt->bindValue(':q6', $searchTerm);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        foreach ($extraBindings as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->execute();

        $products = $stmt->fetchAll();
        return $this->enrichProducts($products);
    }

    /**
     * Get products by multiple IDs.
     */
    public function getProductsByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        // Sanitize IDs to integers
        $ids = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT p.ID, p.post_title, p.post_content, p.post_excerpt,
                   p.post_name, p.post_status, p.post_date, p.post_modified
            FROM {$this->table('posts')} p
            WHERE p.ID IN ({$placeholders})
              AND p.post_type = 'product'
              AND p.post_status = 'publish'
        ");
        $stmt->execute($ids);

        $products = $stmt->fetchAll();
        return $this->enrichProducts($products);
    }

    /**
     * Get category tree.
     */
    public function getCategories(): array
    {
        $stmt = $this->db->query("
            SELECT t.term_id as id, t.name, t.slug, tt.parent, tt.count
            FROM {$this->table('terms')} t
            JOIN {$this->table('term_taxonomy')} tt ON t.term_id = tt.term_id
            WHERE tt.taxonomy = 'product_cat'
            ORDER BY t.name ASC
        ");

        $flat = $stmt->fetchAll();
        return $this->buildCategoryTree($flat);
    }

    /**
     * Get connection and store status.
     */
    public function getStatus(): array
    {
        $stmt = $this->db->query("
            SELECT COUNT(*) as total
            FROM {$this->table('posts')}
            WHERE post_type = 'product' AND post_status = 'publish'
        ");
        $total = (int)$stmt->fetchColumn();

        return [
            'connected' => true,
            'product_count' => $total,
            'platform' => 'woocommerce',
            'table_prefix' => $this->tablePrefix,
        ];
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Enrich product rows with meta data, categories, and images.
     */
    private function enrichProducts(array $products): array
    {
        if (empty($products)) {
            return [];
        }

        $ids = array_column($products, 'ID');

        $metaMap = $this->getMetaForProducts($ids);
        $categoryMap = $this->getCategoriesForProducts($ids);
        $imageMap = $this->getImagesForProducts($ids, $metaMap);
        $typeMap = $this->getProductTypes($ids);

        foreach ($products as &$product) {
            $pid = $product['ID'];
            $meta = $metaMap[$pid] ?? [];

            $product['meta'] = $meta;
            $product['categories'] = $categoryMap[$pid] ?? [];
            $product['images'] = $imageMap[$pid] ?? [];
            $product['product_type'] = $typeMap[$pid] ?? 'simple';
        }

        return $products;
    }

    /**
     * Fetch meta values for a set of product IDs.
     */
    private function getMetaForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $metaKeys = [
            '_price', '_regular_price', '_sale_price',
            '_sku', '_stock_status', '_stock', '_manage_stock',
            '_weight', '_length', '_width', '_height',
            '_thumbnail_id', '_product_image_gallery',
            '_wc_average_rating', '_wc_review_count',
        ];
        $keyPlaceholders = implode(',', array_fill(0, count($metaKeys), '?'));

        $stmt = $this->db->prepare("
            SELECT post_id, meta_key, meta_value
            FROM {$this->table('postmeta')}
            WHERE post_id IN ({$placeholders})
              AND meta_key IN ({$keyPlaceholders})
        ");
        $stmt->execute(array_merge($ids, $metaKeys));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $pid = $row['post_id'];
            $key = $row['meta_key'];

            // _price can appear multiple times (for variable products) — take first
            if ($key === '_price' && isset($map[$pid][$key])) {
                continue;
            }
            $map[$pid][$key] = $row['meta_value'];
        }

        return $map;
    }

    /**
     * Fetch categories for a set of product IDs.
     */
    private function getCategoriesForProducts(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT tr.object_id as product_id, t.term_id, t.name, t.slug, tt.parent
            FROM {$this->table('term_relationships')} tr
            JOIN {$this->table('term_taxonomy')} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            JOIN {$this->table('terms')} t ON tt.term_id = t.term_id
            WHERE tr.object_id IN ({$placeholders})
              AND tt.taxonomy = 'product_cat'
            ORDER BY t.name ASC
        ");
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['product_id']][] = [
                'id' => (int)$row['term_id'],
                'name' => $row['name'],
                'slug' => $row['slug'],
            ];
        }

        return $map;
    }

    /**
     * Resolve image URLs from thumbnail IDs and gallery meta.
     */
    private function getImagesForProducts(array $ids, array $metaMap): array
    {
        // Collect all attachment IDs we need to resolve
        $attachmentIds = [];
        foreach ($ids as $pid) {
            $meta = $metaMap[$pid] ?? [];
            if (!empty($meta['_thumbnail_id'])) {
                $attachmentIds[] = (int)$meta['_thumbnail_id'];
            }
            if (!empty($meta['_product_image_gallery'])) {
                foreach (explode(',', $meta['_product_image_gallery']) as $aid) {
                    $aid = (int)trim($aid);
                    if ($aid > 0) {
                        $attachmentIds[] = $aid;
                    }
                }
            }
        }

        if (empty($attachmentIds)) {
            return [];
        }

        // Resolve attachment IDs to URLs
        $attachmentIds = array_unique($attachmentIds);
        $placeholders = implode(',', array_fill(0, count($attachmentIds), '?'));
        $stmt = $this->db->prepare("
            SELECT ID, guid FROM {$this->table('posts')} WHERE ID IN ({$placeholders})
        ");
        $stmt->execute(array_values($attachmentIds));

        $urlMap = [];
        foreach ($stmt->fetchAll() as $row) {
            $urlMap[$row['ID']] = $row['guid'];
        }

        // Build per-product image arrays
        $imageMap = [];
        foreach ($ids as $pid) {
            $meta = $metaMap[$pid] ?? [];
            $images = [];

            // Thumbnail first
            if (!empty($meta['_thumbnail_id']) && isset($urlMap[$meta['_thumbnail_id']])) {
                $images[] = $urlMap[$meta['_thumbnail_id']];
            }

            // Gallery images
            if (!empty($meta['_product_image_gallery'])) {
                foreach (explode(',', $meta['_product_image_gallery']) as $aid) {
                    $aid = (int)trim($aid);
                    if ($aid > 0 && isset($urlMap[$aid]) && !in_array($urlMap[$aid], $images)) {
                        $images[] = $urlMap[$aid];
                    }
                }
            }

            if (!empty($images)) {
                $imageMap[$pid] = $images;
            }
        }

        return $imageMap;
    }

    /**
     * Get product type (simple, variable, etc.) for a set of product IDs.
     */
    private function getProductTypes(array $ids): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->db->prepare("
            SELECT tr.object_id as product_id, t.slug
            FROM {$this->table('term_relationships')} tr
            JOIN {$this->table('term_taxonomy')} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            JOIN {$this->table('terms')} t ON tt.term_id = t.term_id
            WHERE tr.object_id IN ({$placeholders})
              AND tt.taxonomy = 'product_type'
        ");
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['product_id']] = $row['slug'];
        }

        return $map;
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
