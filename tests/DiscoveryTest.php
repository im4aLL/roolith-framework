<?php
namespace Tests;

use App\Core\ConfigValidator;
use App\Core\Discovery\CmsContentProvider;
use App\Core\Discovery\CmsContentProviderInterface;
use App\Core\Discovery\DiscoveryConfig;
use App\Core\Discovery\DiscoveryRegistry;
use App\Core\Discovery\DiscoveryResponseCache;
use App\Core\Discovery\DiscoveryRouteRegistrar;
use App\Core\Discovery\LlmsBuilder;
use App\Core\Discovery\RobotsBuilder;
use App\Core\Discovery\SitemapBuilder;
use App\Core\Exceptions\Exception;
use App\Core\OpenApi\OpenApiConfig;
use App\Core\OpenApi\OpenApiGenerator;
use App\Core\RequestTelemetry;
use App\Core\Response;
use App\Core\RouterFactory;
use App\Core\RouterResponse;
use App\Middlewares\AuthMiddleware;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Roolith\Caching\Cache\CacheFactory;
use Roolith\Configuration\Config;
use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Router;

/**
 * Tests default /robots.txt, /sitemap.xml, and /llms.txt discovery routes,
 * override precedence, CMS enrichment, caching/ETag, and exclusions.
 */
final class DiscoveryTest extends TestCase
{
    /** @var array<int, string> */
    private const ENV_KEYS = [
        'APP_ENV',
        'APP_URL',
        'APP_NAME',
        'DISCOVERY_ENABLED',
        'ROBOTS_ENABLED',
        'SITEMAP_ENABLED',
        'LLMS_ENABLED',
        'ROBOTS_ALLOW_INDEXING',
        'ROBOTS_DISALLOW',
        'ROBOTS_EXTRA_RULES',
        'SITEMAP_EXCLUDE_PATHS',
        'LLMS_SITE_NAME',
        'LLMS_DESCRIPTION',
        'DISCOVERY_CACHE_TTL',
        'API_DOCS_ENABLED',
        'API_DOCS_PATH',
    ];

    /** @var mixed */
    private mixed $originalConfigInstance = null;

    /** @var array<string, mixed> */
    private array $originalConfigArray = [];

    /** @var array<string, mixed> */
    private array $envBackup = [];

    /** @var array<string, bool> */
    private array $envExists = [];

    /** @var array<string, mixed> */
    private array $serverBackup = [];

    /** @var array<string, bool> */
    private array $serverExists = [];

    /** @var array<string, string|false> */
    private array $getenvBackup = [];

    /** @var string|null */
    private ?string $originalMethod = null;

    /** @var string|null */
    private ?string $originalUri = null;

    /** @var string|null */
    private ?string $originalIfNoneMatch = null;

    /** @var array<int, string> */
    private array $tempDirs = [];

