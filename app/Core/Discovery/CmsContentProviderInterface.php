<?php
namespace App\Core\Discovery;

/**
 * Contract for optional CMS content discovery sources.
 */
interface CmsContentProviderInterface
{
    /**
     * Determine whether CMS content enrichment is active and database-backed.
     *
     * @return bool
     */
    public function isAvailable(): bool;

    /**
     * Fetch published CMS pages (type = 'page').
     *
     * @return array<int, array{title: string, slug: string, updated_at: ?string}>
     */
    public function getPublishedPages(): array;

    /**
     * Fetch published CMS blog posts (type = 'blog').
     *
     * @return array<int, array{title: string, slug: string, updated_at: ?string}>
     */
    public function getPublishedBlogs(): array;

    /**
     * Fetch CMS categories.
     *
     * @return array<int, array{name: string, slug: string, updated_at: ?string}>
     */
    public function getCategories(): array;

    /**
     * Fetch optional site title and description from CMS settings.
     *
     * @return array{title: ?string, description: ?string}
     */
    public function getSiteMetadata(): array;
}
