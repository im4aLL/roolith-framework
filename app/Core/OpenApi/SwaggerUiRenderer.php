<?php
namespace App\Core\OpenApi;

use App\Core\SecurityHeaders;

/**
 * Renders a self-contained Swagger UI HTML page compatible with CSP nonces.
 */
final class SwaggerUiRenderer
{
    private const SWAGGER_CSS_URL = 'https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css';
    private const SWAGGER_JS_URL = 'https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js';

    /**
     * Build a Swagger UI-compatible Content-Security-Policy header for the docs UI route.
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
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net",
            "font-src 'self' data: https://cdn.jsdelivr.net",
            "img-src 'self' data: blob: https:",
            "connect-src 'self' https://cdn.jsdelivr.net blob: data:",
        ]);
    }

    /**
     * Render the Swagger UI HTML document.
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
        $escapedNonce = htmlspecialchars($resolvedNonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedCssUrl = htmlspecialchars(self::SWAGGER_CSS_URL, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedJsUrl = htmlspecialchars(self::SWAGGER_JS_URL, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $encodedSpecUrl = json_encode(
            $specUrl,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$escapedTitle}</title>
    <link rel="stylesheet" href="{$escapedCssUrl}">
</head>
<body>
    <div id="swagger-ui"></div>
    <script src="{$escapedJsUrl}" nonce="{$escapedNonce}"></script>
    <script nonce="{$escapedNonce}">
        window.addEventListener('DOMContentLoaded', function () {
            SwaggerUIBundle({
                url: {$encodedSpecUrl},
                dom_id: '#swagger-ui',
                deepLinking: true,
                presets: [SwaggerUIBundle.presets.apis]
            });
        });
    </script>
</body>
</html>
HTML;
    }
}
