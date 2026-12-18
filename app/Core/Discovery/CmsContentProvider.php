<?php
namespace App\Core\Discovery;

use App\Core\Log;
use Roolith\Configuration\Config;
use Throwable;

/**
 * Optional database-backed CMS content provider for sitemap.xml and llms.txt.
 */
final class CmsContentProvider implements CmsContentProviderInterface
{
    /**
     * @param bool|null $cmsEnabled Optional override for APP_ENABLE_CMS (useful in tests).
     */
    public function __construct(
        private readonly ?bool $cmsEnabled = null
    ) {}

    /**
     * Determine whether CMS mode is enabled and a database config is present.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        $enabled = $this->cmsEnabled ?? (defined('APP_ENABLE_CMS') && APP_ENABLE_CMS);

        if (!$enabled) {
            return false;
        }

        try {
            $database = Config::get('database');

            return is_array($database) && $database !== [];
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Fetch published CMS pages (type = 'page').
     *
     * @return array<int, array{title: string, slug: string, updated_at: ?string}>
     */
    public function getPublishedPages(): array
    {
        return $this->_fetchPagesByType('page');
    }

    /**
     * Fetch published CMS blog posts (type = 'blog').
     *
     * @return array<int, array{title: string, slug: string, updated_at: ?string}>
     */
    public function getPublishedBlogs(): array
    {
        return $this->_fetchPagesByType('blog');
    }

    /**
     * Fetch CMS categories.
     *
     * @return array<int, array{name: string, slug: string, updated_at: ?string}>
     */
    public function getCategories(): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        try {
            $orm = $this->_resolveOrm('App\\Models\\Content\\Category');

            if (!is_object($orm) || !method_exists($orm, 'get')) {
                return [];
            }

            $rows = $orm->get();
        } catch (Throwable $e) {
            Log::warning('discovery cms category query failed', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 300),
            ]);

            return [];
        }

        $categories = [];

        foreach ($rows as $row) {
            $slug = $this->_extractString($row, 'slug');

            if ($slug === '') {
                continue;
            }

            $name = $this->_extractString($row, 'name');
            $updatedAt = $this->_extractNullableString($row, 'updated_at');

            $categories[] = [
                'name' => $name !== '' ? $name : $slug,
                'slug' => $slug,
                'updated_at' => $updatedAt,
            ];
        }

        return $categories;
    }

    /**
     * Fetch optional site title and description from CMS settings.
     *
     * @return array{title: ?string, description: ?string}
     */
    public function getSiteMetadata(): array
    {
        if (!$this->isAvailable()) {
            return ['title' => null, 'description' => null];
        }

        try {
            $orm = $this->_resolveOrm('App\\Models\\Content\\SiteSettings');

            if (!is_object($orm) || !method_exists($orm, 'get')) {
                return ['title' => null, 'description' => null];
            }

            $rows = $orm->get();
        } catch (Throwable $e) {
            Log::warning('discovery cms settings query failed', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 300),
            ]);

            return ['title' => null, 'description' => null];
        }

        $map = [];

        foreach ($rows as $row) {
            $item = $this->_extractString($row, 'item');
            $value = $this->_extractString($row, 'value');

            if ($item !== '' && $value !== '') {
                $map[strtolower($item)] = $value;
            }
        }

        $title = $map['site_title'] ?? $map['site_name'] ?? $map['title'] ?? null;
        $description = $map['site_description'] ?? $map['meta_description'] ?? $map['description'] ?? null;

        return [
            'title' => $title,
            'description' => $description,
        ];
    }

    /**
     * Query published rows from the pages table filtered by type.
     *
     * @param string $type Page type ('page' or 'blog').
     * @return array<int, array{title: string, slug: string, updated_at: ?string}>
     */
    private function _fetchPagesByType(string $type): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        try {
            $orm = $this->_resolveOrm('App\\Models\\Content\\Page');

            if (!is_object($orm) || !method_exists($orm, 'where')) {
                return [];
            }

            $rows = $orm
                ->where('status', 'published')
                ->where('type', $type)
                ->get();
        } catch (Throwable $e) {
            Log::warning('discovery cms page query failed', [
                'type' => $type,
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 300),
            ]);

            return [];
        }

        $pages = [];

        foreach ($rows as $row) {
            $slug = $this->_extractString($row, 'slug');

            if ($slug === '') {
                continue;
            }

            $title = $this->_extractString($row, 'title');
            $updatedAt = $this->_extractNullableString($row, 'updated_at');

            $pages[] = [
                'title' => $title !== '' ? $title : $slug,
                'slug' => $slug,
                'updated_at' => $updatedAt,
            ];
        }

        return $pages;
    }

    /**
     * Resolve an ORM query builder for an optional CMS model class.
     *
     * @param string $modelClass Fully qualified model class name.
     * @return mixed
     */
    private function _resolveOrm(string $modelClass): mixed
    {
        if (!class_exists($modelClass) || !method_exists($modelClass, 'orm')) {
            return null;
        }

        return $modelClass::orm();
    }

    /**
     * Extract a trimmed string field from an object or array row.
     *
     * @param mixed $row Database row.
     * @param string $field Field name.
     * @return string
     */
    private function _extractString(mixed $row, string $field): string
    {
        $value = $this->_extractNullableString($row, $field);

        return $value ?? '';
    }

    /**
     * Extract a trimmed nullable string field from an object or array row.
     *
     * @param mixed $row Database row.
     * @param string $field Field name.
     * @return string|null
     */
    private function _extractNullableString(mixed $row, string $field): ?string
    {
        $raw = null;

        if (is_object($row) && isset($row->{$field})) {
            $raw = $row->{$field};
        } elseif (is_array($row) && isset($row[$field])) {
            $raw = $row[$field];
        }

        if (!is_string($raw) && !is_int($raw) && !is_float($raw)) {
            return null;
        }

        $trimmed = trim((string) $raw);

        return $trimmed === '' ? null : $trimmed;
    }
}
