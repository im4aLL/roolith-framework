<?php

use App\Support\Debug;
use App\Support\Html;
use App\Support\IdGenerator;
use App\Support\Redirect as RedirectSupport;
use App\Support\Translator;
use App\Support\Url as UrlSupport;
use Carbon\Carbon;
use Roolith\Configuration\Exception\InvalidArgumentException;

/**
 * Print anything for debugging.
 *
 * @param mixed $any Value to print.
 * @param bool $exit Terminate after printing, dev environments only.
 * @return void
 */
function p(mixed $any, bool $exit = false): void
{
    Debug::dump($any, $exit);
}

/**
 * Escape a value for HTML output at render time.
 *
 * @param mixed $value Raw value to escape.
 * @return string Escaped string safe for HTML output.
 */
function escape(mixed $value): string
{
    return Html::escape($value);
}

/**
 * Prefix the app base URL to a path with slash normalization.
 *
 * @param string $path Path to prefix (for example assets/css/app.css or /assets/css/app.css).
 * @return string Absolute URL when baseUrl exists, otherwise a root-relative path.
 * @throws InvalidArgumentException When baseUrl is missing and APP_ENV is development.
 */
function url(string $path): string
{
    return UrlSupport::to($path);
}

/**
 * Get vite dev server url from configuration.
 *
 * @return string Dev server base URL or empty string.
 */
function viteDevServerUrl(): string
{
    try {
        return rtrim((string) \Roolith\Configuration\Config::get("viteDevServer"), "/");
    } catch (InvalidArgumentException $e) {
        return "";
    }
}

/**
 * Get a built asset url with version query.
 *
 * @param string $path Built path e.g. assets/css/app.css.
 * @return string Absolute asset URL with ?v=version.
 */
function viteBuiltAssetUrl(string $path): string
{
    try {
        $version = getVersion();
    } catch (\Throwable $e) {
        error_log('[Roolith viteBuiltAssetUrl] Missing version config, using fallback: ' . $e->getMessage());

        $version = isDevEnvironment() ? 'dev' : '1.0.0';
    }

    if (trim($version) === '') {
        error_log('[Roolith viteBuiltAssetUrl] Empty version config, using fallback.');

        $version = isDevEnvironment() ? 'dev' : '1.0.0';
    }

    return url($path . "?v=" . $version);
}

/**
 * Read the Vite prod manifest when present.
 *
 * @return array<string, array<string, mixed>> Manifest source to entry map.
 */
function viteManifest(): array
{
    $override = $GLOBALS['_VITE_MANIFEST_OVERRIDE'] ?? null;

    if (is_array($override)) {
        return $override;
    }

    $cached = $GLOBALS['_VITE_MANIFEST_CACHE'] ?? null;

    if (is_array($cached)) {
        return $cached;
    }

    $base = defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__, 2);
    $candidates = [
        rtrim($base, "/\\") . '/assets/build/.vite/manifest.json',
        rtrim($base, "/\\") . '/assets/build/manifest.json',
        rtrim($base, "/\\") . '/assets/.vite/manifest.json',
        rtrim($base, "/\\") . '/assets/manifest.json',
    ];

    foreach ($candidates as $file) {
        try {
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }

            $raw = file_get_contents($file);

            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }

            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                $GLOBALS['_VITE_MANIFEST_CACHE'] = $decoded;

                return $decoded;
            }
        } catch (\Throwable) {
            continue;
        }
    }

    $GLOBALS['_VITE_MANIFEST_CACHE'] = [];

    return [];
}

/**
 * Arm a Vite manifest override for tests (test seam).
 *
 * @param array<string, array<string, mixed>>|null $manifest Manifest map or null to clear.
 * @return void
 */
function setViteManifestForTests(?array $manifest): void
{
    if ($manifest === null) {
        unset($GLOBALS['_VITE_MANIFEST_OVERRIDE'], $GLOBALS['_VITE_MANIFEST_CACHE']);
    } else {
        $GLOBALS['_VITE_MANIFEST_OVERRIDE'] = $manifest;
    }
}

/**
 * Resolve a hashed built file from the manifest when available.
 *
 * @param string $sourcePath Vite source entry (manifest key).
 * @param string $builtPath Stable built path fallback e.g. assets/build/js/app.js.
 * @return string Hashed or fallback built path.
 */
function viteManifestFile(string $sourcePath, string $builtPath): string
{
    $manifest = viteManifest();
    $entry = $manifest[$sourcePath] ?? null;

    if (is_array($entry) && isset($entry['file']) && is_string($entry['file']) && trim($entry['file']) !== '') {
        return 'assets/build/' . ltrim(trim($entry['file']), '/');
    }

    return $builtPath;
}

/**
 * Render the vite client tag once per page.
 *
 * @param string $devServer Vite dev server base URL.
 * @return string Script tag HTML on first call, empty string afterwards.
 */
