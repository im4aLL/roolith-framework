<?php
namespace App\Core\OpenApi;

use App\Core\SecurityHeaders;

/**
 * Renders a self-contained Scalar API Reference HTML page compatible with CSP nonces.
 */
final class ScalarUiRenderer
{
    private const SCALAR_CDN_URL = 'https://cdn.jsdelivr.net/npm/@scalar/api-reference';

    /**
     * Build a Scalar-compatible Content-Security-Policy header for the docs UI route.
     *
     * @param string|null $nonce Optional CSP script nonce (defaults to SecurityHeaders::cspNonce()).
     * @return string Content-Security-Policy directive string.
     */
    public static function contentSecurityPolicy(?string $nonce = null): string
    {
        $resolvedNonce = str_replace(["\r", "\n"], '', $nonce ?? SecurityHeaders::cspNonce());

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' https://cdn.jsdelivr.net 'nonce-{$resolvedNonce}'",
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com https://fonts.scalar.com",
            "font-src 'self' data: https://cdn.jsdelivr.net https://fonts.gstatic.com https://fonts.scalar.com",
            "img-src 'self' data: blob: https:",
            "connect-src 'self' https://cdn.jsdelivr.net blob: data:",
            "frame-src 'self' blob:",
            "worker-src 'self' blob:",
        ]);
    }

    /**
     * Render the Scalar API Reference HTML document.
     *
     * @param string $specUrl URL or root-relative path to openapi.json.
     * @param string $title Document title.
     * @param string|null $nonce Optional CSP script nonce (defaults to SecurityHeaders::cspNonce()).
     * @return string Complete HTML5 document.
     */
    public static function render(string $specUrl, string $title = 'API Documentation', ?string $nonce = null): string
    {
        $resolvedNonce = $nonce ?? SecurityHeaders::cspNonce();
        $escapedTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedSpecUrl = htmlspecialchars($specUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedNonce = htmlspecialchars($resolvedNonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedCdnUrl = htmlspecialchars(self::SCALAR_CDN_URL, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$escapedTitle}</title>
</head>
<body>
    <script id="api-reference" data-url="{$escapedSpecUrl}" nonce="{$escapedNonce}"></script>
    <script src="{$escapedCdnUrl}" nonce="{$escapedNonce}"></script>
</body>
</html>
HTML;
    }
}
