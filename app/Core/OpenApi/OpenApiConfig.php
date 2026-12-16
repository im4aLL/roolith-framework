<?php
namespace App\Core\OpenApi;

use App\Core\Env;
use Roolith\Configuration\Config;
use Throwable;

/**
 * Immutable OpenAPI documentation configuration resolved from Config and Env.
 */
final class OpenApiConfig
{
    public const UI_SCALAR = 'scalar';
    public const UI_SWAGGER = 'swagger';

    /** @var array<int, string> */
    public const ALLOWED_UIS = [self::UI_SCALAR, self::UI_SWAGGER];

    private const DEFAULT_PATH = '/api/docs';
    private const DEFAULT_TITLE = 'Roolith API';
    private const DEFAULT_VERSION = '1.0.0';

    /**
     * Create an OpenAPI configuration snapshot.
     *
     * @param bool $enabled Whether auto-mounted docs routes are active.
     * @param string $docsPath UI mount path (e.g. /api/docs).
     * @param string $prefix Optional route path prefix filter (empty includes all routes).
     * @param string $title OpenAPI document info.title.
     * @param string $version OpenAPI document info.version.
     * @param string $description Optional OpenAPI document info.description.
     * @param string $serverUrl Optional base server URL.
     * @param string $ui Docs UI renderer ('scalar' or 'swagger').
     */
    public function __construct(
        private readonly bool $enabled = false,
        private readonly string $docsPath = self::DEFAULT_PATH,
        private readonly string $prefix = '',
        private readonly string $title = self::DEFAULT_TITLE,
        private readonly string $version = self::DEFAULT_VERSION,
        private readonly string $description = '',
        private readonly string $serverUrl = '',
        private readonly string $ui = self::UI_SCALAR
    ) {}

    /**
     * Resolve configuration from Config overrides with Env and fail-closed defaults.
     *
     * @return self
     */
    public static function fromEnvironment(): self
    {
        $enabled = self::resolveBool('apiDocsEnabled', 'API_DOCS_ENABLED', false);
        $rawPath = self::resolveString('apiDocsPath', 'API_DOCS_PATH', self::DEFAULT_PATH);
        $docsPath = self::normalizePath($rawPath, self::DEFAULT_PATH);

        $rawPrefix = self::resolveString('apiDocsPrefix', 'API_DOCS_PREFIX', '');
        $prefix = $rawPrefix === '' ? '' : self::normalizePath($rawPrefix, '');

        $title = self::resolveString('apiDocsTitle', 'API_DOCS_TITLE', self::DEFAULT_TITLE);
        if ($title === '') {
            $title = self::DEFAULT_TITLE;
        }

        $defaultVersion = self::resolveFallbackVersion();
        $version = self::resolveString('apiDocsVersion', 'API_DOCS_VERSION', $defaultVersion);
        if ($version === '') {
            $version = $defaultVersion;
        }

        $description = self::resolveString('apiDocsDescription', 'API_DOCS_DESCRIPTION', '');
        $serverUrl = self::resolveServerUrl();
        $rawUi = self::resolveString('apiDocsUi', 'API_DOCS_UI', self::UI_SCALAR);
        $ui = self::normalizeUi($rawUi);

        return new self($enabled, $docsPath, $prefix, $title, $version, $description, $serverUrl, $ui);
    }

    /**
     * Return whether docs routes are enabled.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Return the normalized docs UI route path.
     *
     * @return string
     */
    public function docsPath(): string
    {
        return $this->docsPath;
    }

    /**
     * Return the OpenAPI JSON spec route path.
     *
     * @return string
     */
    public function specPath(): string
    {
        return rtrim($this->docsPath, '/') . '/openapi.json';
    }

    /**
     * Return the normalized route prefix filter, or empty string for all routes.
     *
     * @return string
     */
    public function prefix(): string
    {
        return $this->prefix;
    }

    /**
     * Return the OpenAPI info.title value.
     *
     * @return string
     */
    public function title(): string
    {
        return $this->title;
    }

    /**
     * Return the OpenAPI info.version value.
     *
     * @return string
     */
    public function version(): string
    {
        return $this->version;
    }

    /**
     * Return the OpenAPI info.description value.
     *
     * @return string
     */
    public function description(): string
    {
        return $this->description;
    }

    /**
     * Return the base server URL, or empty string when unavailable.
     *
     * @return string
     */
    public function serverUrl(): string
    {
        return $this->serverUrl;
    }

    /**
     * Return the normalized docs UI renderer ('scalar' or 'swagger').
     *
     * @return string
     */
    public function ui(): string
    {
        return $this->ui;
    }

    /**
     * Resolve a boolean setting from Config then Env.
     *
     * @param string $configKey Config key name.
     * @param string $envKey Environment variable name.
     * @param bool $default Fallback default.
     * @return bool
     */
    private static function resolveBool(string $configKey, string $envKey, bool $default): bool
    {
        try {
            $configured = Config::get($configKey);

            if (is_bool($configured)) {
                return $configured;
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get($envKey);

            if ($raw === null || trim($raw) === '') {
                return $default;
            }

            return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Resolve a string setting from Config then Env.
     *
     * @param string $configKey Config key name.
     * @param string $envKey Environment variable name.
     * @param string $default Fallback default.
     * @return string
     */
    private static function resolveString(string $configKey, string $envKey, string $default): string
    {
        try {
            $configured = Config::get($configKey);

            if (is_string($configured)) {
                return trim($configured);
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get($envKey);

            if ($raw === null) {
                return $default;
            }

            return trim($raw);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Resolve fallback API version from app config or APP_VERSION.
     *
     * @return string
     */
    private static function resolveFallbackVersion(): string
    {
        try {
            $configured = Config::get('version');

            if (is_string($configured) && trim($configured) !== '') {
                return trim($configured);
            }

            if (is_int($configured) || is_float($configured)) {
                return (string) $configured;
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get('APP_VERSION');

            if ($raw !== null && trim($raw) !== '') {
                return trim($raw);
            }
        } catch (Throwable) {
        }

        return self::DEFAULT_VERSION;
    }

    /**
     * Resolve the base server URL from baseUrl config or APP_URL.
     *
     * @return string
     */
    private static function resolveServerUrl(): string
    {
        $url = self::resolveString('baseUrl', 'APP_URL', '');

        if ($url === '') {
            return '';
        }

        return rtrim($url, '/');
    }

    /**
     * Normalize a URL path to start with a single slash and omit trailing slash.
     *
     * @param string $path Raw path string.
     * @param string $fallback Fallback path when empty.
     * @return string
     */
    private static function normalizePath(string $path, string $fallback): string
    {
        $trimmed = trim($path);

        if ($trimmed === '') {
            return $fallback;
        }

        $normalized = '/' . trim($trimmed, '/');

        return $normalized === '/' ? $fallback : $normalized;
    }

    /**
     * Normalize the docs UI renderer name, falling back to scalar on unknown values.
     *
     * @param string $ui Raw UI renderer value.
     * @return string
     */
    private static function normalizeUi(string $ui): string
    {
        $normalized = strtolower(trim($ui));

        if (in_array($normalized, self::ALLOWED_UIS, true)) {
            return $normalized;
        }

        return self::UI_SCALAR;
    }
}