function viteClientTag(string $devServer): string
{
    if (!empty($GLOBALS['_VITE_CLIENT_RENDERED'])) {
        return "";
    }

    $GLOBALS['_VITE_CLIENT_RENDERED'] = true;

    $escapedServer = htmlspecialchars(rtrim($devServer, "/"), ENT_QUOTES, 'UTF-8');

    return "<script type=\"module\" src=\"{$escapedServer}/@vite/client\"></script>";
}

/**
 * Reset the vite client once-per-page flag (test seam).
 *
 * @return void
 */
function resetViteClientTagForTests(): void
{
    unset($GLOBALS['_VITE_CLIENT_RENDERED']);
}

/**
 * Render a stylesheet tag for a vite entry.
 *
 * @param string $sourcePath Vite source entry e.g. source/scss/app.scss (manifest key).
 * @param string $builtPath Stable built fallback e.g. assets/build/css/app.css.
 * @return string Link tag HTML.
 */
function viteCss(string $sourcePath, string $builtPath): string
{
    $devServer = viteDevServerUrl();

    if (isDevEnvironment() && $devServer !== "") {
        $escapedServer = htmlspecialchars(rtrim($devServer, "/"), ENT_QUOTES, 'UTF-8');
        $escapedSource = htmlspecialchars(ltrim($sourcePath, "/"), ENT_QUOTES, 'UTF-8');

        return viteClientTag($devServer) .
            "<link rel=\"stylesheet\" href=\"{$escapedServer}/{$escapedSource}\">";
    }

    $resolved = viteManifestFile($sourcePath, $builtPath);

    if ($resolved !== $builtPath) {
        $escapedUrl = htmlspecialchars(url($resolved), ENT_QUOTES, 'UTF-8');

        return "<link rel=\"stylesheet\" href=\"{$escapedUrl}\">";
    }

    $escapedUrl = htmlspecialchars(viteBuiltAssetUrl($builtPath), ENT_QUOTES, 'UTF-8');

    return "<link rel=\"stylesheet\" href=\"{$escapedUrl}\">";
}

/**
 * Render a script tag for a vite entry.
 *
 * @param string $sourcePath Vite source entry e.g. source/js/app.js (manifest key).
 * @param string $builtPath Stable built fallback e.g. assets/build/js/app.js.
 * @return string Script tag HTML.
 */
function viteJs(string $sourcePath, string $builtPath): string
{
    $devServer = viteDevServerUrl();

    if (isDevEnvironment() && $devServer !== "") {
        $escapedServer = htmlspecialchars(rtrim($devServer, "/"), ENT_QUOTES, 'UTF-8');
        $escapedSource = htmlspecialchars(ltrim($sourcePath, "/"), ENT_QUOTES, 'UTF-8');

        return viteClientTag($devServer) .
            "<script type=\"module\" src=\"{$escapedServer}/{$escapedSource}\"></script>";
    }

    $resolved = viteManifestFile($sourcePath, $builtPath);

    if ($resolved !== $builtPath) {
        $escapedUrl = htmlspecialchars(url($resolved), ENT_QUOTES, 'UTF-8');

        return "<script type=\"module\" src=\"{$escapedUrl}\"></script>";
    }

    $escapedUrl = htmlspecialchars(viteBuiltAssetUrl($builtPath), ENT_QUOTES, 'UTF-8');

    return "<script type=\"module\" src=\"{$escapedUrl}\"></script>";
}

/**
 * Get url by router name.
 *
 * @param string $name Route name.
 * @param array<string, mixed> $settings Route params keyed by placeholder.
 * @return string Absolute URL for the named route.
 */
function route(string $name, array $settings = []): string
{
    return UrlSupport::route($name, $settings);
}

/**
 * Get active route.
 *
 * @return array<string, mixed> Active route data or empty array.
 */
function getActiveRoute(): array
{
    return UrlSupport::activeRoute();
}

/**
 * Get a translated message.
 *
 * @param string $key Message key in dot notation.
 * @return mixed Message value or null when missing.
 */
function trans(string $key): mixed
{
    return Translator::trans($key);
}

/**
 * Get a message.
 *
 * @param string $name Message key.
 * @return mixed Message value or null when missing.
 */
function __(string $name): mixed
{
    return trans($name);
}

/**
 * Build a redirect response for a URL.
 *
 * @param string $url Redirect target.
 * @param int $statusCode HTTP redirect code, 303 by default.
 * @return \App\Core\Response Redirect response with a Location header.
 */
function redirect(string $url, int $statusCode = 303): \App\Core\Response
{
    return RedirectSupport::to($url, $statusCode);
}

/**
 * Build a redirect response for a route name.
 *
 * @param string $routeName Route name.
 * @param array<string, mixed> $settings Route params.
 * @param int $statusCode HTTP redirect code, 303 by default.
 * @return \App\Core\Response Redirect response with a Location header.
 */
function redirectToRoute(string $routeName, array $settings = [], int $statusCode = 303): \App\Core\Response
{
    return RedirectSupport::toRoute($routeName, $settings, $statusCode);
}

