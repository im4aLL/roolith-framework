<?php
namespace App\Core\Discovery;

use App\Core\Response;
use Roolith\Configuration\Config;
use Roolith\Route\Interfaces\RouterInterface;
use Throwable;

/**
 * Registers default /robots.txt, /sitemap.xml, and /llms.txt routes without overriding user routes.
 */
final class DiscoveryRouteRegistrar
{
    /** @var array<int, string> */
    public const DISCOVERY_PATHS = [
        '/robots.txt',
        '/sitemap.xml',
        '/llms.txt',
    ];

    /**
     * Mount enabled discovery routes that are not already defined on the router.
     *
     * @param RouterInterface $router Application router before CMS catch-all routes are loaded.
     * @param DiscoveryConfig|null $config Optional explicit configuration.
     * @param CmsContentProviderInterface|null $cmsProvider Optional CMS content provider.
     * @return bool True when at least one discovery route was mounted.
     */
    public static function register(
        RouterInterface $router,
        ?DiscoveryConfig $config = null,
        ?CmsContentProviderInterface $cmsProvider = null
    ): bool {
        $resolvedConfig = $config ?? DiscoveryConfig::fromEnvironment();

        if (!$resolvedConfig->isDiscoveryEnabled()) {
            return false;
        }

        $resolvedCms = $cmsProvider ?? new CmsContentProvider();
        $existingGetPaths = self::_collectExistingGetPaths($router);
        $mounted = false;

        if ($resolvedConfig->isRobotsEnabled() && !isset($existingGetPaths['/robots.txt'])) {
            $router->get('/robots.txt', static function () use ($resolvedConfig): Response {
                $body = (new RobotsBuilder())->build($resolvedConfig);

                return DiscoveryResponseCache::buildCacheableResponse($body, 'text/plain; charset=UTF-8', $resolvedConfig->cacheTtl());
            });
            $mounted = true;
        }

        if ($resolvedConfig->isSitemapEnabled() && !isset($existingGetPaths['/sitemap.xml'])) {
            $router->get('/sitemap.xml', static function () use ($router, $resolvedConfig, $resolvedCms): Response {
                $body = DiscoveryResponseCache::resolveCachedBody(
                    'sitemap',
                    $resolvedConfig,
                    $resolvedCms->isAvailable(),
                    static function () use ($router, $resolvedConfig, $resolvedCms): string {
                        $routes = self::_readRouteList($router);

                        return (new SitemapBuilder($resolvedCms))->build($routes, $resolvedConfig);
                    }
                );

                return DiscoveryResponseCache::buildCacheableResponse($body, 'application/xml; charset=UTF-8', $resolvedConfig->cacheTtl());
            });
            $mounted = true;
        }

        if ($resolvedConfig->isLlmsEnabled() && !isset($existingGetPaths['/llms.txt'])) {
            $router->get('/llms.txt', static function () use ($router, $resolvedConfig, $resolvedCms): Response {
                $body = DiscoveryResponseCache::resolveCachedBody(
                    'llms',
                    $resolvedConfig,
                    $resolvedCms->isAvailable(),
                    static function () use ($router, $resolvedConfig, $resolvedCms): string {
                        $routes = self::_readRouteList($router);

                        return (new LlmsBuilder($resolvedCms))->build($routes, $resolvedConfig);
                    }
                );

                return DiscoveryResponseCache::buildCacheableResponse($body, 'text/markdown; charset=UTF-8', $resolvedConfig->cacheTtl());
            });
            $mounted = true;
        }

        return $mounted;
    }

    /**
     * Determine whether a request URI targets one of the default discovery paths.
     *
     * @param string|null $requestUri Optional request URI (defaults to $_SERVER['REQUEST_URI']).
     * @param string|null $baseUrl Optional base URL (defaults to Config::get('baseUrl')).
     * @return bool
     */
    public static function isDiscoveryPath(?string $requestUri = null, ?string $baseUrl = null): bool
    {
        $normalized = self::_normalizeRequestPath($requestUri, $baseUrl);

        return in_array($normalized, self::DISCOVERY_PATHS, true);
    }

