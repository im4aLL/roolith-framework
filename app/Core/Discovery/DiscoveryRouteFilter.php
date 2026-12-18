<?php
namespace App\Core\Discovery;

use App\Core\OpenApi\OpenApiConfig;

/**
 * Filters public static GET routes and normalizes discovery URLs.
 */
final class DiscoveryRouteFilter
{
    /**
     * Collect normalized paths for all eligible public static GET routes.
     *
     * @param array<int, array<string, mixed>> $routes Router route list.
     * @param DiscoveryConfig $config Discovery configuration.
     * @return array<int, string>
     */
    public static function collectPublicPaths(array $routes, DiscoveryConfig $config): array
    {
        $openApiConfig = OpenApiConfig::fromEnvironment();
        $paths = [];

        foreach ($routes as $route) {
            if (!self::isPublicStaticGetRoute($route, $config, $openApiConfig)) {
                continue;
            }

            $paths[] = self::normalizePath((string) $route['path']);
        }

        return $paths;
    }

    /**
     * Determine whether a route entry is a public, unparameterized GET route.
     *
     * @param array<string, mixed> $route Single route entry.
     * @param DiscoveryConfig $config Discovery configuration.
     * @param OpenApiConfig $openApiConfig OpenAPI configuration.
     * @return bool
     */
    public static function isPublicStaticGetRoute(array $route, DiscoveryConfig $config, OpenApiConfig $openApiConfig): bool
    {
        if (isset($route['redirect'])) {
            return false;
        }

        if (!isset($route['path']) || !is_string($route['path'])) {
            return false;
        }

        if (!isset($route['method']) || strtoupper((string) $route['method']) !== 'GET') {
            return false;
        }

        if (isset($route['middleware']) && $route['middleware'] !== [] && $route['middleware'] !== '') {
            return false;
        }

        $normalized = self::normalizePath($route['path']);

        if (str_contains($normalized, '{') || str_contains($normalized, '}')) {
            return false;
        }

        if ($normalized === '/admin' || str_starts_with($normalized, '/admin/')) {
            return false;
        }

        if (in_array($normalized, DiscoveryRouteRegistrar::DISCOVERY_PATHS, true)) {
            return false;
        }

        if ($openApiConfig->isEnabled() && ($normalized === $openApiConfig->docsPath() || $normalized === $openApiConfig->specPath())) {
            return false;
        }

        return !self::isExcludedPath($normalized, $config);
    }

    /**
     * Check whether a normalized path matches any configured sitemap exclusion pattern.
     *
     * @param string $path Route or CMS path.
     * @param DiscoveryConfig $config Discovery configuration.
     * @return bool
     */
    public static function isExcludedPath(string $path, DiscoveryConfig $config): bool
    {
        return self::_isExcludedByConfig(self::normalizePath($path), $config->sitemapExcludePaths());
    }

    /**
     * Normalize a route path to start with a single slash without trailing slash.
     *
     * @param string $path Raw route path.
     * @return string
     */
    public static function normalizePath(string $path): string
    {
        $normalized = '/' . ltrim(trim($path), '/');

        return $normalized === '/' ? '/' : rtrim($normalized, '/');
    }

    /**
     * Resolve a relative path or absolute URL against baseUrl without double slashes.
     *
     * @param string $pathOrUrl Relative path or absolute URL.
     * @param string $baseUrl Normalized base URL without trailing slash.
     * @return string
     */
    public static function toAbsoluteUrl(string $pathOrUrl, string $baseUrl): string
    {
        if (preg_match('#^https?://#i', $pathOrUrl) === 1) {
            return $pathOrUrl;
        }

        $normalizedPath = self::normalizePath($pathOrUrl);

        if ($baseUrl === '') {
            return $normalizedPath;
        }

        if ($normalizedPath === '/') {
            return $baseUrl . '/';
        }

        return $baseUrl . $normalizedPath;
    }

    /**
     * Check whether a path matches any configured exclusion pattern.
     *
     * @param string $path Normalized route path.
     * @param array<int, string> $excludePaths Excluded path patterns.
     * @return bool
     */
    private static function _isExcludedByConfig(string $path, array $excludePaths): bool
    {
        foreach ($excludePaths as $pattern) {
            $trimmed = trim($pattern);

            if ($trimmed === '') {
                continue;
            }

            if (str_ends_with($trimmed, '/*')) {
                $prefix = substr($trimmed, 0, -1);

                if (str_starts_with($path, $prefix) || $path === rtrim($prefix, '/')) {
                    return true;
                }

                continue;
            }

            if (self::normalizePath($trimmed) === $path) {
                return true;
            }
        }

        return false;
    }
}
