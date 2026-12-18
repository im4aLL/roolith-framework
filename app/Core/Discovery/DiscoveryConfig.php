<?php
namespace App\Core\Discovery;

use App\Core\Env;
use Roolith\Configuration\Config;
use Throwable;

/**
 * Immutable discovery configuration resolved from Config, Env, and safe defaults.
 */
final class DiscoveryConfig
{
    private const DEFAULT_SITE_NAME = 'Roolith Application';
    private const DEFAULT_CACHE_TTL = 3600;

    /**
     * Create a discovery configuration snapshot.
     *
     * @param bool $discoveryEnabled Global discovery routes toggle.
     * @param bool $robotsEnabled Whether /robots.txt is enabled.
     * @param bool $sitemapEnabled Whether /sitemap.xml is enabled.
     * @param bool $llmsEnabled Whether /llms.txt is enabled.
     * @param string $baseUrl Normalized application base URL without trailing slash.
     * @param bool $robotsAllowIndexing Whether crawlers are allowed to index the site.
     * @param array<int, string> $robotsDisallow Disallowed paths when indexing is allowed.
     * @param array<int, string> $robotsExtraRules Additional raw robots.txt directive lines.
     * @param array<int, string> $sitemapExcludePaths Route paths excluded from sitemap.xml.
     * @param string $llmsSiteName Site title for llms.txt.
     * @param bool $hasExplicitSiteName Whether llmsSiteName was explicitly configured.
     * @param string $llmsDescription Optional summary description for llms.txt.
     * @param array<string, array<int, array{title: string, url: string, description?: string}>> $llmsSections Configured llms.txt sections.
     * @param int $cacheTtl Cache TTL in seconds (0 disables caching).
     */
    public function __construct(
        private readonly bool $discoveryEnabled = true,
        private readonly bool $robotsEnabled = true,
        private readonly bool $sitemapEnabled = true,
        private readonly bool $llmsEnabled = true,
        private readonly string $baseUrl = '',
        private readonly bool $robotsAllowIndexing = true,
        private readonly array $robotsDisallow = ['/admin/'],
        private readonly array $robotsExtraRules = [],
        private readonly array $sitemapExcludePaths = [],
        private readonly string $llmsSiteName = self::DEFAULT_SITE_NAME,
        private readonly bool $hasExplicitSiteName = false,
        private readonly string $llmsDescription = '',
        private readonly array $llmsSections = [],
        private readonly int $cacheTtl = self::DEFAULT_CACHE_TTL
    ) {}

    /**
     * Resolve configuration from Config overrides with Env and environment-aware defaults.
     *
     * @return self
     */
    public static function fromEnvironment(): self
    {
        $discoveryEnabled = self::_resolveBool('discoveryEnabled', 'DISCOVERY_ENABLED', true);
        $robotsEnabled = self::_resolveBool('robotsEnabled', 'ROBOTS_ENABLED', true);
        $sitemapEnabled = self::_resolveBool('sitemapEnabled', 'SITEMAP_ENABLED', true);
        $llmsEnabled = self::_resolveBool('llmsEnabled', 'LLMS_ENABLED', true);

        $baseUrl = rtrim(self::_resolveString('baseUrl', 'APP_URL', ''), '/');
        $robotsAllowIndexing = self::_resolveBool('robotsAllowIndexing', 'ROBOTS_ALLOW_INDEXING', Env::is('production'));
        $robotsDisallow = self::_resolveStringList('robotsDisallow', 'ROBOTS_DISALLOW', ['/admin/']);
        $robotsExtraRules = self::_resolveStringList('robotsExtraRules', 'ROBOTS_EXTRA_RULES', []);
        $sitemapExcludePaths = self::_resolveStringList('sitemapExcludePaths', 'SITEMAP_EXCLUDE_PATHS', []);

        $explicitSiteName = self::_resolveOptionalString('llmsSiteName', 'LLMS_SITE_NAME');
        $hasExplicitSiteName = $explicitSiteName !== null && $explicitSiteName !== '';
        $llmsSiteName = $hasExplicitSiteName
            ? $explicitSiteName
            : self::_resolveString('appName', 'APP_NAME', self::DEFAULT_SITE_NAME);

        if ($llmsSiteName === '') {
            $llmsSiteName = self::DEFAULT_SITE_NAME;
        }

        $llmsDescription = self::_resolveString('llmsDescription', 'LLMS_DESCRIPTION', '');
        $llmsSections = self::_resolveLlmsSections();
        $defaultTtl = Env::isDevelopment() ? 0 : self::DEFAULT_CACHE_TTL;
        $cacheTtl = self::_resolveNonNegativeInt('discoveryCacheTtl', 'DISCOVERY_CACHE_TTL', $defaultTtl);

        return new self(
            $discoveryEnabled,
            $robotsEnabled,
            $sitemapEnabled,
            $llmsEnabled,
            $baseUrl,
            $robotsAllowIndexing,
            $robotsDisallow,
            $robotsExtraRules,
            $sitemapExcludePaths,
            $llmsSiteName,
            $hasExplicitSiteName,
            $llmsDescription,
            $llmsSections,
            $cacheTtl
        );
    }

    /**
     * Return whether discovery routes are globally enabled.
     *
     * @return bool
     */
    public function isDiscoveryEnabled(): bool
    {
        return $this->discoveryEnabled;
    }

    /**
     * Return whether /robots.txt is enabled.
     *
     * @return bool
     */
    public function isRobotsEnabled(): bool
    {
        return $this->discoveryEnabled && $this->robotsEnabled;
    }

    /**
     * Return whether /sitemap.xml is enabled.
     *
     * @return bool
     */
    public function isSitemapEnabled(): bool
    {
        return $this->discoveryEnabled && $this->sitemapEnabled;
    }