    /**
     * Determine whether the current request is a stateless GET/HEAD request to an enabled discovery route.
     *
     * @param string|null $requestUri Optional request URI.
     * @param string|null $method Optional HTTP method.
     * @param string|null $baseUrl Optional base URL.
     * @return bool
     */
    public static function isStatelessDiscoveryRequest(
        ?string $requestUri = null,
        ?string $method = null,
        ?string $baseUrl = null
    ): bool {
        $resolvedMethod = strtoupper(trim($method ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')));

        if ($resolvedMethod !== 'GET' && $resolvedMethod !== 'HEAD') {
            return false;
        }

        $normalized = self::_normalizeRequestPath($requestUri, $baseUrl);

        if (!in_array($normalized, self::DISCOVERY_PATHS, true)) {
            return false;
        }

        $config = DiscoveryConfig::fromEnvironment();

        return match ($normalized) {
            '/robots.txt' => $config->isRobotsEnabled(),
            '/sitemap.xml' => $config->isSitemapEnabled(),
            '/llms.txt' => $config->isLlmsEnabled(),
        };
    }

    /**
     * Match an RFC 9110 If-None-Match header value against a generated ETag.
     *
     * @param string $headerValue Raw If-None-Match header value.
     * @param string $etag Generated entity tag.
     * @return bool
     */
    public static function matchesIfNoneMatch(string $headerValue, string $etag): bool
    {
        return DiscoveryResponseCache::matchesIfNoneMatch($headerValue, $etag);
    }

    /**
     * Collect normalized GET paths already registered on the router.
     *
     * @param RouterInterface $router Application router.
     * @return array<string, bool>
     */
    private static function _collectExistingGetPaths(RouterInterface $router): array
    {
        $paths = [];

        foreach (self::_readRouteList($router) as $route) {
            if (!isset($route['path']) || !is_string($route['path'])) {
                continue;
            }

            $method = strtoupper((string) ($route['method'] ?? 'GET'));

            if ($method !== 'GET') {
                continue;
            }

            $normalized = DiscoveryRouteFilter::normalizePath($route['path']);
            $paths[$normalized] = true;
        }

        return $paths;
    }

    /**
     * Safely read the route list from a router instance.
     *
     * @param RouterInterface $router Application router.
     * @return array<int, array<string, mixed>>
     */
    private static function _readRouteList(RouterInterface $router): array
    {
        if (!method_exists($router, 'getRouteList')) {
            return [];
        }

        $routes = $router->getRouteList();

        if (!is_array($routes)) {
            return [];
        }

        /** @var array<int, array<string, mixed>> $routes */
        return $routes;
    }

    /**
     * Normalize a request URI into a lowercase application-relative path.
     *
     * @param string|null $requestUri Optional request URI.
     * @param string|null $baseUrl Optional base URL.
     * @return string
     */
    private static function _normalizeRequestPath(?string $requestUri = null, ?string $baseUrl = null): string
    {
        $rawUri = $requestUri ?? (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($rawUri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        $resolvedBaseUrl = $baseUrl;

        if ($resolvedBaseUrl === null) {
            try {
                $configured = Config::get('baseUrl');
                $resolvedBaseUrl = is_string($configured) ? $configured : null;
            } catch (Throwable) {
                $resolvedBaseUrl = null;
            }
        }

        if ($resolvedBaseUrl !== null && $resolvedBaseUrl !== '') {
            $basePath = parse_url($resolvedBaseUrl, PHP_URL_PATH);

            if (is_string($basePath) && $basePath !== '' && $basePath !== '/') {
                $trimmedBase = rtrim($basePath, '/');

                if ($path === $trimmedBase) {
                    $path = '/';
                } elseif (str_starts_with($path, $trimmedBase . '/')) {
                    $path = substr($path, strlen($trimmedBase));
                }
            }
        }

        $normalized = '/' . ltrim($path, '/');

        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        return strtolower($normalized);
    }
}
