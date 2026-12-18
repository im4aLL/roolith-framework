<?php
namespace App\Core;

use App\Core\Exceptions\Exception;
use App\Core\OpenApi\OpenApiConfig;
use Roolith\Configuration\Config;

/**
 * Asserts the runtime config shape at bootstrap so misconfiguration fails
 * fast with a helpful message instead of late unclear errors.
 */
class ConfigValidator
{
    /**
     * Validate required config keys against their expected shapes.
     *
     * @return void
     * @throws Exception When any required key is missing or has the wrong shape.
     */
    public static function validate(): void
    {
        $baseUrl = Config::get('baseUrl');

        if (!is_string($baseUrl) || trim($baseUrl) === '') {
            throw new Exception(
                "Invalid configuration: 'baseUrl' is missing or empty. " .
                "Set 'baseUrl' in config/config.php or APP_URL in .env " .
                "(e.g. APP_URL=http://localhost:8080/)."
            );
        }

        if (filter_var(trim($baseUrl), FILTER_VALIDATE_URL) === false) {
            throw new Exception(
                "Invalid configuration: 'baseUrl' must be a valid URL. " .
                "Set 'baseUrl' in config/config.php or APP_URL in .env " .
                "(e.g. APP_URL=http://localhost:8080/)."
            );
        }

        $baseParts = parse_url(trim($baseUrl));
        $baseScheme = strtolower((string) ($baseParts['scheme'] ?? ''));

        if ($baseScheme !== 'http' && $baseScheme !== 'https') {
            throw new Exception(
                "Invalid configuration: 'baseUrl' scheme must be http or https. " .
                "Set 'baseUrl' in config/config.php or APP_URL in .env " .
                "(e.g. APP_URL=http://localhost:8080/)."
            );
        }

        $database = Config::get('database');

        if ($database !== null && !is_array($database)) {
            throw new Exception(
                "Invalid configuration: 'database' must be an array or null. " .
                "Set DB_HOST/DB_NAME in .env, or leave them empty to run without a database."
            );
        }

        $version = Config::get('version');

        if (!is_string($version) && !is_int($version) && !is_float($version)) {
            throw new Exception(
                "Invalid configuration: 'version' must be a string or number. " .
                "Set APP_VERSION in .env or 'version' in config/config.php."
            );
        }

        if (is_string($version) && trim($version) === '') {
            throw new Exception(
                "Invalid configuration: 'version' must not be an empty string. " .
                "Set APP_VERSION in .env or 'version' in config/config.php."
            );
        }

        $forceNonWww = Config::get('forceNonWww');

        if (!is_bool($forceNonWww)) {
            throw new Exception(
                "Invalid configuration: 'forceNonWww' must be a boolean. " .
                "Set FORCE_NON_WWW in .env (1/0) or 'forceNonWww' in config/config.php."
            );
        }

        self::validateOptionalLoggingConfig();
        self::validateOptionalCookieConfig();
        self::validateOptionalProxyConfig();
        self::validateOptionalSecurityHeadersConfig();
        self::validateOptionalCspConfig();
        self::validateOptionalApiDocsConfig();
        self::_validateOptionalDiscoveryConfig();
        self::validateOptionalAdminSecurityConfig();
    }

    /**
     * Validate optional logging keys when present.
     *
     * @return void
     * @throws Exception When a present logging key has the wrong shape.
     */
    private static function validateOptionalLoggingConfig(): void
    {
        $logPath = Config::get('logPath');

        if ($logPath === null) {
        } elseif (!is_string($logPath) || trim($logPath) === '') {
            throw new Exception(
                "Invalid configuration: 'logPath' must be a non-empty string. " .
                "Set LOG_PATH in .env or 'logPath' in config/config.php."
            );
        } elseif (str_contains($logPath, "\0")) {
            throw new Exception(
                "Invalid configuration: 'logPath' must not contain null bytes. " .
                "Set LOG_PATH in .env to a plain path without null bytes or `..` segments."
            );
        } else {
            $normalizedLogPath = str_replace('\\', '/', $logPath);

            if (preg_match('#(^|/)\.\.(/|$)#', $normalizedLogPath) === 1) {
                throw new Exception(
                    "Invalid configuration: 'logPath' must not contain `..` traversal. " .
                    "Set LOG_PATH in .env to a plain path without null bytes or `..` segments."
                );
            }
        }

        $logEnabled = Config::get('logEnabled');

        if ($logEnabled !== null && !is_bool($logEnabled)) {
            throw new Exception(
                "Invalid configuration: 'logEnabled' must be a boolean. " .
                "Set LOG_ENABLED in .env (1/0) or 'logEnabled' in config/config.php."
            );
        }
    }

