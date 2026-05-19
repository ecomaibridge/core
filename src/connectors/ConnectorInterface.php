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
 * EcomAIBridge - Connector Interface
 *
 * All platform connectors must implement this interface.
 * Phase 1: Read operations only.
 */

interface ConnectorInterface
{
    /**
     * Get a list of products with optional filters.
     *
     * @param array $filters Optional filters: limit, offset, category, search, status
     * @return array Raw product rows from the platform
     */
    public function getProducts(array $filters = []): array;

    /**
     * Get a single product by ID.
     *
     * @return array|null Raw product data or null if not found
     */
    public function getProductById(int $id): ?array;

    /**
     * Search products by query string with optional filters.
     *
     * Filter args are passed through from the LLM tool call so customers can ask
     * things like "jackets under $100" and the connector applies the constraints
     * at the database layer. Null/missing filters apply no restriction.
     *
     * @param string      $query             Keyword(s) to search for.
     * @param int         $limit             Max number of rows to return.
     * @param bool        $excludeOutOfStock When true, omit products with no stock (default true).
     * @param float|null  $minPrice          Inclusive lower price bound, or null for no lower bound.
     * @param float|null  $maxPrice          Inclusive upper price bound, or null for no upper bound.
     * @param string|null $category          Category name or slug to restrict to, or null for no restriction.
     * @return array Matching raw product rows.
     */
    public function searchProducts(
        string $query,
        int $limit = 20,
        bool $excludeOutOfStock = true,
        ?float $minPrice = null,
        ?float $maxPrice = null,
        ?string $category = null
    ): array;

    /**
     * Get products by multiple IDs (batch).
     *
     * @param int[] $ids
     * @return array Raw product rows keyed by ID
     */
    public function getProductsByIds(array $ids): array;

    /**
     * Get category tree.
     *
     * @return array Categories with hierarchy
     */
    public function getCategories(): array;

    /**
     * Get system/connection status.
     *
     * @return array Status information
     */
    public function getStatus(): array;

    /**
     * Test that the database connection is working.
     */
    public function testConnection(): bool;
}
