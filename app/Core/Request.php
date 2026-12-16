<?php
namespace App\Core;

use App\Core\Interfaces\FileInterface;
use App\Core\Interfaces\RequestInterface;
use App\Utils\Util;

/**
 * HTTP request facade over POST, GET, and php://input streams.
 */
class Request implements RequestInterface
{
    /**
     * Cached php://input parse result for the current request.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $streamInputsCache = null;

    /**
     * Raw php://input override for tests (null means read the real stream).
     *
     * @var string|null
     */
    private static ?string $rawInputOverride = null;

    /**
     * Whether a raw input override is armed (distinguishes null-body from no override).
     *
     * @var bool
     */
    private static bool $hasRawInputOverride = false;

    /**
     * Content-Type override for tests (null means read $_SERVER).
     *
     * @var string|null
     */
    private static ?string $contentTypeOverride = null;

    /**
     * Get a raw request input value.
     *
     * @param string $name Input key.
     * @param mixed $default Fallback when the key is missing everywhere.
     * @return mixed Raw value or the default.
     */
    public static function input(string $name, mixed $default = null): mixed
    {
        if (array_key_exists($name, $_POST)) {
            return $_POST[$name];
        }

        if (array_key_exists($name, $_GET)) {
            return $_GET[$name];
        }

        $inputs = self::streamInputs();

        if (array_key_exists($name, $inputs)) {
            return $inputs[$name];
        }

        return $default;
    }

    /**
     * Get a raw (unsanitized) request input value.
     *
     * @param string $name Input key.
     * @return mixed Raw value or null when missing.
     */
    public static function unsafeInput(string $name): mixed
    {
        return self::input($name);
    }

    /**
     * Get a single php://input stream value.
     *
     * @param string $name Stream key.
     * @return mixed Stream value or false when missing.
     */
    protected static function streamInput(string $name): mixed
    {
        $var = self::streamInputs();

        return array_key_exists($name, $var) ? $var[$name] : false;
    }

    /**
     * Get all php://input stream values with per-request caching.
     *
     * @return array<string, mixed> Parsed stream inputs.
     */
    protected static function streamInputs(): array
    {
        if (self::$streamInputsCache !== null) {
            return self::$streamInputsCache;
        }

        $raw = self::readRawInput();

        if (!is_string($raw) || $raw === '') {
            self::$streamInputsCache = [];

            return self::$streamInputsCache;
        }

        if (self::isJsonContentType()) {
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                self::$streamInputsCache = $decoded;

                return self::$streamInputsCache;
            }

            self::$streamInputsCache = [];

            return self::$streamInputsCache;
        }

        $var = [];

        try {
            parse_str($raw, $var);
        } catch (\Throwable) {
            $var = [];
        }

        self::$streamInputsCache = $var;