    /**
     * Snapshot Config, Env, and server request state before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__));
        }

        if (!defined('ROOLITH_CONFIG_ROOT')) {
            define('ROOLITH_CONFIG_ROOT', APP_ROOT . '/config');
        }

        $ref = new ReflectionClass(Config::class);
        $this->originalConfigInstance = $ref->getProperty('instance')->getValue();
        $this->originalConfigArray = $ref->getProperty('configArray')->getValue();

        foreach (self::ENV_KEYS as $key) {
            $this->envExists[$key] = array_key_exists($key, $_ENV);
            $this->envBackup[$key] = $this->envExists[$key] ? $_ENV[$key] : null;
            $this->serverExists[$key] = array_key_exists($key, $_SERVER);
            $this->serverBackup[$key] = $this->serverExists[$key] ? $_SERVER[$key] : null;
            $this->getenvBackup[$key] = getenv($key);
            $this->_unsetEnvKey($key);
        }

        $this->originalMethod = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : null;
        $this->originalUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : null;
        $this->originalIfNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? (string) $_SERVER['HTTP_IF_NONE_MATCH'] : null;

        DiscoveryRegistry::resetForTests();
        RouterFactory::resetForTests();
    }

    /**
     * Restore Config, Env, server state, and static registries after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        DiscoveryRegistry::resetForTests();
        RouterFactory::resetForTests();

        $ref = new ReflectionClass(Config::class);
        $ref->getProperty('instance')->setValue(null, $this->originalConfigInstance);
        $ref->getProperty('configArray')->setValue(null, $this->originalConfigArray);

        foreach (self::ENV_KEYS as $key) {
            if ($this->envExists[$key]) {
                $_ENV[$key] = $this->envBackup[$key];
            } else {
                unset($_ENV[$key]);
            }

            if ($this->serverExists[$key]) {
                $_SERVER[$key] = $this->serverBackup[$key];
            } else {
                unset($_SERVER[$key]);
            }

            $original = $this->getenvBackup[$key];

            if ($original === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $original);
            }
        }

        if ($this->originalMethod !== null) {
            $_SERVER['REQUEST_METHOD'] = $this->originalMethod;
        } else {
            unset($_SERVER['REQUEST_METHOD']);
        }

        if ($this->originalUri !== null) {
            $_SERVER['REQUEST_URI'] = $this->originalUri;
        } else {
            unset($_SERVER['REQUEST_URI']);
        }

        if ($this->originalIfNoneMatch !== null) {
            $_SERVER['HTTP_IF_NONE_MATCH'] = $this->originalIfNoneMatch;
        } else {
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
        }

        foreach ($this->tempDirs as $dir) {
            $this->_removeDirectory($dir);
        }

        $this->tempDirs = [];
    }

    /**
     * Response::xml() sets XML Content-Type and preserves custom headers.
     *
     * @return void
     */
    public function testResponseXmlHelper(): void
    {
        $response = Response::xml('<urlset/>', 200, ['X-Custom' => '1']);

        $this->assertSame(200, $response->status());
        $this->assertSame('<urlset/>', $response->body());
        $this->assertSame('application/xml; charset=UTF-8', $response->header('Content-Type'));
        $this->assertSame('1', $response->header('X-Custom'));
    }

    /**
     * DiscoveryConfig defaults to enabled with environment-aware indexing and cache TTL.
     *
     * @return void
     */
    public function testDiscoveryConfigDefaultsAndOverrides(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/app/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $this->_setEnvKey('APP_ENV', 'production');
        $prodConfig = DiscoveryConfig::fromEnvironment();

        $this->assertTrue($prodConfig->isDiscoveryEnabled());
        $this->assertTrue($prodConfig->isRobotsEnabled());
        $this->assertTrue($prodConfig->isSitemapEnabled());
        $this->assertTrue($prodConfig->isLlmsEnabled());
        $this->assertSame('https://example.com/app', $prodConfig->baseUrl());
        $this->assertTrue($prodConfig->robotsAllowIndexing());
        $this->assertSame(3600, $prodConfig->cacheTtl());

        $this->_setEnvKey('APP_ENV', 'development');
        $devConfig = DiscoveryConfig::fromEnvironment();

        $this->assertFalse($devConfig->robotsAllowIndexing());
        $this->assertSame(0, $devConfig->cacheTtl());

        $this->_setEnvKey('APP_ENV', 'staging');
        $stagingConfig = DiscoveryConfig::fromEnvironment();

        $this->assertFalse($stagingConfig->robotsAllowIndexing());
        $this->assertSame(3600, $stagingConfig->cacheTtl());

        $this->_setEnvKey('ROBOTS_ALLOW_INDEXING', '1');
        $this->_setEnvKey('DISCOVERY_CACHE_TTL', '120');
        $this->_setEnvKey('LLMS_SITE_NAME', 'My Docs');
        $overrideConfig = DiscoveryConfig::fromEnvironment();

        $this->assertTrue($overrideConfig->robotsAllowIndexing());
        $this->assertSame(120, $overrideConfig->cacheTtl());
        $this->assertSame('My Docs', $overrideConfig->llmsSiteName());
    }

    /**
     * RobotsBuilder renders production/dev rules, sanitizes CRLF, and omits Sitemap when disabled.
     *
     * @return void
     */
    public function testRobotsBuilderDirectivesAndSanitization(): void
    {
        $prodConfig = new DiscoveryConfig(
            baseUrl: 'https://example.com',
            robotsAllowIndexing: true,
            robotsDisallow: ['/admin/', "/private/\r\nX-Injected: evil"],
            robotsExtraRules: ["Crawl-delay: 5\nDisallow: /bad"]
        );

        $output = (new RobotsBuilder())->build($prodConfig);

        $this->assertStringContainsString("User-agent: *\nAllow: /\nDisallow: /admin/\n", $output);
        $this->assertStringContainsString("Disallow: /private/X-Injected: evil\n", $output);
        $this->assertStringContainsString("Crawl-delay: 5Disallow: /bad\n", $output);
        $this->assertStringContainsString("Sitemap: https://example.com/sitemap.xml\n", $output);

        $devConfig = new DiscoveryConfig(
            sitemapEnabled: false,
            baseUrl: 'https://example.com',
            robotsAllowIndexing: false
        );

        $devOutput = (new RobotsBuilder())->build($devConfig);

        $this->assertSame("User-agent: *\nDisallow: /\n", $devOutput);
    }