    /**
     * Validate optional cookie and session keys when present.
     *
     * @return void
     * @throws Exception When a present cookie key has the wrong shape.
     */
    private static function validateOptionalCookieConfig(): void
    {
        $cookiePath = Config::get('cookiePath');

        if ($cookiePath !== null && (!is_string($cookiePath) || trim($cookiePath) === '')) {
            throw new Exception(
                "Invalid configuration: 'cookiePath' must be a non-empty string. " .
                "Set COOKIE_PATH in .env or 'cookiePath' in config/config.php."
            );
        }

        $cookieDomain = Config::get('cookieDomain');

        if ($cookieDomain !== null && !is_string($cookieDomain)) {
            throw new Exception(
                "Invalid configuration: 'cookieDomain' must be a string. " .
                "Set COOKIE_DOMAIN in .env or 'cookieDomain' in config/config.php."
            );
        }

        $cookieSecure = Config::get('cookieSecure');

        if ($cookieSecure !== null && !is_bool($cookieSecure)) {
            throw new Exception(
                "Invalid configuration: 'cookieSecure' must be a boolean. " .
                "Set COOKIE_SECURE in .env (1/0) or 'cookieSecure' in config/config.php."
            );
        }

        $cookieSameSite = Config::get('cookieSameSite');

        if ($cookieSameSite !== null && !in_array($cookieSameSite, ['Lax', 'Strict', 'None'], true)) {
            throw new Exception(
                "Invalid configuration: 'cookieSameSite' must be one of Lax, Strict, None. " .
                "Set COOKIE_SAMESITE in .env or 'cookieSameSite' in config/config.php."
            );
        }

        if ($cookieSameSite === 'None' && $cookieSecure !== true) {
            throw new Exception(
                "Invalid configuration: 'cookieSameSite=None' requires 'cookieSecure=true' (browsers reject None without Secure). " .
                "Set COOKIE_SECURE=1 in .env or 'cookieSecure' in config/config.php."
            );
        }

        $sessionLifetime = Config::get('sessionLifetime');

        if ($sessionLifetime !== null && (!is_int($sessionLifetime) || $sessionLifetime < 0)) {
            throw new Exception(
                "Invalid configuration: 'sessionLifetime' must be an int >= 0. " .
                "Set SESSION_LIFETIME in .env or 'sessionLifetime' in config/config.php."
            );
        }
    }

    /**
     * Validate the optional trusted-proxies list when present.
     *
     * @return void
     * @throws Exception When trustedProxies is present but not a string list.
     */
    private static function validateOptionalProxyConfig(): void
    {
        $trustedProxies = Config::get('trustedProxies');

        if ($trustedProxies === null) {
            return;
        }

        if (!is_array($trustedProxies)) {
            throw new Exception(
                "Invalid configuration: 'trustedProxies' must be an array of IP strings. " .
                "Set TRUSTED_PROXIES in .env (comma-separated) or 'trustedProxies' in config/config.php."
            );
        }

        foreach ($trustedProxies as $proxy) {
            if (!is_string($proxy) || trim($proxy) === '') {
                throw new Exception(
                    "Invalid configuration: 'trustedProxies' must contain non-empty IP strings. " .
                    "Set TRUSTED_PROXIES in .env (comma-separated) or 'trustedProxies' in config/config.php."
                );
            }
        }
    }

    /**
     * Validate the optional security-headers flag when present.
     *
     * @return void
     * @throws Exception When securityHeaders is present but not a boolean.
     */
    private static function validateOptionalSecurityHeadersConfig(): void
    {
        $securityHeaders = Config::get('securityHeaders');

        if ($securityHeaders !== null && !is_bool($securityHeaders)) {
            throw new Exception(
                "Invalid configuration: 'securityHeaders' must be a boolean. " .
                "Set SECURITY_HEADERS in .env (1/0) or 'securityHeaders' in config/config.php."
            );
        }
    }