        return $var;
    }

    /**
     * Read the raw request body, preferring the test override.
     *
     * @return string|false Raw body string or false when unreadable.
     */
    private static function readRawInput(): string|false
    {
        if (self::$hasRawInputOverride) {
            return self::$rawInputOverride ?? '';
        }

        try {
            $raw = file_get_contents("php://input");
        } catch (\Throwable) {
            $raw = false;
        }

        return $raw;
    }

    /**
     * Check whether the current request carries a JSON content type.
     *
     * @return bool True when the body should be JSON-decoded.
     */
    private static function isJsonContentType(): bool
    {
        $contentType = self::$contentTypeOverride;

        if ($contentType === null) {
            $serverType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
            $contentType = is_string($serverType) ? $serverType : '';
        }

        $mediaType = strtolower(trim(explode(';', $contentType)[0] ?? ''));

        return $mediaType === 'application/json';
    }

    /**
     * Arm a raw body plus content type for tests (test seam).
     *
     * @param string|null $rawBody Raw body to parse (null means empty body).
     * @param string|null $contentType Content-Type header value (null means urlencoded default).
     * @return void
     */
    public static function setRawInputForTests(?string $rawBody, ?string $contentType = null): void
    {
        self::$rawInputOverride = $rawBody;
        self::$hasRawInputOverride = true;
        self::$contentTypeOverride = $contentType;
        self::$streamInputsCache = null;
    }

    /**
     * Clear the cached php://input parse result (test seam).
     *
     * @return void
     */
    public static function resetForTests(): void
    {
        self::$streamInputsCache = null;
        self::$rawInputOverride = null;
        self::$hasRawInputOverride = false;
        self::$contentTypeOverride = null;
    }

    /**
     * Clear the cached php://input parse result (test seam).
     *
     * @return void
     */
    public static function resetStreamInputsForTests(): void
    {
        self::resetForTests();
    }

    /**
     * Check whether a request input key exists.
     *
     * @param string $name Input key.
     * @return bool True when the key exists in POST, GET, or stream inputs.
     */
    public static function has(string $name): bool
    {
        if (array_key_exists($name, $_POST)) {
            return true;
        }

        if (array_key_exists($name, $_GET)) {
            return true;
        }

        $inputs = self::streamInputs();

        return array_key_exists($name, $inputs);
    }

    /**
     * Get all request inputs for the current method.
     *
     * @param array<string, mixed> $settings Optional flags (sanitize, skipSanitization).
     * @return iterable<string, mixed> All inputs.
     */
    public static function all(array $settings = []): iterable
    {
        $wantSanitize = isset($settings['sanitize']) && $settings['sanitize'];

        if (self::isMethod('POST')) {
            $items = $wantSanitize ? Sanitize::items($_POST) : $_POST;
            $files = self::allFiles();

            if (count($files) > 0) {
                $items['_files'] = $files;
            }

            return $items;
        }

        if (self::isMethod('GET')) {
            return $wantSanitize ? Sanitize::items($_GET) : $_GET;
        }

        $inputs = self::streamInputs();

        return $wantSanitize ? Sanitize::items($inputs) : $inputs;
    }

    /**
     * Get all files
     *
     * @return array<string, mixed> Uploaded files keyed by input name.
     */
    public static function allFiles(): array
    {
        $files = $_FILES;
        $result = [];

        if (count($files) == 0) {
            return $result;
        }

        foreach ($files as $key => $value) {
            if (is_array($value['name'])) {
                $multipleFiles = self::splitMultipleFiles($value);

                $result[$key] = [];
                foreach ($multipleFiles as $index => $file) {
                    $result[$key][] = self::file($key, $file);
                }
            } else {
                $result[$key] = self::file($key);
            }
        }

        return $result;
    }

    /**
     * Split multiple uploaded files into a single chuck array
     *
     * @param array<string, mixed> $files Raw $_FILES entry with array shapes.
     * @return array<int, array<string, mixed>> Single-file chunks.
     */
    public static function splitMultipleFiles(array $files): array
    {
        $result = [];

        $fileCount = count($files['name']);

        for ($i = 0; $i < $fileCount; $i++) {
            $result[] = [
                'name'     => $files['name'][$i],
                'full_path'=> $files['full_path'][$i] ?? '',
                'type'     => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error'    => $files['error'][$i],
                'size'     => $files['size'][$i],
            ];
        }

        return $result;
    }

    /**
     * Get only the given keys from all inputs.
     *
     * @param string|array<int|string, mixed> $name Key or keys to keep.
     * @return array<string, mixed> Filtered inputs.
     */
    public static function only(string|array $name): array
    {
        $inputs = self::all();

        return Util::only($inputs, $name);
    }

    /**
     * Get all inputs except the given keys.
     *
     * @param string|array<int|string, mixed> $name Key or keys to drop.
     * @return array<string, mixed> Remaining inputs.
     */
    public static function except(string|array $name): array
    {
        $inputs = self::all();

        return Util::except($inputs, $name);
    }

    /**
     * Filter request inputs to entries whose key starts with the given prefix.
     *
     * @param string $startsWith Key prefix to match.
     * @return array<int|string, mixed> Matching entries with keys preserved.
     */
    public static function allKeyStartsWith(string $startsWith): array
    {
        $inputs = self::all();

        return array_filter(
            $inputs,
            static fn(int|string $key): bool => str_starts_with((string) $key, $startsWith),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Build a redirect response for the given URL with an explicit temporary code.
     *
     * @param string $url Redirect target.
     * @return Response Redirect response with a Location header.
     */
    public static function redirect(string $url): Response
    {
        $target = PreProcessor::resolveSafeRedirectTarget($url);

        return Response::redirect($target, 302);
    }

    /**
     * Get a cookie value by name.
     *
     * @param string $name Cookie name.
     * @return mixed Cookie value or null when missing.
     */
    public static function cookie(string $name): mixed
    {
        return $_COOKIE[$name] ?? null;
    }

    /**
     * Get an uploaded file wrapper by input name.
     *
     * @param string $name File input name.
     * @param array<string, mixed>|null $fileData Single-file chunk override (multiple uploads).
     * @return bool|FileInterface File wrapper or false when missing.
     */
    public static function file(string $name, ?array $fileData = null): bool|FileInterface
    {
        if (self::hasFile($name)) {
            $fileInstance = new File();

            return $fileInstance->setFile($fileData ?? $_FILES[$name]);
        }

        return false;
    }

    /**
     * Check whether the request has an uploaded file.
     *
     * @param string $name File input name.
     * @return bool True when $_FILES contains the key.
     */
    public static function hasFile(string $name): bool
    {
        return isset($_FILES[$name]);
    }

    /**
     * @inheritDoc
     */
    public static function ajax(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    /**
     * @inheritDoc
     */
    public static function url(): bool|string
    {
        return strtok(self::fullUrl(), '?');
    }

    /**
     * Get full url with query param
     *
     * @return string Absolute URL for the current request.
     */
    public static function fullUrl(): string
    {
        $uri = PreProcessor::encodeUri((string) ($_SERVER['REQUEST_URI'] ?? '/'));
        $rawHost = $_SERVER['HTTP_HOST'] ?? null;

        if (!is_string($rawHost) || trim(str_replace(["\r", "\n"], '', $rawHost)) === '') {
            return self::fallbackUrl($uri);
        }

        $host = PreProcessor::sanitizeHost($rawHost);
        $baseUrl = self::configuredBaseUrl();

        if ($baseUrl !== null && !PreProcessor::isAllowedHost($host, $baseUrl)) {
            $safeHost = substr(str_replace(["\r", "\n"], ' ', $host), 0, 200);

            try {
                Log::warning('request host mismatch, falling back to baseUrl host', ['host' => $safeHost]);
            } catch (\Throwable) {
            }

            error_log('[Roolith Request] Host mismatch, falling back to baseUrl host: ' . $safeHost);

            return self::fallbackUrl($uri, $baseUrl);
        }

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http');

        return $scheme . '://' . $host . $uri;
    }

    /**
     * Build a fallback URL from the configured base URL.
     *
     * @param string $uri Encoded request URI starting with /.
     * @param string|null $baseUrl Optional base URL override.
     * @return string Absolute fallback URL.
     */
    private static function fallbackUrl(string $uri, ?string $baseUrl = null): string
    {
        $resolved = $baseUrl ?? self::configuredBaseUrl();

        if ($resolved === null) {
            $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http');

            return $scheme . '://localhost' . $uri;
        }

        $parts = parse_url(trim($resolved));

        if (!is_array($parts) || !isset($parts['host'])) {
            $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http');

            return $scheme . '://localhost' . $uri;
        }

        $scheme = is_string($parts['scheme'] ?? null) ? (string) $parts['scheme'] : 'http';
        $host = (string) $parts['host'];

        if (isset($parts['port'])) {
            $host .= ':' . (string) $parts['port'];
        }

        return $scheme . '://' . $host . $uri;
    }

    /**
     * Read the configured base URL without throwing.
     *
     * @return string|null Configured base URL or null when unavailable.
     */
    private static function configuredBaseUrl(): ?string
    {
        try {
            $baseUrl = \Roolith\Configuration\Config::get('baseUrl');
        } catch (\Throwable) {
            return null;
        }

        if (!is_string($baseUrl) || trim($baseUrl) === '') {
            return null;
        }

        return $baseUrl;
    }

    /**
     * Get the current HTTP method, defaulting to GET outside web requests.
     *
     * @return string Uppercase method name or GET when unavailable.
     */
    public static function method(): string
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        return is_string($method) ? $method : 'GET';
    }

    /**
     * Check whether the current method matches the given name.
     *
     * @param string $methodName Method name to compare (for example GET).
     * @return bool True when the current method matches.
     */
    public static function isMethod(string $methodName): bool
    {
        return self::method() === $methodName;
    }
}
