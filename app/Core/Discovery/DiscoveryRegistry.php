<?php
namespace App\Core\Discovery;

/**
 * Programmatic customization registry for robots.txt, sitemap.xml, and llms.txt.
 */
final class DiscoveryRegistry
{
    /** @var array<int, callable> */
    private static array $sitemapProviders = [];

    /** @var array<int, array{title: string, items: callable|array<int, array{title: string, url: string, description?: string}>}> */
    private static array $llmsSections = [];

    /** @var array<int, callable> */
    private static array $robotsCustomizers = [];

    /**
     * Register a callback returning extra sitemap URL entries.
     *
     * @param callable(): array<int, array{loc: string, lastmod?: string, changefreq?: string, priority?: string}> $provider
     * @return void
     */
    public static function addSitemapProvider(callable $provider): void
    {
        self::$sitemapProviders[] = $provider;
    }

    /**
     * Register a custom Markdown section for llms.txt.
     *
     * @param string $title Section heading.
     * @param callable|array<int, array{title: string, url: string, description?: string}> $items Items array or provider callback.
     * @return void
     */
    public static function addLlmsSection(string $title, callable|array $items): void
    {
        $trimmed = trim($title);

        if ($trimmed === '') {
            return;
        }

        self::$llmsSections[] = [
            'title' => $trimmed,
            'items' => $items,
        ];
    }

    /**
     * Register a callback to customize robots.txt directive lines.
     *
     * @param callable(array<int, string>): (array<int, string>|string|null) $customizer
     * @return void
     */
    public static function extendRobots(callable $customizer): void
    {
        self::$robotsCustomizers[] = $customizer;
    }

    /**
     * Return registered sitemap provider callbacks.
     *
     * @return array<int, callable>
     */
    public static function sitemapProviders(): array
    {
        return self::$sitemapProviders;
    }

    /**
     * Return registered custom llms.txt section definitions.
     *
     * @return array<int, array{title: string, items: callable|array<int, array{title: string, url: string, description?: string}>}>
     */
    public static function llmsSections(): array
    {
        return self::$llmsSections;
    }

    /**
     * Return registered robots.txt customizer callbacks.
     *
     * @return array<int, callable>
     */
    public static function robotsCustomizers(): array
    {
        return self::$robotsCustomizers;
    }

    /**
     * Clear all registered hooks.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$sitemapProviders = [];
        self::$llmsSections = [];
        self::$robotsCustomizers = [];
    }

    /**
     * Reset static registry state between PHPUnit test cases.
     *
     * @return void
     */
    public static function resetForTests(): void
    {
        self::reset();
    }
}