    /**
     * SitemapBuilder filters non-public routes, escapes XML, and normalizes subdirectory baseUrl.
     *
     * @return void
     */
    public function testSitemapBuilderFilteringEscapingAndSubdirectoryUrls(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/sub/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'apiDocsEnabled' => true,
            'apiDocsPath' => '/api/docs',
        ]);

        $config = DiscoveryConfig::fromEnvironment();
        $routes = [
            ['method' => 'GET', 'path' => '/'],
            ['method' => 'GET', 'path' => '/about'],
            ['method' => 'GET', 'path' => '/about'],
            ['method' => 'POST', 'path' => '/contact'],
            ['method' => 'GET', 'path' => '/users/{id}'],
            ['method' => 'GET', 'path' => '/admin/users'],
            ['method' => 'GET', 'path' => '/dashboard', 'middleware' => [AuthMiddleware::class]],
            ['method' => 'GET', 'path' => '/old', 'redirect' => '/about'],
            ['method' => 'GET', 'path' => '/api/docs'],
            ['method' => 'GET', 'path' => '/robots.txt'],
        ];

        DiscoveryRegistry::addSitemapProvider(static function (): array {
            return [
                ['loc' => '/custom?a=1&b="2"', 'lastmod' => '2026-01-15T10:00:00Z', 'priority' => '0.8'],
            ];
        });

        $xml = (new SitemapBuilder($this->_nullCmsProvider()))->build($routes, $config);

        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<loc>https://example.com/sub/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/sub/about</loc>', $xml);
        $this->assertSame(1, substr_count($xml, '<loc>https://example.com/sub/about</loc>'));
        $this->assertStringContainsString('<loc>https://example.com/sub/custom?a=1&amp;b=&quot;2&quot;</loc>', $xml);
        $this->assertStringNotContainsString('/contact', $xml);
        $this->assertStringNotContainsString('{id}', $xml);
        $this->assertStringNotContainsString('/admin/users', $xml);
        $this->assertStringNotContainsString('/dashboard', $xml);
        $this->assertStringNotContainsString('/old', $xml);
        $this->assertStringNotContainsString('/api/docs', $xml);
    }

    /**
     * LlmsBuilder renders llmstxt.org Markdown with OpenAPI spec and custom sections.
     *
     * @return void
     */
    public function testLlmsBuilderMarkdownStructureAndHooks(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'apiDocsEnabled' => true,
            'apiDocsPath' => '/api/docs',
            'llmsSiteName' => 'Acme Portal',
            'llmsDescription' => 'Fast PHP services.',
        ]);

        DiscoveryRegistry::addLlmsSection('Guides', [
            ['title' => 'Quickstart', 'url' => '/guides/quickstart', 'description' => 'Get started in 5m'],
        ]);

        $config = DiscoveryConfig::fromEnvironment();
        $routes = [
            ['method' => 'GET', 'path' => '/'],
            ['method' => 'GET', 'path' => '/pricing'],
            ['method' => 'GET', 'path' => '/dashboard', 'middleware' => [AuthMiddleware::class]],
        ];

        $md = (new LlmsBuilder($this->_nullCmsProvider()))->build($routes, $config);

        $this->assertStringContainsString("# Acme Portal\n\n> Fast PHP services.", $md);
        $this->assertStringContainsString("## Pages\n\n- [Home](https://example.com/)\n- [Pricing](https://example.com/pricing)", $md);
        $this->assertStringContainsString("## Guides\n\n- [Quickstart](https://example.com/guides/quickstart): Get started in 5m", $md);
        $this->assertStringContainsString("## Optional\n\n- [Sitemap](https://example.com/sitemap.xml):", $md);
        $this->assertStringContainsString('- [OpenAPI Specification](https://example.com/api/docs/openapi.json):', $md);
        $this->assertStringNotContainsString('/dashboard', $md);
    }

    /**
     * Router integration dispatches /robots.txt, /sitemap.xml, and /llms.txt with correct headers.
     *
     * @return void
     */
    public function testRouterDispatchesAllThreeDiscoveryEndpoints(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);
        $this->_setEnvKey('APP_ENV', 'production');

        $router = $this->_createRouter();
        $router->get('/', static fn (): string => 'Home');
        DiscoveryRouteRegistrar::register($router, DiscoveryConfig::fromEnvironment(), $this->_nullCmsProvider());

        $robots = $this->_dispatch($router, 'GET', '/robots.txt');
        $this->assertSame(200, $robots['status']);
        $this->assertStringContainsString('User-agent: *', $robots['body']);
        $this->assertStringContainsString('Sitemap: https://example.com/sitemap.xml', $robots['body']);

        $sitemap = $this->_dispatch($router, 'GET', '/sitemap.xml');
        $this->assertSame(200, $sitemap['status']);
        $this->assertStringContainsString('<loc>https://example.com/</loc>', $sitemap['body']);

        $llms = $this->_dispatch($router, 'GET', '/llms.txt');
        $this->assertSame(200, $llms['status']);
        $this->assertStringContainsString('# Roolith Application', $llms['body']);
    }

    /**
     * User-defined routes override default discovery routes, and discovery beats CMS /{slug}.
     *
     * @return void
     */
    public function testOverridePrecedenceAndCmsSlugCatchAll(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $router = $this->_createRouter();
        $router->get('/robots.txt', static fn (): Response => Response::text("Custom robots\n"));
        DiscoveryRouteRegistrar::register($router, DiscoveryConfig::fromEnvironment(), $this->_nullCmsProvider());
        $router->get('/{slug}', static fn (string $slug): string => 'CMS:' . $slug);

        $robots = $this->_dispatch($router, 'GET', '/robots.txt');
        $this->assertSame("Custom robots\n", $robots['body']);

        $sitemap = $this->_dispatch($router, 'GET', '/sitemap.xml');
        $this->assertStringContainsString('<urlset', $sitemap['body']);
        $this->assertStringNotContainsString('CMS:', $sitemap['body']);

        $cmsPage = $this->_dispatch($router, 'GET', '/about-us');
        $this->assertSame('CMS:about-us', $cmsPage['body']);
    }

    /**
     * POST /robots.txt returns 405 Method Not Allowed with and without CMS /{slug}.
     *
     * @return void
     */
    public function testNonGetMethodReturns405(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/robots.txt';
        $routerResponse = new RouterResponse();
        $router = new Router([], $routerResponse, new RouterRequest());
        DiscoveryRouteRegistrar::register($router, DiscoveryConfig::fromEnvironment(), $this->_nullCmsProvider());

        $withoutCms = $this->_dispatch($router, 'POST', '/robots.txt', $routerResponse);
        $this->assertSame(405, $withoutCms['status']);
        $this->assertStringContainsString('Allowed: GET', $withoutCms['body']);

        $routerWithCmsResponse = new RouterResponse();
        $routerWithCms = new Router([], $routerWithCmsResponse, new RouterRequest());
        DiscoveryRouteRegistrar::register($routerWithCms, DiscoveryConfig::fromEnvironment(), $this->_nullCmsProvider());
        $routerWithCms->get('/{slug}', static fn (string $slug): string => 'CMS:' . $slug);

        $withCms = $this->_dispatch($routerWithCms, 'POST', '/robots.txt', $routerWithCmsResponse);
        $this->assertSame(405, $withCms['status']);
        $this->assertStringContainsString('Allowed: GET', $withCms['body']);
    }

    /**
     * CMS provider enriches sitemap.xml and llms.txt; CmsContentProvider without DB returns empty.
     *
     * @return void
     */
    public function testCmsEnrichmentAndZeroDbSafety(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'database' => null,
        ]);

        $realProvider = new CmsContentProvider();
        $this->assertFalse($realProvider->isAvailable());
        $this->assertSame([], $realProvider->getPublishedPages());

        $stubProvider = new class () implements CmsContentProviderInterface {
            public function isAvailable(): bool
            {
                return true;
            }

            public function getPublishedPages(): array
            {
                return [['title' => 'About Us', 'slug' => 'about-us', 'updated_at' => '2026-02-01 12:00:00']];
            }

            public function getPublishedBlogs(): array
            {
                return [['title' => 'Launch Post', 'slug' => 'launch-post', 'updated_at' => '2026-02-02 09:30:00']];
            }

            public function getCategories(): array
            {
                return [['name' => 'News', 'slug' => 'news', 'updated_at' => null]];
            }

            public function getSiteMetadata(): array
            {
                return ['title' => 'CMS Site', 'description' => 'CMS powered site'];
            }
        };

        $config = DiscoveryConfig::fromEnvironment();
        $xml = (new SitemapBuilder($stubProvider))->build([], $config);
        $md = (new LlmsBuilder($stubProvider))->build([], $config);

        $this->assertStringContainsString('<loc>https://example.com/about-us</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/blog/launch-post</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/categories/news</loc>', $xml);
        $this->assertStringContainsString('<lastmod>', $xml);

        $this->assertStringContainsString("# CMS Site\n\n> CMS powered site", $md);
        $this->assertStringContainsString('## Blog', $md);
        $this->assertStringContainsString('## Categories', $md);
        $this->assertStringContainsString('- [Launch Post](https://example.com/blog/launch-post)', $md);
    }

    /**
     * RFC 9110 If-None-Match matching, 304 Not Modified, and stateless session skip detection.
     *
     * @return void
     */
    public function testCachingEtagIfNoneMatchAndStatelessSessionDetection(): void
    {
        $etag = '"abc123"';
        $this->assertTrue(DiscoveryRouteRegistrar::matchesIfNoneMatch('"abc123"', $etag));
        $this->assertTrue(DiscoveryRouteRegistrar::matchesIfNoneMatch('W/"abc123"', $etag));
        $this->assertTrue(DiscoveryRouteRegistrar::matchesIfNoneMatch('"other", W/"abc123"', $etag));
        $this->assertTrue(DiscoveryRouteRegistrar::matchesIfNoneMatch('*', $etag));
        $this->assertFalse(DiscoveryRouteRegistrar::matchesIfNoneMatch('"different"', $etag));

        $this->assertTrue(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/robots.txt', 'GET', 'https://example.com/'));
        $this->assertTrue(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/app/sitemap.xml', 'HEAD', 'https://example.com/app/'));
        $this->assertFalse(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/robots.txt', 'POST', 'https://example.com/'));
        $this->assertFalse(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/about', 'GET', 'https://example.com/'));

        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);
        $this->_setEnvKey('APP_ENV', 'production');

        $routerResponse = new RouterResponse();
        $router = new Router([], $routerResponse, new RouterRequest());
        DiscoveryRouteRegistrar::register($router, DiscoveryConfig::fromEnvironment(), $this->_nullCmsProvider());

        $first = $this->_dispatch($router, 'GET', '/robots.txt', $routerResponse);
        $this->assertSame(200, $first['status']);
        $computedEtag = '"' . hash('sha256', $first['body']) . '"';

        $_SERVER['HTTP_IF_NONE_MATCH'] = 'W/' . $computedEtag;
        $notModified = $this->_dispatch($router, 'GET', '/robots.txt', $routerResponse);
        $this->assertSame(304, $notModified['status']);
        $this->assertSame('', $notModified['body']);
    }

    /**
     * RequestTelemetry and OpenApiGenerator exclude discovery paths, and ConfigValidator checks shapes.
     *
     * @return void
     */
    public function testTelemetryOpenApiExclusionsAndConfigValidation(): void
    {
        $this->assertTrue(RequestTelemetry::isSystemDiscoveryPath('/robots.txt', 'https://example.com/'));
        $this->assertTrue(RequestTelemetry::isSystemDiscoveryPath('/sub/sitemap.xml', 'https://example.com/sub/'));
        $this->assertTrue(RequestTelemetry::isSystemDiscoveryPath('/llms.txt', 'https://example.com/'));
        $this->assertFalse(RequestTelemetry::isSystemDiscoveryPath('/about', 'https://example.com/'));

        $openApi = new OpenApiGenerator(new OpenApiConfig(enabled: true));
        $spec = $openApi->generate([
            ['method' => 'GET', 'path' => '/robots.txt'],
            ['method' => 'GET', 'path' => '/sitemap.xml'],
            ['method' => 'GET', 'path' => '/llms.txt'],
            ['method' => 'GET', 'path' => '/api/health'],
        ]);

        $this->assertArrayNotHasKey('/robots.txt', $spec['paths']);
        $this->assertArrayNotHasKey('/sitemap.xml', $spec['paths']);
        $this->assertArrayNotHasKey('/llms.txt', $spec['paths']);
        $this->assertArrayHasKey('/api/health', $spec['paths']);

        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'discoveryCacheTtl' => -1,
        ]);

        $this->expectException(Exception::class);
        ConfigValidator::validate();
    }

    /**
     * Global and per-endpoint toggles disable mounting and stateless session skip.
     *
     * @return void
     */
    public function testGlobalAndPerEndpointToggles(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $this->_setEnvKey('DISCOVERY_ENABLED', '0');
        $router = $this->_createRouter();
        $this->assertFalse(DiscoveryRouteRegistrar::register($router));
        $this->assertCount(0, $router->getRouteList());
        $this->assertFalse(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/robots.txt', 'GET', 'https://example.com/'));

        $this->_setEnvKey('DISCOVERY_ENABLED', '1');
        $this->_setEnvKey('ROBOTS_ENABLED', '0');
        $this->_setEnvKey('SITEMAP_ENABLED', '0');
        $this->_setEnvKey('LLMS_ENABLED', '1');

        $partialRouter = $this->_createRouter();
        $this->assertTrue(DiscoveryRouteRegistrar::register($partialRouter, null, $this->_nullCmsProvider()));
        $paths = array_column($partialRouter->getRouteList(), 'path');
        $this->assertSame(['/llms.txt'], $paths);
        $this->assertFalse(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/robots.txt', 'GET', 'https://example.com/'));
        $this->assertTrue(DiscoveryRouteRegistrar::isStatelessDiscoveryRequest('/llms.txt', 'GET', 'https://example.com/'));
    }

    /**
     * DiscoveryRegistry::extendRobots() and callable addLlmsSection() customize output.
     *
     * @return void
     */
    public function testRegistryExtendRobotsAndCallableLlmsSection(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);
        $this->_setEnvKey('APP_ENV', 'production');

        DiscoveryRegistry::extendRobots(static function (array $lines): array {
            $lines[] = 'Disallow: /internal/';

            return $lines;
        });

        DiscoveryRegistry::addLlmsSection('Dynamic', static function (): array {
            return [
                ['title' => 'Status', 'url' => '/status', 'description' => 'Service health'],
            ];
        });

        $config = DiscoveryConfig::fromEnvironment();
        $robots = (new RobotsBuilder())->build($config);
        $llms = (new LlmsBuilder($this->_nullCmsProvider()))->build([], $config);

        $this->assertStringContainsString("Disallow: /internal/\n", $robots);
        $this->assertStringContainsString("## Dynamic\n\n- [Status](https://example.com/status): Service health", $llms);
    }

    /**
     * sitemapExcludePaths filters exact paths and /* wildcards across static and CMS items.
     *
     * @return void
     */
    public function testSitemapExcludePathsFiltersStaticAndCmsEntries(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'sitemapExcludePaths' => ['/secret', '/private/*', '/blog/draft-leak', '/categories/hidden'],
        ]);

        $stubCms = new class () implements CmsContentProviderInterface {
            public function isAvailable(): bool
            {
                return true;
            }

            public function getPublishedPages(): array
            {
                return [
                    ['title' => 'Public', 'slug' => 'public', 'updated_at' => null],
                    ['title' => 'Private Sub', 'slug' => 'private/page', 'updated_at' => null],
                ];
            }

            public function getPublishedBlogs(): array
            {
                return [
                    ['title' => 'Visible Post', 'slug' => 'visible-post', 'updated_at' => null],
                    ['title' => 'Leak Post', 'slug' => 'draft-leak', 'updated_at' => null],
                ];
            }

            public function getCategories(): array
            {
                return [
                    ['name' => 'General', 'slug' => 'general', 'updated_at' => null],
                    ['name' => 'Hidden', 'slug' => 'hidden', 'updated_at' => null],
                ];
            }

            public function getSiteMetadata(): array
            {
                return ['title' => null, 'description' => null];
            }
        };

        $config = DiscoveryConfig::fromEnvironment();
        $routes = [
            ['method' => 'GET', 'path' => '/'],
            ['method' => 'GET', 'path' => '/secret'],
            ['method' => 'GET', 'path' => '/private/docs'],
        ];

        $xml = (new SitemapBuilder($stubCms))->build($routes, $config);
        $md = (new LlmsBuilder($stubCms))->build($routes, $config);

        $this->assertStringContainsString('<loc>https://example.com/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/public</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/blog/visible-post</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/categories/general</loc>', $xml);
        $this->assertStringNotContainsString('/secret', $xml);
        $this->assertStringNotContainsString('/private/', $xml);
        $this->assertStringNotContainsString('/blog/draft-leak', $xml);
        $this->assertStringNotContainsString('/categories/hidden', $xml);

        $this->assertStringContainsString('https://example.com/public', $md);
        $this->assertStringNotContainsString('/secret', $md);
        $this->assertStringNotContainsString('/private/', $md);
        $this->assertStringNotContainsString('/blog/draft-leak', $md);
        $this->assertStringNotContainsString('/categories/hidden', $md);
    }

    /**
     * Cacheable responses emit exact Content-Type, Cache-Control, and ETag headers,
     * and malformed If-None-Match values are rejected per RFC 9110.
     *
     * @return void
     */
    public function testResponseHeadersAndStrictIfNoneMatchValidation(): void
    {
        $robotsRes = DiscoveryResponseCache::buildCacheableResponse("User-agent: *\n", 'text/plain; charset=UTF-8', 3600);
        $this->assertSame(200, $robotsRes->status());
        $this->assertSame('text/plain; charset=UTF-8', $robotsRes->header('Content-Type'));
        $this->assertSame('public, max-age=3600', $robotsRes->header('Cache-Control'));
        $this->assertSame('"' . hash('sha256', "User-agent: *\n") . '"', $robotsRes->header('ETag'));

        $sitemapRes = DiscoveryResponseCache::buildCacheableResponse('<urlset/>', 'application/xml; charset=UTF-8', 0);
        $this->assertSame('application/xml; charset=UTF-8', $sitemapRes->header('Content-Type'));
        $this->assertSame('no-cache', $sitemapRes->header('Cache-Control'));

        $llmsRes = DiscoveryResponseCache::buildCacheableResponse('# App', 'text/markdown; charset=UTF-8', 3600);
        $this->assertSame('text/markdown; charset=UTF-8', $llmsRes->header('Content-Type'));

        $etag = '"abc123"';
        $this->assertFalse(DiscoveryResponseCache::matchesIfNoneMatch('"other", *', $etag));
        $this->assertFalse(DiscoveryResponseCache::matchesIfNoneMatch('invalid*value', $etag));
        $this->assertFalse(DiscoveryResponseCache::matchesIfNoneMatch('abc123', $etag));
    }

    /**
     * DiscoveryResponseCache hits, expires, and invalidates when config changes.
     *
     * @return void
     */
    public function testDiscoveryResponseFileCacheHitMissAndConfigInvalidation(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $tempDir = sys_get_temp_dir() . '/roolith_discovery_cache_' . bin2hex(random_bytes(4));
        $this->tempDirs[] = $tempDir;

        $configA = new DiscoveryConfig(baseUrl: 'https://example.com', cacheTtl: 60);
        $calls = 0;
        $generator = static function () use (&$calls): string {
            $calls++;

            return 'body-' . $calls;
        };

        $first = DiscoveryResponseCache::resolveCachedBody('sitemap', $configA, true, $generator, $tempDir);
        $second = DiscoveryResponseCache::resolveCachedBody('sitemap', $configA, true, $generator, $tempDir);

        $this->assertSame('body-1', $first);
        $this->assertSame('body-1', $second);
        $this->assertSame(1, $calls);

        $configB = new DiscoveryConfig(baseUrl: 'https://other.example.com', cacheTtl: 60);
        $third = DiscoveryResponseCache::resolveCachedBody('sitemap', $configB, true, $generator, $tempDir);

        $this->assertSame('body-2', $third);
        $this->assertSame(2, $calls);

        $sigA = DiscoveryResponseCache::buildConfigSignature($configA);
        CacheFactory::driver('file', ['dir' => $tempDir])->put('discovery_sitemap_' . $sigA, 'stale', -10);

        $fourth = DiscoveryResponseCache::resolveCachedBody('sitemap', $configA, true, $generator, $tempDir);
        $this->assertSame('body-3', $fourth);
        $this->assertSame(3, $calls);

        $unwritableDir = $tempDir . '/nonexistent_parent/nested';
        $fifth = DiscoveryResponseCache::resolveCachedBody('sitemap', $configA, true, $generator, $unwritableDir);
        $this->assertSame('body-4', $fifth);
        $this->assertSame(4, $calls);
    }

    /**
     * CmsContentProvider degrades gracefully when database queries fail.
     *
     * @return void
     */
    public function testCmsContentProviderDegradesGracefullyOnQueryFailure(): void
    {
        $this->_seedConfig([
            'baseUrl' => 'https://example.com/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'database' => ['host' => '127.0.0.1', 'name' => 'missing_db', 'user' => 'invalid', 'pass' => 'invalid'],
        ]);

        $provider = new CmsContentProvider(true);
        $this->assertTrue($provider->isAvailable());
        $this->assertSame([], $provider->getPublishedPages());
        $this->assertSame([], $provider->getPublishedBlogs());
        $this->assertSame([], $provider->getCategories());
        $this->assertSame(['title' => null, 'description' => null], $provider->getSiteMetadata());
    }

    /**
     * ConfigValidator rejects malformed discovery flags, lists, and llmsSections shapes.
     *
     * @return void
     */
    public function testConfigValidatorRejectsMalformedDiscoveryShapes(): void
    {
        $invalidCases = [
            ['discoveryEnabled' => 'yes'],
            ['robotsDisallow' => 'not-an-array'],
            ['sitemapExcludePaths' => ['']],
            ['llmsSiteName' => ''],
            ['llmsDescription' => 123],
            ['llmsSections' => ['Docs' => [['title' => 'Guide', 'url' => '/guide', 'description' => 42]]]],
        ];

        foreach ($invalidCases as $override) {
            $this->_seedConfig(array_merge([
                'baseUrl' => 'https://example.com/',
                'version' => '1.0.0',
                'forceNonWww' => true,
            ], $override));

            try {
                ConfigValidator::validate();
                $this->fail('Expected Exception for invalid config: ' . json_encode($override));
            } catch (Exception $e) {
                $this->assertStringContainsString('Invalid configuration:', $e->getMessage());
            }
        }
    }

    /**
     * Create a fresh router instance backed by RouterResponse.
     *
     * @return Router
     */
    private function _createRouter(): Router
    {
        return new Router([], new RouterResponse(), new RouterRequest());
    }

    /**
     * Dispatch a simulated HTTP request through the router and capture status and body.
     *
     * @param Router $router Router instance.
     * @param string $method HTTP method.
     * @param string $uri Request URI path.
     * @param RouterResponse|null $routerResponse Optional response object for status inspection.
     * @return array{status: int, body: string}
     */
    private function _dispatch(Router $router, string $method, string $uri, ?RouterResponse $routerResponse = null): array
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $uri;

        ob_start();
        $router->run();
        $body = (string) ob_get_clean();

        $status = $routerResponse !== null
            ? $routerResponse->getStatusCode()
            : (http_response_code() === false ? 200 : http_response_code());

        return [
            'status' => $status,
            'body' => $body,
        ];
    }

    /**
     * Return a stub CMS content provider that reports CMS as unavailable.
     *
     * @return CmsContentProviderInterface
     */
    private function _nullCmsProvider(): CmsContentProviderInterface
    {
        return new class () implements CmsContentProviderInterface {
            public function isAvailable(): bool
            {
                return false;
            }

            public function getPublishedPages(): array
            {
                return [];
            }

            public function getPublishedBlogs(): array
            {
                return [];
            }

            public function getCategories(): array
            {
                return [];
            }

            public function getSiteMetadata(): array
            {
                return ['title' => null, 'description' => null];
            }
        };
    }

    /**
     * Seed isolated Config state for the default environment.
     *
     * @param array<string, mixed> $defaultConfig Config values.
     * @return void
     */
    private function _seedConfig(array $defaultConfig): void
    {
        $ref = new ReflectionClass(Config::class);
        $dummy = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('instance')->setValue(null, $dummy);
        $ref->getProperty('configArray')->setValue(null, ['default' => $defaultConfig]);
    }

    /**
     * Set an env key across $_ENV, $_SERVER, and process environment.
     *
     * @param string $key Env key.
     * @param string $value Env value.
     * @return void
     */
    private function _setEnvKey(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key . '=' . $value);
    }

    /**
     * Remove an env key from $_ENV, $_SERVER, and process environment.
     *
     * @param string $key Env key.
     * @return void
     */
    private function _unsetEnvKey(string $key): void
    {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
    }

    /**
     * Recursively delete a temporary directory created during a test.
     *
     * @param string $dir Directory path.
     * @return void
     */
    private function _removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);

        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            if (is_dir($path)) {
                $this->_removeDirectory($path);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
