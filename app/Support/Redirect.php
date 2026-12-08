<?php
namespace App\Support;

use App\Core\PreProcessor;
use App\Core\Response;

/**
 * Redirect response helpers.
 */
final class Redirect
{
    /**
     * Build a redirect response for a URL.
     *
     * @param string $url Redirect target.
     * @param int $statusCode HTTP redirect code, 303 by default.
     * @return Response Redirect response with a Location header.
     */
    public static function to(string $url, int $statusCode = 303): Response
    {
        $target = PreProcessor::resolveSafeRedirectTarget($url);

        return Response::redirect($target, $statusCode);
    }

    /**
     * Build a redirect response for a route name.
     *
     * @param string $routeName Route name.
     * @param array<string, mixed> $settings Route params.
     * @param int $statusCode HTTP redirect code, 303 by default.
     * @return Response Redirect response with a Location header.
     */
    public static function toRoute(string $routeName, array $settings = [], int $statusCode = 303): Response
    {
        $url = Url::route($routeName, $settings);

        return self::to($url, $statusCode);
    }
}