    /**
     * Return whether /llms.txt is enabled.
     *
     * @return bool
     */
    public function isLlmsEnabled(): bool
    {
        return $this->discoveryEnabled && $this->llmsEnabled;
    }

    /**
     * Return the normalized application base URL without trailing slash.
     *
     * @return string
     */
    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Return whether crawlers are allowed to index the site.
     *
     * @return bool
     */
    public function robotsAllowIndexing(): bool
    {
        return $this->robotsAllowIndexing;
    }

    /**
     * Return disallowed path prefixes for robots.txt.
     *
     * @return array<int, string>
     */
    public function robotsDisallow(): array
    {
        return $this->robotsDisallow;
    }

    /**
     * Return extra raw directives for robots.txt.
     *
     * @return array<int, string>
     */
    public function robotsExtraRules(): array
    {
        return $this->robotsExtraRules;
    }

    /**
     * Return route paths excluded from sitemap.xml.
     *
     * @return array<int, string>
     */
    public function sitemapExcludePaths(): array
    {
        return $this->sitemapExcludePaths;
    }

    /**
     * Return the site title for llms.txt.
     *
     * @return string
     */
    public function llmsSiteName(): string
    {
        return $this->llmsSiteName;
    }

    /**
     * Return whether llmsSiteName was explicitly configured.
     *
     * @return bool
     */
    public function hasExplicitSiteName(): bool
    {
        return $this->hasExplicitSiteName;
    }

    /**
     * Return the optional site description for llms.txt.
     *
     * @return string
     */
    public function llmsDescription(): string
    {
        return $this->llmsDescription;
    }

    /**
     * Return configured custom sections for llms.txt.
     *
     * @return array<string, array<int, array{title: string, url: string, description?: string}>>
     */
    public function llmsSections(): array
    {
        return $this->llmsSections;
    }

    /**
     * Return the HTTP and file cache TTL in seconds.
     *
     * @return int
     */
    public function cacheTtl(): int
    {
        return $this->cacheTtl;
    }

    /**
     * Resolve a boolean setting from Config then Env.
     *
     * @param string $configKey Config key name.
     * @param string $envKey Environment variable name.
     * @param bool $default Fallback default.
     * @return bool
     */
    private static function _resolveBool(string $configKey, string $envKey, bool $default): bool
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
    private static function _resolveString(string $configKey, string $envKey, string $default): string
    {
        $resolved = self::_resolveOptionalString($configKey, $envKey);

        return $resolved ?? $default;
    }

    /**
     * Resolve an optional string setting from Config then Env.
     *
     * @param string $configKey Config key name.
     * @param string $envKey Environment variable name.
     * @return string|null
     */
    private static function _resolveOptionalString(string $configKey, string $envKey): ?string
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
                return null;
            }

            return trim($raw);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Resolve a non-negative integer setting from Config then Env.
     *
     * @param string $configKey Config key name.
     * @param string $envKey Environment variable name.
     * @param int $default Fallback default.
     * @return int
     */
    private static function _resolveNonNegativeInt(string $configKey, string $envKey, int $default): int
    {
        try {
            $configured = Config::get($configKey);

            if (is_int($configured) && $configured >= 0) {
                return $configured;
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get($envKey);

            if ($raw === null || trim($raw) === '') {
                return $default;
            }

            $parsed = filter_var(trim($raw), FILTER_VALIDATE_INT);

            if ($parsed !== false && $parsed >= 0) {
                return $parsed;
            }
        } catch (Throwable) {
        }

        return $default;
    }

    /**
     * Resolve a list of strings from Config array or comma/newline-separated Env string.
     *
     * @param string $configKey Config key name.
     * @param string $envKey Environment variable name.
     * @param array<int, string> $default Fallback default.
     * @return array<int, string>
     */
    private static function _resolveStringList(string $configKey, string $envKey, array $default): array
    {
        try {
            $configured = Config::get($configKey);

            if (is_array($configured)) {
                return self::_normalizeStringArray($configured);
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get($envKey);

            if ($raw === null) {
                return $default;
            }

            $parts = preg_split('/[\r\n,]+/', $raw);

            if (!is_array($parts)) {
                return $default;
            }

            return self::_normalizeStringArray($parts);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Filter and trim an array of values into a list of non-empty strings.
     *
     * @param array<mixed> $items Raw items.
     * @return array<int, string>
     */
    private static function _normalizeStringArray(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }

            $trimmed = trim($item);

            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        return $normalized;
    }

    /**
     * Resolve optional llmsSections map from Config.
     *
     * @return array<string, array<int, array{title: string, url: string, description?: string}>>
     */
    private static function _resolveLlmsSections(): array
    {
        try {
            $configured = Config::get('llmsSections');
        } catch (Throwable) {
            return [];
        }

        if (!is_array($configured)) {
            return [];
        }

        $sections = [];

        foreach ($configured as $sectionTitle => $items) {
            if (!is_string($sectionTitle) || trim($sectionTitle) === '' || !is_array($items)) {
                continue;
            }

            $normalizedItems = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $title = isset($item['title']) && is_string($item['title']) ? trim($item['title']) : '';
                $url = isset($item['url']) && is_string($item['url']) ? trim($item['url']) : '';

                if ($title === '' || $url === '') {
                    continue;
                }

                $entry = ['title' => $title, 'url' => $url];

                if (isset($item['description']) && is_string($item['description']) && trim($item['description']) !== '') {
                    $entry['description'] = trim($item['description']);
                }

                $normalizedItems[] = $entry;
            }

            if ($normalizedItems !== []) {
                $sections[trim($sectionTitle)] = $normalizedItems;
            }
        }

        return $sections;
    }
}