    /**
     * Validate the optional CSP directive map when present.
     *
     * @return void
     * @throws Exception When csp is present with an invalid directive/source shape.
     */
    private static function validateOptionalCspConfig(): void
    {
        $csp = Config::get('csp');

        if ($csp === null) {
            return;
        }

        if (!is_array($csp)) {
            throw new Exception(
                "Invalid configuration: 'csp' must be an associative array of directive => sources. " .
                "Set 'csp' in config/config.php."
            );
        }

        foreach ($csp as $directive => $sources) {
            if (!is_string($directive) || trim($directive) === '' || !is_array($sources) || $sources === []) {
                throw new Exception(
                    "Invalid configuration: each 'csp' entry must map a non-empty directive name to a non-empty array of sources."
                );
            }

            foreach ($sources as $source) {
                if (!is_string($source) || trim($source) === '') {
                    throw new Exception(
                        "Invalid configuration: 'csp' sources for '{$directive}' must be non-empty strings."
                    );
                }
            }
        }
    }

    /**
     * Validate optional OpenAPI documentation keys when present.
     *
     * @return void
     * @throws Exception When a present apiDocs* key has an invalid shape.
     */
    private static function validateOptionalApiDocsConfig(): void
    {
        $enabled = Config::get('apiDocsEnabled');

        if ($enabled !== null && !is_bool($enabled)) {
            throw new Exception(
                "Invalid configuration: 'apiDocsEnabled' must be a boolean. " .
                "Set API_DOCS_ENABLED in .env (1/0) or 'apiDocsEnabled' in config/config.php."
            );
        }

        $docsPath = Config::get('apiDocsPath');

        if ($docsPath !== null && (!is_string($docsPath) || trim($docsPath) === '' || !str_starts_with(trim($docsPath), '/'))) {
            throw new Exception(
                "Invalid configuration: 'apiDocsPath' must be a non-empty string starting with '/'. " .
                "Set API_DOCS_PATH in .env (e.g. /api/docs) or 'apiDocsPath' in config/config.php."
            );
        }

        $prefix = Config::get('apiDocsPrefix');

        if ($prefix !== null && !is_string($prefix)) {
            throw new Exception(
                "Invalid configuration: 'apiDocsPrefix' must be a string. " .
                "Set API_DOCS_PREFIX in .env (e.g. /api) or 'apiDocsPrefix' in config/config.php."
            );
        }

        $title = Config::get('apiDocsTitle');

        if ($title !== null && (!is_string($title) || trim($title) === '')) {
            throw new Exception(
                "Invalid configuration: 'apiDocsTitle' must be a non-empty string. " .
                "Set API_DOCS_TITLE in .env or 'apiDocsTitle' in config/config.php."
            );
        }

        $version = Config::get('apiDocsVersion');

        if ($version !== null && (!is_string($version) || trim($version) === '')) {
            throw new Exception(
                "Invalid configuration: 'apiDocsVersion' must be a non-empty string. " .
                "Set API_DOCS_VERSION in .env or 'apiDocsVersion' in config/config.php."
            );
        }

        $description = Config::get('apiDocsDescription');

        if ($description !== null && !is_string($description)) {
            throw new Exception(
                "Invalid configuration: 'apiDocsDescription' must be a string. " .
                "Set API_DOCS_DESCRIPTION in .env or 'apiDocsDescription' in config/config.php."
            );
        }

        $ui = Config::get('apiDocsUi');

        if ($ui !== null && (!is_string($ui) || !in_array(strtolower(trim($ui)), OpenApiConfig::ALLOWED_UIS, true))) {
            throw new Exception(
                "Invalid configuration: 'apiDocsUi' must be one of scalar, swagger. " .
                "Set API_DOCS_UI in .env (scalar/swagger) or 'apiDocsUi' in config/config.php."
            );
        }
    }

    /**
     * Validate optional discovery route keys when present.
     *
     * @return void
     * @throws Exception When a present discovery key has an invalid shape.
     */
    private static function _validateOptionalDiscoveryConfig(): void
    {
        self::_validateDiscoveryFlags();
        self::_validateDiscoveryLists();
        self::_validateDiscoveryLlmsConfig();
    }

