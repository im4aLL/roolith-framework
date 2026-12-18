<?php
namespace App\Core\Discovery;

/**
 * Builds an XML 1.0 sitemap from public routes, optional CMS content, and custom providers.
 */
final class SitemapBuilder
{
    public const MAX_URLS = 50000;

    /**
     * @param CmsContentProviderInterface $cmsProvider Optional CMS content source.
     */
    public function __construct(
        private readonly CmsContentProviderInterface $cmsProvider = new CmsContentProvider()
    ) {}

    /**
     * Build the sitemap.xml body.
     *
     * @param array<int, array<string, mixed>> $routes Router route list.
     * @param DiscoveryConfig $config Discovery configuration.
     * @return string XML 1.0 sitemap string.
     */
    public function build(array $routes, DiscoveryConfig $config): string
    {
        $entries = [];
        $seen = [];

        foreach (DiscoveryRouteFilter::collectPublicPaths($routes, $config) as $path) {
            $loc = DiscoveryRouteFilter::toAbsoluteUrl($path, $config->baseUrl());
            $this->_appendEntry($entries, $seen, ['loc' => $loc]);
        }

        if ($this->cmsProvider->isAvailable()) {
            $this->_collectCmsEntries($entries, $seen, $config);
        }

        $this->_collectCustomEntries($entries, $seen, $config->baseUrl());

        return $this->_renderXml($entries);
    }

    /**
     * Collect published CMS pages, blog posts, and categories.
     *
     * @param array<int, array{loc: string, lastmod?: string, changefreq?: string, priority?: string}> $entries Accumulated entries.
     * @param array<string, bool> $seen Seen URL map.
     * @param DiscoveryConfig $config Discovery configuration.
     * @return void
     */
    private function _collectCmsEntries(array &$entries, array &$seen, DiscoveryConfig $config): void
    {
        $baseUrl = $config->baseUrl();

        foreach ($this->cmsProvider->getPublishedPages() as $page) {
            $path = '/' . ltrim($page['slug'], '/');

            if (DiscoveryRouteFilter::isExcludedPath($path, $config)) {
                continue;
            }

            $entry = ['loc' => DiscoveryRouteFilter::toAbsoluteUrl($path, $baseUrl)];
            $lastmod = $this->_formatLastmod($page['updated_at']);

            if ($lastmod !== null) {
                $entry['lastmod'] = $lastmod;
            }

            $this->_appendEntry($entries, $seen, $entry);
        }

        foreach ($this->cmsProvider->getPublishedBlogs() as $blog) {
            $path = '/blog/' . ltrim($blog['slug'], '/');

            if (DiscoveryRouteFilter::isExcludedPath($path, $config)) {
                continue;
            }

            $entry = ['loc' => DiscoveryRouteFilter::toAbsoluteUrl($path, $baseUrl)];
            $lastmod = $this->_formatLastmod($blog['updated_at']);

            if ($lastmod !== null) {
                $entry['lastmod'] = $lastmod;
            }

            $this->_appendEntry($entries, $seen, $entry);
        }

        foreach ($this->cmsProvider->getCategories() as $category) {
            $path = '/categories/' . ltrim($category['slug'], '/');

            if (DiscoveryRouteFilter::isExcludedPath($path, $config)) {
                continue;
            }

            $entry = ['loc' => DiscoveryRouteFilter::toAbsoluteUrl($path, $baseUrl)];
            $lastmod = $this->_formatLastmod($category['updated_at']);

            if ($lastmod !== null) {
                $entry['lastmod'] = $lastmod;
            }

            $this->_appendEntry($entries, $seen, $entry);
        }
    }

    /**
     * Collect URL entries from registered DiscoveryRegistry sitemap providers.
     *
     * @param array<int, array{loc: string, lastmod?: string, changefreq?: string, priority?: string}> $entries Accumulated entries.
     * @param array<string, bool> $seen Seen URL map.
     * @param string $baseUrl Normalized base URL.
     * @return void
     */
    private function _collectCustomEntries(array &$entries, array &$seen, string $baseUrl): void
    {
        foreach (DiscoveryRegistry::sitemapProviders() as $provider) {
            $customItems = $provider();

            if (!is_iterable($customItems)) {
                continue;
            }

            foreach ($customItems as $item) {
                if (!is_array($item) || !isset($item['loc']) || !is_string($item['loc']) || trim($item['loc']) === '') {
                    continue;
                }

                $entry = ['loc' => DiscoveryRouteFilter::toAbsoluteUrl(trim($item['loc']), $baseUrl)];

                if (isset($item['lastmod']) && is_string($item['lastmod']) && trim($item['lastmod']) !== '') {
                    $formatted = $this->_formatLastmod($item['lastmod']);

                    if ($formatted !== null) {
                        $entry['lastmod'] = $formatted;
                    }
                }

                if (isset($item['changefreq']) && is_string($item['changefreq']) && trim($item['changefreq']) !== '') {
                    $entry['changefreq'] = trim($item['changefreq']);
                }

                if (isset($item['priority']) && (is_string($item['priority']) || is_int($item['priority']) || is_float($item['priority']))) {
                    $priority = trim((string) $item['priority']);

                    if ($priority !== '') {
                        $entry['priority'] = $priority;
                    }
                }

                $this->_appendEntry($entries, $seen, $entry);
            }
        }
    }

    /**
     * Append a deduplicated entry while enforcing the 50,000 URL protocol cap.
     *
     * @param array<int, array{loc: string, lastmod?: string, changefreq?: string, priority?: string}> $entries Accumulated entries.
     * @param array<string, bool> $seen Seen URL map.
     * @param array{loc: string, lastmod?: string, changefreq?: string, priority?: string} $entry Entry to add.
     * @return void
     */
    private function _appendEntry(array &$entries, array &$seen, array $entry): void
    {
        if (count($entries) >= self::MAX_URLS) {
            return;
        }

        $loc = $entry['loc'];

        if ($loc === '' || isset($seen[$loc])) {
            return;
        }

        $seen[$loc] = true;
        $entries[] = $entry;
    }

    /**
     * Render entries as valid Sitemaps 0.9 XML.
     *
     * @param array<int, array{loc: string, lastmod?: string, changefreq?: string, priority?: string}> $entries Sitemap entries.
     * @return string
     */
    private function _renderXml(array $entries): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

        foreach ($entries as $entry) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . $this->_escapeXml($entry['loc']) . "</loc>\n";

            if (isset($entry['lastmod'])) {
                $xml .= '    <lastmod>' . $this->_escapeXml($entry['lastmod']) . "</lastmod>\n";
            }

            if (isset($entry['changefreq'])) {
                $xml .= '    <changefreq>' . $this->_escapeXml($entry['changefreq']) . "</changefreq>\n";
            }

            if (isset($entry['priority'])) {
                $xml .= '    <priority>' . $this->_escapeXml($entry['priority']) . "</priority>\n";
            }

            $xml .= "  </url>\n";
        }

        $xml .= "</urlset>\n";

        return $xml;
    }

    /**
     * Format a timestamp string as W3C/ISO-8601 date-time.
     *
     * @param string|null $raw Raw date string.
     * @return string|null
     */
    private function _formatLastmod(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $timestamp = strtotime($raw);

        if ($timestamp === false) {
            return null;
        }

        return date('c', $timestamp);
    }

    /**
     * Escape a string for safe inclusion inside XML tags.
     *
     * @param string $value Raw value.
     * @return string
     */
    private function _escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
