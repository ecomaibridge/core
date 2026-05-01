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
 * EcomAIBridge - Transformer Interface
 *
 * Transforms raw platform data into canonical AI-optimized schema.
 */

interface TransformerInterface
{
    /**
     * Transform a single product from raw platform data to canonical schema.
     *
     * @param array $raw Raw product data from connector
     * @param string $mode Response mode: full | summary | compact
     * @return array Canonical product schema
     */
    public function transform(array $raw, string $mode = 'full'): array;

    /**
     * Transform a batch of products.
     *
     * @param array $rawProducts Array of raw product data
     * @param string $mode Response mode
     * @return array Array of canonical product schemas
     */
    public function transformBatch(array $rawProducts, string $mode = 'full'): array;
}
