<?php
namespace App\Core\Discovery;

use App\Core\Log;
use App\Core\OpenApi\OpenApiConfig;
use App\Core\Response;
use Roolith\Caching\Cache\CacheFactory;
use Throwable;

/**
 * Handles HTTP ETag/Cache-Control negotiation and optional file-backed response caching.
 */
final class DiscoveryResponseCache
{
    /**
     * Build a response with Content-Type, Cache-Control, ETag, and 304 handling.
     *
     * @param string $body Rendered response body.
     * @param string $contentType Response Content-Type header value.
     * @param int $cacheTtl Cache TTL in seconds.
     * @return Response
     */
    public static function buildCacheableResponse(string $body, string $contentType, int $cacheTtl): Response
    {
        $etag = '"' . hash('sha256', $body) . '"';
        $cacheControl = $cacheTtl > 0 ? 'public, max-age=' . $cacheTtl : 'no-cache';

        $ifNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? (string) $_SERVER['HTTP_IF_NONE_MATCH'] : '';

        if ($ifNoneMatch !== '' && self::matchesIfNoneMatch($ifNoneMatch, $etag)) {
            return new Response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => $cacheControl,
            ]);
        }

        return new Response($body, 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => $cacheControl,
            'ETag' => $etag,
        ]);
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
        $trimmed = trim($headerValue);

        if ($trimmed === '') {
            return false;
        }

        if ($trimmed === '*') {
            return true;
        }

        $targetOpaque = self::_stripEtagWrapper($etag);

        if ($targetOpaque === '') {
            return false;
        }

        if (preg_match_all('/(?:W\/)?"[^"]*"/i', $trimmed, $matches) === false || $matches[0] === []) {
            return false;
        }

        foreach ($matches[0] as $candidate) {
            if (self::_stripEtagWrapper($candidate) === $targetOpaque) {
                return true;
            }
        }

        return false;
    }

    /**
     * Optionally read/write file-backed cache for CMS-enriched discovery responses via roolith/cache.
     *
     * @param string $key Cache key identifier ('sitemap' or 'llms').
     * @param DiscoveryConfig $config Discovery configuration.
     * @param bool $cmsAvailable Whether CMS content is active.
     * @param callable(): string $generator Body generator callback.
     * @param string|null $cacheDirOverride Optional cache directory path (for tests).
     * @return string
     */
    public static function resolveCachedBody(
        string $key,
        DiscoveryConfig $config,
        bool $cmsAvailable,
        callable $generator,
        ?string $cacheDirOverride = null
    ): string {
        $cacheTtl = $config->cacheTtl();

        if ($cacheTtl <= 0 || !$cmsAvailable) {
            return $generator();
        }

        $cacheDir = $cacheDirOverride ?? self::_defaultCacheDir();

        if (!self::_isCacheDirUsable($cacheDir)) {
            return $generator();
        }

        $cacheKey = 'discovery_' . $key . '_' . self::buildConfigSignature($config);

        try {
            $cache = CacheFactory::driver('file', ['dir' => $cacheDir]);
            $cached = $cache->get($cacheKey);

            if (is_string($cached)) {
                return $cached;
            }

            $body = $generator();
            $cache->put($cacheKey, $body, $cacheTtl);

            return $body;
        } catch (Throwable $e) {
            Log::warning('discovery cache fallback', [
                'key' => $cacheKey,
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 300),
            ]);

            return $generator();
        }
    }

    /**
     * Compute a deterministic hash of config and OpenAPI settings affecting discovery output.
     *
     * @param DiscoveryConfig $config Discovery configuration.
     * @return string
     */
    public static function buildConfigSignature(DiscoveryConfig $config): string
    {
        $openApiConfig = OpenApiConfig::fromEnvironment();

        $payload = json_encode([
            'baseUrl' => $config->baseUrl(),
            'sitemapEnabled' => $config->isSitemapEnabled(),
            'sitemapExcludePaths' => $config->sitemapExcludePaths(),
            'llmsSiteName' => $config->llmsSiteName(),
            'hasExplicitSiteName' => $config->hasExplicitSiteName(),
            'llmsDescription' => $config->llmsDescription(),
            'llmsSections' => $config->llmsSections(),
            'openApiEnabled' => $openApiConfig->isEnabled(),
            'openApiDocsPath' => $openApiConfig->docsPath(),
            'openApiSpecPath' => $openApiConfig->specPath(),
        ]);

        return substr(hash('sha256', is_string($payload) ? $payload : ''), 0, 16);
    }

    /**
     * Return the default storage/cache directory path.
     *
     * @return string
     */
    private static function _defaultCacheDir(): string
    {
        $root = defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__, 3);

        return rtrim($root, '/\\') . '/storage/cache';
    }

    /**
     * Check whether the cache directory exists and is writable, or its parent can create it.
     *
     * @param string $cacheDir Cache directory path.
     * @return bool
     */
    private static function _isCacheDirUsable(string $cacheDir): bool
    {
        if (is_dir($cacheDir)) {
            return is_writable($cacheDir);
        }

        $parent = dirname($cacheDir);

        return is_dir($parent) && is_writable($parent);
    }

    /**
     * Strip weak prefix and surrounding quotes from an ETag token.
     *
     * @param string $etag Raw ETag token.
     * @return string
     */
    private static function _stripEtagWrapper(string $etag): string
    {
        $trimmed = trim($etag);

        if (str_starts_with($trimmed, 'W/') || str_starts_with($trimmed, 'w/')) {
            $trimmed = substr($trimmed, 2);
        }

        return trim($trimmed, "\" \t");
    }
}
