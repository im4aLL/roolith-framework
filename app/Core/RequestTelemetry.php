<?php
namespace App\Core;

use App\Core\Discovery\DiscoveryRouteRegistrar;
use Psr\Log\LoggerInterface;
use Roolith\Configuration\Config;
use Throwable;

/**
 * Request path classification and optional CMS analytics tracking.
 */
final class RequestTelemetry
{
    /**
     * Determine whether the request path targets an admin route.
     *
     * @param string|null $requestUri
     * @param string|null $baseUrl
     * @return bool
     */
    public static function isAdminPath(?string $requestUri = null, ?string $baseUrl = null): bool
    {
        $normalized = self::normalizePath($requestUri, $baseUrl);

        return $normalized === '/admin' || str_starts_with($normalized, '/admin/');
    }

    /**
     * Determine whether the request path targets a default framework discovery route.
     *
     * @param string|null $requestUri
     * @param string|null $baseUrl
     * @return bool
     */
    public static function isSystemDiscoveryPath(?string $requestUri = null, ?string $baseUrl = null): bool
    {
        return DiscoveryRouteRegistrar::isDiscoveryPath($requestUri, $baseUrl);
    }

    /**
     * Record request telemetry for non-admin CMS routes.
     *
     * @param LoggerInterface $logger
     * @param callable|null $trackerFactory
     * @return void
     */
    public static function track(LoggerInterface $logger, ?callable $trackerFactory = null): void
    {
        if (!defined('APP_ENABLE_CMS') || !APP_ENABLE_CMS) {
            return;
        }

        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }

        $requestUri = (string) $_SERVER['REQUEST_URI'];

        if (self::isAdminPath($requestUri) || self::isSystemDiscoveryPath($requestUri)) {
            return;
        }

        $trackerClass = 'App\\Utils\\Admin\\AnalyticsTracker';

        if ($trackerFactory === null && !class_exists($trackerClass)) {
            return;
        }

        try {
            $tracker = $trackerFactory !== null
                ? $trackerFactory()
                : new $trackerClass();

            if (is_object($tracker) && method_exists($tracker, 'track')) {
                $tracker->track();
            }
        } catch (Throwable $e) {
            $logger->warning('analytics tracking failed', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500),
            ]);
        }
    }

    /**
     * Normalize a request URI into a lowercase application-relative path.
     *
     * @param string|null $requestUri
     * @param string|null $baseUrl
     * @return string
     */
    private static function normalizePath(?string $requestUri = null, ?string $baseUrl = null): string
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

                if ($trimmedBase !== '' && str_starts_with($path, $trimmedBase)) {
                    $remainder = substr($path, strlen($trimmedBase));

                    if ($remainder === '' || str_starts_with($remainder, '/')) {
                        $path = $remainder === '' ? '/' : $remainder;
                    }
                }
            }
        }

        return strtolower($path);
    }
}