/**
 * Build a JSON envelope response with correct headers and status.
 *
 * @param mixed $payload Envelope payload data.
 * @param string $status Envelope status (success or error).
 * @param int $code HTTP status code.
 * @param string $message Human-readable message.
 * @return \App\Core\Response JSON response with application/json header.
 */
function json(mixed $payload, string $status = "success", int $code = 200, string $message = ""): \App\Core\Response
{
    return \App\Core\ApiResponseTransformer::json($payload, $status, $code, $message);
}

/**
 * Get the per-session CSRF token.
 *
 * @return string 64-char hex CSRF token.
 */
function csrf_token(): string
{
    return \App\Core\Csrf::token();
}

/**
 * Render the hidden CSRF form field.
 *
 * @return string Hidden input HTML.
 */
function csrf_field(): string
{
    return \App\Core\Csrf::field();
}

/**
 * Generate unique alpha numeric number.
 *
 * @return string Unique crypto-random identifier.
 */
function generateUniqueAlphaNumericNumber(): string
{
    return IdGenerator::alphaNumeric();
}

/**
 * Generate unique number.
 *
 * @return string Unique crypto-random identifier.
 */
function generateUniqueNumber(): string
{
    return IdGenerator::uniqueNumber();
}

/**
 * Get current date and time.
 *
 * @return string Current datetime string (Y-m-d H:i:s).
 */
function getCurrentDateTime(): string
{
    return Carbon::now()->toDateTimeString();
}

/**
 * Get today's date.
 *
 * @return string Current date string (Y-m-d).
 */
function getCurrentDate(): string
{
    return Carbon::now()->toDateString();
}

/**
 * Is dev environment.
 *
 * @return bool True in development, false otherwise.
 */
function isDevEnvironment(): bool
{
    return \App\Core\Env::isDevelopment();
}

/**
 * Is production environment.
 *
 * @return bool True outside development, false in development.
 */
function isProductionEnvironment(): bool
{
    return \App\Core\Env::isProduction();
}

/**
 * List proxy IPs allowed to set forwarded-IP headers.
 *
 * @return array<int, string> Trusted proxy IP strings (valid IPs only).
 */
function trustedProxies(): array
{
    try {
        $configured = \Roolith\Configuration\Config::get('trustedProxies');
    } catch (\Throwable) {
        $configured = null;
    }

    if (is_array($configured)) {
        $proxies = [];

        foreach ($configured as $proxy) {
            if (is_string($proxy)) {
                $proxy = trim($proxy);

                if ($proxy !== '' && filter_var($proxy, FILTER_VALIDATE_IP) !== false) {
                    $proxies[] = $proxy;
                }
            }
        }

        return $proxies;
    }

    $raw = \App\Core\Env::get('TRUSTED_PROXIES', '');

    if ($raw === null || trim($raw) === '') {
        return [];
    }

    $proxies = [];

    foreach (explode(',', $raw) as $proxy) {
        $proxy = trim($proxy);

        if ($proxy !== '' && filter_var($proxy, FILTER_VALIDATE_IP) !== false) {
            $proxies[] = $proxy;
        }
    }

    return $proxies;
}

/**
 * Get user IP address
 *
 * @return string Client IP address.
 */
function getIpAddress(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $remote = is_string($remote) ? trim($remote) : '127.0.0.1';

    if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
        $remote = '127.0.0.1';
    }

    if (!in_array($remote, trustedProxies(), true)) {
        return $remote;
    }

    $headers = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED'];

    foreach ($headers as $header) {
        if (!isset($_SERVER[$header]) || !is_string($_SERVER[$header])) {
            continue;
        }

        $first = trim(explode(',', $_SERVER[$header])[0] ?? '');

        if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP) !== false) {
            return $first;
        }
    }

    return $remote;
}

/**
 * Parse basic template
 *
 * @param string|array<string> $string Template string or strings.
 * @param array<string, mixed> $data Placeholder values keyed by name.
 * @return string|string[] Replaced template(s).
 */
function parseBasicTemplate(string|array $string, array $data = []): array|string
{
    $findArray = [];
    $replaceArray = [];

    foreach ($data as $key => $value) {
        $findArray[] = '{{' . (string) $key . '}}';
        $replaceArray[] = (string) $value;
    }

    if ($findArray === []) {
        return $string;
    }

    return str_replace($findArray, $replaceArray, $string);
}

/**
 * Get a version.
 *
 * @return string Version string.
 * @throws InvalidArgumentException When the version key is missing.
 */
function getVersion(): string
{
    return \Roolith\Configuration\Config::get("version");
}

/**
 * Return the per-request CSP nonce for inline <script> tags.
 *
 * @return string Base64-encoded CSP nonce.
 */
function cspNonce(): string
{
    return \App\Core\SecurityHeaders::cspNonce();
}

$cmsAdminFunctions = (defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__, 2)) . "/app/Utils/Admin/functions.php";

if (defined('APP_ENABLE_CMS') && APP_ENABLE_CMS && is_file($cmsAdminFunctions) && is_readable($cmsAdminFunctions)) {
    require_once $cmsAdminFunctions;
}