    /**
     * Validate discovery boolean flags and cache TTL when present.
     *
     * @return void
     * @throws Exception When a flag or TTL has an invalid shape.
     */
    private static function _validateDiscoveryFlags(): void
    {
        $boolKeys = [
            'discoveryEnabled' => 'DISCOVERY_ENABLED',
            'robotsEnabled' => 'ROBOTS_ENABLED',
            'sitemapEnabled' => 'SITEMAP_ENABLED',
            'llmsEnabled' => 'LLMS_ENABLED',
            'robotsAllowIndexing' => 'ROBOTS_ALLOW_INDEXING',
        ];

        foreach ($boolKeys as $configKey => $envKey) {
            $value = Config::get($configKey);

            if ($value !== null && !is_bool($value)) {
                throw new Exception(
                    "Invalid configuration: '{$configKey}' must be a boolean. " .
                    "Set {$envKey} in .env (1/0) or '{$configKey}' in config/config.php."
                );
            }
        }

        $cacheTtl = Config::get('discoveryCacheTtl');

        if ($cacheTtl !== null && (!is_int($cacheTtl) || $cacheTtl < 0)) {
            throw new Exception(
                "Invalid configuration: 'discoveryCacheTtl' must be a non-negative integer. " .
                "Set DISCOVERY_CACHE_TTL in .env or 'discoveryCacheTtl' in config/config.php."
            );
        }
    }

    /**
     * Validate discovery string-list config keys when present.
     *
     * @return void
     * @throws Exception When a list key is not an array of non-empty strings.
     */
    private static function _validateDiscoveryLists(): void
    {
        foreach (['robotsDisallow', 'robotsExtraRules', 'sitemapExcludePaths'] as $listKey) {
            $list = Config::get($listKey);

            if ($list === null) {
                continue;
            }

            if (!is_array($list)) {
                throw new Exception(
                    "Invalid configuration: '{$listKey}' must be an array of strings."
                );
            }

            foreach ($list as $item) {
                if (!is_string($item) || trim($item) === '') {
                    throw new Exception(
                        "Invalid configuration: '{$listKey}' entries must be non-empty strings."
                    );
                }
            }
        }
    }

    /**
     * Validate optional llms.txt metadata and custom section shapes when present.
     *
     * @return void
     * @throws Exception When any llms* key has an invalid shape.
     */
    private static function _validateDiscoveryLlmsConfig(): void
    {
        $siteName = Config::get('llmsSiteName');

        if ($siteName !== null && (!is_string($siteName) || trim($siteName) === '')) {
            throw new Exception(
                "Invalid configuration: 'llmsSiteName' must be a non-empty string."
            );
        }

        $description = Config::get('llmsDescription');

        if ($description !== null && !is_string($description)) {
            throw new Exception(
                "Invalid configuration: 'llmsDescription' must be a string."
            );
        }

        $sections = Config::get('llmsSections');

        if ($sections === null) {
            return;
        }

        if (!is_array($sections)) {
            throw new Exception(
                "Invalid configuration: 'llmsSections' must be an associative array of section => items."
            );
        }

        foreach ($sections as $sectionTitle => $items) {
            if (!is_string($sectionTitle) || trim($sectionTitle) === '' || !is_array($items)) {
                throw new Exception(
                    "Invalid configuration: each 'llmsSections' entry must map a non-empty section title to an array of items."
                );
            }

            foreach ($items as $item) {
                if (!is_array($item)
                    || !isset($item['title'], $item['url'])
                    || !is_string($item['title'])
                    || !is_string($item['url'])
                    || trim($item['title']) === ''
                    || trim($item['url']) === ''
                ) {
                    throw new Exception(
                        "Invalid configuration: each 'llmsSections' item must contain non-empty 'title' and 'url' strings."
                    );
                }

                if (array_key_exists('description', $item) && !is_string($item['description'])) {
                    throw new Exception(
                        "Invalid configuration: 'llmsSections' item 'description' must be a string when present."
                    );
                }
            }
        }
    }

    /**
     * Validate optional admin security threshold environment variables when set.
     *
     * @return void
     * @throws Exception When any present admin security key is not a positive integer.
     */
    private static function validateOptionalAdminSecurityConfig(): void
    {
        $positiveIntKeys = [
            'ADMIN_LOGIN_MAX_ATTEMPTS',
            'ADMIN_LOGIN_IP_MAX_ATTEMPTS',
            'ADMIN_LOGIN_WINDOW_SECONDS',
            'ADMIN_LOGIN_LOCKOUT_SECONDS',
            'ADMIN_SESSION_IDLE_TIMEOUT',
            'ADMIN_LOGIN_RETENTION_DAYS',
        ];

        foreach ($positiveIntKeys as $envKey) {
            $raw = Env::get($envKey);

            if ($raw === null || trim($raw) === '') {
                continue;
            }

            $parsed = filter_var(trim($raw), FILTER_VALIDATE_INT);

            if ($parsed === false || $parsed <= 0) {
                throw new Exception(
                    "Invalid configuration: '{$envKey}' must be a positive integer."
                );
            }
        }
    }
}
