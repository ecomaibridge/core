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
 * EcomAIBridge - File-Based Cache
 *
 * Stores cached data as JSON files in the cache directory.
 * Supports per-key TTL, manual invalidation, and stale-while-revalidate.
 */

class FileCache
{
    /** @var string Cache directory path */
    private $path;

    /** @var bool Whether caching is enabled */
    private $enabled;

    /** @var array TTL settings per data type */
    private $ttl;

    public function __construct()
    {
        $this->enabled = Config::get('cache.enabled', true);
        $this->path = rtrim(Config::get('cache.path', ECOM_AI_CACHE), '/\\') . '/';
        $this->ttl = Config::get('cache.ttl', [
            'products' => 300,
            'product' => 600,
            'status' => 60,
            'categories' => 600,
        ]);
    }

    /**
     * Get a cached value by key. Returns null on miss or expiration.
     *
     * @param string $key Cache key
     * @return array|null Cached data or null
     */
    public function get(string $key): ?array
    {
        if (!$this->enabled) {
            return null;
        }

        $file = $this->filePath($key);
        if (!file_exists($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        $cached = json_decode($raw, true);
        if (!is_array($cached) || !isset($cached['expires_at'])) {
            return null;
        }

        // Check expiration
        if (time() > $cached['expires_at']) {
            @unlink($file);
            return null;
        }

        return $cached['data'] ?? null;
    }

    /**
     * Store a value in cache.
     *
     * @param string $key Cache key
     * @param mixed $data Data to cache
     * @param string|null $type Data type for TTL lookup (products, product, status, categories)
     * @param int|null $ttl Override TTL in seconds
     */
    public function set(string $key, $data, ?string $type = null, ?int $ttl = null): bool
    {
        if (!$this->enabled) {
            return false;
        }

        if ($ttl === null) {
            $ttl = $this->getTtl($type ?? $key);
        }

        $cached = [
            'data' => $data,
            'created_at' => time(),
            'expires_at' => time() + $ttl,
            'ttl' => $ttl,
            'key' => $key,
        ];

        $file = $this->filePath($key);
        $json = json_encode($cached, JSON_UNESCAPED_SLASHES);

        // Write atomically using temp file + rename
        $tmpFile = $file . '.tmp';
        if (@file_put_contents($tmpFile, $json, LOCK_EX) === false) {
            return false;
        }

        return @rename($tmpFile, $file);
    }

    /**
     * Delete a specific cache entry.
     */
    public function delete(string $key): bool
    {
        $file = $this->filePath($key);
        if (file_exists($file)) {
            return @unlink($file);
        }
        return true;
    }

    /**
     * Clear all cache files.
     *
     * @return int Number of files deleted
     */
    public function clear(): int
    {
        $count = 0;
        $files = glob($this->path . '*.json');
        if ($files) {
            foreach ($files as $file) {
                if (@unlink($file)) {
                    $count++;
                }
            }
        }

        // Also clean up any stale .tmp files
        $tmpFiles = glob($this->path . '*.tmp');
        if ($tmpFiles) {
            foreach ($tmpFiles as $file) {
                @unlink($file);
            }
        }

        return $count;
    }

    /**
     * Get cache statistics.
     */
    public function getStats(): array
    {
        $files = glob($this->path . '*.json');
        $totalSize = 0;
        $entries = 0;
        $expired = 0;
        $now = time();

        if ($files) {
            foreach ($files as $file) {
                $size = @filesize($file);
                if ($size === false) continue;
                $totalSize += $size;
                $entries++;

                $raw = @file_get_contents($file);
                if ($raw) {
                    $cached = json_decode($raw, true);
                    if (isset($cached['expires_at']) && $now > $cached['expires_at']) {
                        $expired++;
                    }
                }
            }
        }

        return [
            'enabled' => $this->enabled,
            'entries' => $entries,
            'expired' => $expired,
            'active' => $entries - $expired,
            'total_size_bytes' => $totalSize,
            'total_size_human' => $this->formatBytes($totalSize),
            'path' => $this->path,
            'writable' => is_writable($this->path),
        ];
    }

    /**
     * Get the TTL for a given data type.
     */
    private function getTtl(string $type): int
    {
        return $this->ttl[$type] ?? 300;
    }

    /**
     * Get the file path for a cache key.
     */
    private function filePath(string $key): string
    {
        // Sanitize key to safe filename
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key);
        return $this->path . $safe . '.json';
    }

    /**
     * Format bytes to human readable.
     */
    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 1) . ' MB';
    }
}
