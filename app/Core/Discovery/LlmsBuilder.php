<?php
namespace App\Core\Discovery;

use App\Core\OpenApi\OpenApiConfig;

/**
 * Generates an llmstxt.org-formatted Markdown summary of the application.
 */
final class LlmsBuilder
{
    /**
     * @param CmsContentProviderInterface $cmsProvider Optional CMS content source.
     */
    public function __construct(
        private readonly CmsContentProviderInterface $cmsProvider = new CmsContentProvider()
    ) {}

    /**
     * Build the llms.txt Markdown body.
     *
     * @param array<int, array<string, mixed>> $routes Router route list.
     * @param DiscoveryConfig $config Discovery configuration.
     * @return string Markdown document.
     */
    public function build(array $routes, DiscoveryConfig $config): string
    {
        $cmsAvailable = $this->cmsProvider->isAvailable();
        $cmsMeta = $cmsAvailable ? $this->cmsProvider->getSiteMetadata() : ['title' => null, 'description' => null];

        $siteName = $config->hasExplicitSiteName()
            ? $config->llmsSiteName()
            : ($cmsMeta['title'] ?? $config->llmsSiteName());

        $description = $config->llmsDescription() !== ''
            ? $config->llmsDescription()
            : ($cmsMeta['description'] ?? '');

        $lines = ['# ' . $this->_sanitizeText($siteName)];

        if ($description !== '') {
            $lines[] = '';
            $lines[] = '> ' . $this->_sanitizeText($description);
        }

        $pageItems = $this->_collectPageItems($routes, $config, $cmsAvailable);

        if ($pageItems !== []) {
            $this->_appendSection($lines, 'Pages', $pageItems, $config->baseUrl());
        }

        if ($cmsAvailable) {
            $blogItems = $this->_collectBlogItems($config);

            if ($blogItems !== []) {
                $this->_appendSection($lines, 'Blog', $blogItems, $config->baseUrl());
            }

            $categoryItems = $this->_collectCategoryItems($config);

            if ($categoryItems !== []) {
                $this->_appendSection($lines, 'Categories', $categoryItems, $config->baseUrl());
            }
        }

        foreach ($config->llmsSections() as $sectionTitle => $items) {
            $this->_appendSection($lines, $sectionTitle, $items, $config->baseUrl());
        }

        foreach (DiscoveryRegistry::llmsSections() as $section) {
            $rawItems = is_callable($section['items']) ? ($section['items'])() : $section['items'];

            if (is_array($rawItems) && $rawItems !== []) {
                $this->_appendSection($lines, $section['title'], $rawItems, $config->baseUrl());
            }
        }

        $optionalItems = $this->_collectOptionalItems($config);

        if ($optionalItems !== []) {
            $this->_appendSection($lines, 'Optional', $optionalItems, $config->baseUrl());
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Collect public static routes and published CMS pages for the Pages section.
     *
     * @param array<int, array<string, mixed>> $routes Router route list.
     * @param DiscoveryConfig $config Discovery configuration.
     * @param bool $cmsAvailable Whether CMS content is available.
     * @return array<int, array{title: string, url: string}>
     */
    private function _collectPageItems(array $routes, DiscoveryConfig $config, bool $cmsAvailable): array
    {
        $items = [];
        $seen = [];

        foreach (DiscoveryRouteFilter::collectPublicPaths($routes, $config) as $path) {
            $url = DiscoveryRouteFilter::toAbsoluteUrl($path, $config->baseUrl());

            if (isset($seen[$url])) {
                continue;
            }

            $seen[$url] = true;
            $items[] = [
                'title' => $this->_titleFromPath($path),
                'url' => $url,
            ];
        }

        if ($cmsAvailable) {
            foreach ($this->cmsProvider->getPublishedPages() as $page) {
                $path = '/' . ltrim($page['slug'], '/');

                if (DiscoveryRouteFilter::isExcludedPath($path, $config)) {
                    continue;
                }

                $url = DiscoveryRouteFilter::toAbsoluteUrl($path, $config->baseUrl());

                if (isset($seen[$url])) {
                    continue;
                }

                $seen[$url] = true;
                $items[] = [
                    'title' => $page['title'],
                    'url' => $url,
                ];
            }
        }

        return $items;
    }

    /**
     * Collect published CMS blog entries.
     *
     * @param DiscoveryConfig $config Discovery configuration.
     * @return array<int, array{title: string, url: string}>
     */
    private function _collectBlogItems(DiscoveryConfig $config): array
    {
        $items = [];

        foreach ($this->cmsProvider->getPublishedBlogs() as $blog) {
            $path = '/blog/' . ltrim($blog['slug'], '/');

            if (DiscoveryRouteFilter::isExcludedPath($path, $config)) {
                continue;
            }

            $items[] = [
                'title' => $blog['title'],
                'url' => $path,
            ];
        }

        return $items;
    }

    /**
     * Collect CMS category entries.
     *
     * @param DiscoveryConfig $config Discovery configuration.
     * @return array<int, array{title: string, url: string}>
     */
    private function _collectCategoryItems(DiscoveryConfig $config): array
    {
        $items = [];

        foreach ($this->cmsProvider->getCategories() as $category) {
            $path = '/categories/' . ltrim($category['slug'], '/');

            if (DiscoveryRouteFilter::isExcludedPath($path, $config)) {
                continue;
            }

            $items[] = [
                'title' => $category['name'],
                'url' => $path,
            ];
        }

        return $items;
    }

    /**
     * Collect machine-readable discovery links for the Optional section.
     *
     * @param DiscoveryConfig $config Discovery configuration.
     * @return array<int, array{title: string, url: string, description: string}>
     */
    private function _collectOptionalItems(DiscoveryConfig $config): array
    {
        $items = [];

        if ($config->isSitemapEnabled()) {
            $items[] = [
                'title' => 'Sitemap',
                'url' => '/sitemap.xml',
                'description' => 'XML sitemap of public pages',
            ];
        }

        $openApiConfig = OpenApiConfig::fromEnvironment();

        if ($openApiConfig->isEnabled()) {
            $items[] = [
                'title' => 'OpenAPI Specification',
                'url' => $openApiConfig->specPath(),
                'description' => 'Machine-readable API specification',
            ];
        }

        return $items;
    }

    /**
     * Append a Markdown H2 section and its bullet links.
     *
     * @param array<int, string> $lines Output lines buffer.
     * @param string $title Section heading.
     * @param array<int|string, mixed> $items Section items.
     * @param string $baseUrl Normalized base URL.
     * @return void
     */
    private function _appendSection(array &$lines, string $title, array $items, string $baseUrl): void
    {
        $cleanTitle = $this->_sanitizeText($title);

        if ($cleanTitle === '') {
            return;
        }

        $rendered = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $itemTitle = isset($item['title']) && is_string($item['title']) ? $this->_sanitizeText($item['title']) : '';
            $itemUrl = isset($item['url']) && is_string($item['url']) ? $this->_sanitizeText($item['url']) : '';

            if ($itemTitle === '' || $itemUrl === '') {
                continue;
            }

            $resolvedUrl = DiscoveryRouteFilter::toAbsoluteUrl($itemUrl, $baseUrl);
            $line = '- [' . $itemTitle . '](' . $resolvedUrl . ')';

            if (isset($item['description']) && is_string($item['description'])) {
                $desc = $this->_sanitizeText($item['description']);

                if ($desc !== '') {
                    $line .= ': ' . $desc;
                }
            }

            $rendered[] = $line;
        }

        if ($rendered === []) {
            return;
        }

        $lines[] = '';
        $lines[] = '## ' . $cleanTitle;
        $lines[] = '';

        foreach ($rendered as $line) {
            $lines[] = $line;
        }
    }

    /**
     * Derive a human-readable link title from a route path.
     *
     * @param string $path Normalized route path.
     * @return string
     */
    private function _titleFromPath(string $path): string
    {
        if ($path === '/') {
            return 'Home';
        }

        $segment = trim($path, '/');

        return ucwords(str_replace(['-', '_', '/'], [' ', ' ', ' / '], $segment));
    }

    /**
     * Strip CR/LF and null bytes from Markdown text.
     *
     * @param string $value Raw text.
     * @return string
     */
    private function _sanitizeText(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }
}
