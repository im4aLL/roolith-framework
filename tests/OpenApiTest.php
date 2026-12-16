<?php
namespace Tests;

use App\Console\Cli;
use App\Core\ConfigValidator;
use App\Core\Exceptions\Exception;
use App\Core\OpenApi\OpenApiConfig;
use App\Core\OpenApi\OpenApiGenerator;
use App\Core\OpenApi\OpenApiRouteRegistrar;
use App\Core\OpenApi\ScalarUiRenderer;
use App\Core\OpenApi\SwaggerUiRenderer;
use App\Core\Response;
use App\Core\RouterResponse;
use App\Core\SecurityHeaders;
use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Roolith\Configuration\Config;
use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Router;
use Tests\Support\IgnoredOpenApiController;
use Tests\Support\OpenApiFixtureController;

/**
 * Tests opt-in OpenAPI generation, attributes, middleware security, Scalar UI, and CLI export.
 */
final class OpenApiTest extends TestCase
{
    /**
     * Environment variables touched by these tests.
     *
     * @var array<int, string>
     */
    private const ENV_KEYS = [
        'API_DOCS_ENABLED',
        'API_DOCS_UI',
        'API_DOCS_PATH',
        'API_DOCS_PREFIX',
        'API_DOCS_TITLE',
        'API_DOCS_VERSION',
        'API_DOCS_DESCRIPTION',
        'APP_URL',
        'APP_VERSION',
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

    /** @var array<int, string> */
    private array $tempFiles = [];

    /**
     * Snapshot Config, Env, and CSP nonce state before each test.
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
            $this->unsetEnvKey($key);
        }

        SecurityHeaders::resetCspNonce();
    }

    /**
     * Restore Config, Env, CSP nonce, and remove temporary files after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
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

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->tempFiles = [];
        SecurityHeaders::resetCspNonce();
    }

    /**
     * Opt-in toggle must default to disabled (fail-closed) and mount zero routes.
     *
     * @return void
     */
    public function testDocsAreDisabledByDefaultAndRegisterNoRoutes(): void
    {
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $config = OpenApiConfig::fromEnvironment();
        $this->assertFalse($config->isEnabled());

        $router = $this->createRouter();
        $router->get('/api/ping', static fn (): string => 'pong');

        $mounted = OpenApiRouteRegistrar::register($router);

        $this->assertFalse($mounted);
        $this->assertCount(1, $router->getRouteList());
    }

    /**
     * Enabling via Env mounts Scalar UI and OpenAPI JSON routes and excludes them from the spec.
     *
     * @return void
     */
    public function testEnablingViaEnvMountsDocsRoutesAndExcludesSelfFromSpec(): void
    {
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'version' => '2.1.0',
            'forceNonWww' => true,
        ]);

        $this->setEnvKey('API_DOCS_ENABLED', '1');
        $this->setEnvKey('API_DOCS_PATH', '/docs/api');
        $this->setEnvKey('API_DOCS_TITLE', 'Orders API');
        $this->setEnvKey('API_DOCS_DESCRIPTION', 'Order service documentation');

        $router = $this->createRouter();
        $router->get('/api/ping', static fn (): string => 'pong')->name('api.ping');

        $mounted = OpenApiRouteRegistrar::register($router);
        $this->assertTrue($mounted);

        $routes = $router->getRouteList();
        $paths = array_column($routes, 'path');

        $this->assertContains('/docs/api', $paths);
        $this->assertContains('/docs/api/openapi.json', $paths);

        $specRoute = $this->findRouteByPath($routes, '/docs/api/openapi.json');
        $uiRoute = $this->findRouteByPath($routes, '/docs/api');

        $this->assertNotNull($specRoute);
        $this->assertNotNull($uiRoute);

        /** @var callable(): Response $specHandler */
        $specHandler = $specRoute['execute'];
        $specResponse = $specHandler();

        $this->assertInstanceOf(Response::class, $specResponse);
        $this->assertSame(200, $specResponse->status());
        $this->assertSame('application/json; charset=UTF-8', $specResponse->header('Content-Type'));

        $decoded = json_decode($specResponse->body(), true);
        $this->assertIsArray($decoded);
        $this->assertSame('3.1.0', $decoded['openapi']);
        $this->assertSame('Orders API', $decoded['info']['title']);
        $this->assertSame('2.1.0', $decoded['info']['version']);
        $this->assertSame('Order service documentation', $decoded['info']['description']);
        $this->assertArrayHasKey('/api/ping', $decoded['paths']);
        $this->assertArrayNotHasKey('/docs/api', $decoded['paths']);
        $this->assertArrayNotHasKey('/docs/api/openapi.json', $decoded['paths']);

        /** @var callable(): Response $uiHandler */
        $uiHandler = $uiRoute['execute'];
        $uiResponse = $uiHandler();

        $this->assertInstanceOf(Response::class, $uiResponse);
        $this->assertSame(200, $uiResponse->status());
        $this->assertSame('text/html; charset=UTF-8', $uiResponse->header('Content-Type'));
        $csp = (string) $uiResponse->header('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'self' blob:", $csp);
        $this->assertStringContainsString("worker-src 'self' blob:", $csp);
        $this->assertStringContainsString("'nonce-" . SecurityHeaders::cspNonce() . "'", $csp);
        $this->assertStringContainsString('data-url="/docs/api/openapi.json"', $uiResponse->body());
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/@scalar/api-reference', $uiResponse->body());
        $this->assertStringContainsString('nonce="' . SecurityHeaders::cspNonce() . '"', $uiResponse->body());
    }

    /**
     * Auto-discovery handles methods, required and optional path params, redirects, and prefix filtering.
     *
     * @return void
     */
    public function testAutoDiscoveryPathParamsPrefixFilterAndRedirects(): void
    {
        $config = new OpenApiConfig(
            enabled: true,
            docsPath: '/api/docs',
            prefix: '/api',
            title: 'Test API',
            version: '1.0.0',
            serverUrl: 'https://api.example.test'
        );

        $generator = new OpenApiGenerator($config);

        $routes = [
            ['path' => '/api/items/{id}', 'method' => 'GET', 'execute' => static fn (): string => 'ok', 'name' => 'items.show'],
            ['path' => '/api/items/{id}/{tab?}', 'method' => 'GET', 'execute' => static fn (): string => 'ok', 'name' => ''],
            ['path' => '/web/home', 'method' => 'GET', 'execute' => static fn (): string => 'web', 'name' => 'home'],
            ['path' => '/api-other/health', 'method' => 'GET', 'execute' => static fn (): string => 'other', 'name' => ''],
            ['path' => '/api/old', 'method' => 'GET', 'redirect' => '/api/new', 'code' => 301, 'name' => ''],
        ];

        $spec = $generator->generate($routes);

        $this->assertSame('https://api.example.test', $spec['servers'][0]['url']);
        $this->assertArrayHasKey('/api/items/{id}', $spec['paths']);
        $this->assertArrayHasKey('/api/items/{id}/{tab}', $spec['paths']);
        $this->assertArrayNotHasKey('/web/home', $spec['paths']);
        $this->assertArrayNotHasKey('/api-other/health', $spec['paths']);
        $this->assertArrayNotHasKey('/api/old', $spec['paths']);

        $showOp = $spec['paths']['/api/items/{id}']['get'];
        $this->assertSame('items_show', $showOp['operationId']);
        $this->assertSame('id', $showOp['parameters'][0]['name']);
        $this->assertTrue($showOp['parameters'][0]['required']);

        $tabOp = $spec['paths']['/api/items/{id}/{tab}']['get'];
        $this->assertCount(2, $tabOp['parameters']);
        $this->assertTrue($tabOp['parameters'][0]['required']);
        $this->assertSame('tab', $tabOp['parameters'][1]['name']);
        $this->assertFalse($tabOp['parameters'][1]['required']);
    }

    /**
     * PHP attributes enrich operations, parameters, request bodies, response envelopes, and ignores.
     *
     * @return void
     */
    public function testAttributesEnrichOperationsEnvelopesAndIgnoreTargets(): void
    {
        $router = $this->createRouter();
        $router->get('/api/users', [OpenApiFixtureController::class, 'index']);
        $router->get('/api/users/{id}', [OpenApiFixtureController::class, 'show']);
        $router->post('/api/users', [OpenApiFixtureController::class, 'store'])->middleware(CsrfMiddleware::class);
        $router->get('/api/health', [OpenApiFixtureController::class, 'publicHealth'])->middleware(AuthMiddleware::class);
        $router->get('/api/internal', [OpenApiFixtureController::class, 'internalOnly']);
        $router->get('/api/secret', [IgnoredOpenApiController::class, 'secret']);

        $generator = new OpenApiGenerator(new OpenApiConfig(enabled: true, prefix: '/api'));
        $spec = $generator->generate($router->getRouteList());

        $this->assertArrayNotHasKey('/api/internal', $spec['paths']);
        $this->assertArrayNotHasKey('/api/secret', $spec['paths']);

        $this->assertSame([['name' => 'Users', 'description' => 'User management endpoints']], $spec['tags']);

        $indexOp = $spec['paths']['/api/users']['get'];
        $this->assertSame('List users', $indexOp['summary']);
        $this->assertSame('Returns a paginated list of users.', $indexOp['description']);
        $this->assertSame('listUsers', $indexOp['operationId']);
        $this->assertCount(2, $indexOp['parameters']);
        $this->assertSame('page', $indexOp['parameters'][0]['name']);
        $this->assertSame('integer', $indexOp['parameters'][0]['schema']['type']);
        $this->assertSame(['active', 'inactive'], $indexOp['parameters'][1]['schema']['enum']);

        $indexEnvelope = $indexOp['responses']['200']['content']['application/json']['schema'];
        $this->assertSame(['status', 'payload', 'message'], $indexEnvelope['required']);
        $this->assertSame(['success'], $indexEnvelope['properties']['status']['enum']);
        $this->assertSame('array', $indexEnvelope['properties']['payload']['type']);

        $showOp = $spec['paths']['/api/users/{id}']['get'];
        $this->assertTrue($showOp['deprecated']);
        $this->assertCount(1, $showOp['parameters']);
        $this->assertSame('integer', $showOp['parameters'][0]['schema']['type']);
        $this->assertSame(42, $showOp['parameters'][0]['example']);
        $this->assertSame([['bearerAuth' => []]], $showOp['security']);

        $notFoundEnvelope = $showOp['responses']['404']['content']['application/json']['schema'];
        $this->assertSame(['error'], $notFoundEnvelope['properties']['status']['enum']);

        $storeOp = $spec['paths']['/api/users']['post'];
        $this->assertTrue($storeOp['requestBody']['required']);
        $this->assertSame('New user payload', $storeOp['requestBody']['description']);
        $this->assertSame('email', $storeOp['requestBody']['content']['application/json']['schema']['properties']['email']['format']);
        $this->assertSame([['csrfToken' => []]], $storeOp['security']);

        $healthOp = $spec['paths']['/api/health']['get'];
        $this->assertArrayNotHasKey('security', $healthOp);

        $this->assertArrayHasKey('bearerAuth', $spec['components']['securitySchemes']);
        $this->assertArrayHasKey('csrfToken', $spec['components']['securitySchemes']);
        $this->assertArrayNotHasKey('sessionAuth', $spec['components']['securitySchemes']);
    }

    /**
     * Middleware security mapping emits sessionAuth, adminSessionAuth, and csrfToken schemes.
     *
     * @return void
     */
    public function testMiddlewareSecurityMapping(): void
    {
        $router = $this->createRouter();
        $router->get('/dashboard', static fn (): string => 'ok')->middleware(AuthMiddleware::class);
        $router->get('/admin/panel', static fn (): string => 'ok')->middleware(AdminAuthMiddleware::class);
        $router->post('/submit', static fn (): string => 'ok')->middleware([AuthMiddleware::class, CsrfMiddleware::class]);

        $generator = new OpenApiGenerator(new OpenApiConfig(enabled: true));
        $spec = $generator->generate($router->getRouteList());

        $this->assertSame([['sessionAuth' => []]], $spec['paths']['/dashboard']['get']['security']);
        $this->assertSame([['adminSessionAuth' => []]], $spec['paths']['/admin/panel']['get']['security']);
        $this->assertSame([['sessionAuth' => []], ['csrfToken' => []]], $spec['paths']['/submit']['post']['security']);

        $schemes = $spec['components']['securitySchemes'];
        $this->assertSame('cookie', $schemes['sessionAuth']['in']);
        $this->assertSame('cookie', $schemes['adminSessionAuth']['in']);
        $this->assertSame('X-CSRF-Token', $schemes['csrfToken']['name']);
    }

    /**
     * Empty paths encode as an empty JSON object in generateJson().
     *
     * @return void
     */
    public function testEmptyPathsEncodeAsJsonObject(): void
    {
        $generator = new OpenApiGenerator(new OpenApiConfig(enabled: true, prefix: '/non-existent'));
        $json = $generator->generateJson([]);

        $this->assertStringContainsString('"paths": {}', $json);
    }

    /**
     * Scalar UI renderer escapes HTML special characters and embeds CSP nonce.
     *
     * @return void
     */
    public function testScalarUiRendererEscapesOutputAndIncludesNonce(): void
    {
        $html = ScalarUiRenderer::render('/api/docs/openapi.json?v=1&x="y"', 'My <API> & "Docs"', 'nonce-abc');

        $this->assertStringContainsString('<title>My &lt;API&gt; &amp; &quot;Docs&quot;</title>', $html);
        $this->assertStringContainsString('data-url="/api/docs/openapi.json?v=1&amp;x=&quot;y&quot;"', $html);
        $this->assertStringContainsString('nonce="nonce-abc"', $html);
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/@scalar/api-reference', $html);
    }

    /**
     * OpenApiConfig resolves API_DOCS_UI with default scalar, case-insensitive normalization, and safe fallback.
     *
     * @return void
     */
    public function testOpenApiConfigResolvesDocsUiFromEnvAndConfig(): void
    {
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $this->assertSame(OpenApiConfig::UI_SCALAR, OpenApiConfig::fromEnvironment()->ui());

        $this->setEnvKey('API_DOCS_UI', 'swagger');
        $this->assertSame(OpenApiConfig::UI_SWAGGER, OpenApiConfig::fromEnvironment()->ui());

        $this->setEnvKey('API_DOCS_UI', '  SWAGGER  ');
        $this->assertSame(OpenApiConfig::UI_SWAGGER, OpenApiConfig::fromEnvironment()->ui());

        $this->setEnvKey('API_DOCS_UI', 'Scalar');
        $this->assertSame(OpenApiConfig::UI_SCALAR, OpenApiConfig::fromEnvironment()->ui());

        $this->setEnvKey('API_DOCS_UI', 'redoc');
        $this->assertSame(OpenApiConfig::UI_SCALAR, OpenApiConfig::fromEnvironment()->ui());

        $this->setEnvKey('API_DOCS_UI', '');
        $this->assertSame(OpenApiConfig::UI_SCALAR, OpenApiConfig::fromEnvironment()->ui());

        $this->setEnvKey('API_DOCS_UI', 'scalar');
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'version' => '1.0.0',
            'forceNonWww' => true,
            'apiDocsUi' => 'Swagger',
        ]);
        $this->assertSame(OpenApiConfig::UI_SWAGGER, OpenApiConfig::fromEnvironment()->ui());
    }

    /**
     * Swagger UI renderer escapes title, safely JSON-encodes specUrl, and embeds CSP nonce.
     *
     * @return void
     */
    public function testSwaggerUiRendererEscapesOutputAndIncludesNonce(): void
    {
        $specUrl = '/api/docs/openapi.json?v=1&x="y"</script>';
        $html = SwaggerUiRenderer::render($specUrl, 'My <API> & "Docs"', 'nonce-xyz');

        $this->assertStringContainsString('<title>My &lt;API&gt; &amp; &quot;Docs&quot;</title>', $html);
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css', $html);
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js', $html);
        $this->assertStringContainsString('<div id="swagger-ui"></div>', $html);
        $this->assertStringContainsString('nonce="nonce-xyz"', $html);
        $this->assertStringNotContainsString('"</script>"', $html);
        $this->assertStringContainsString('\u003C/script\u003E', $html);
        $this->assertStringContainsString('SwaggerUIBundle({', $html);
    }

    /**
     * SwaggerUiRenderer::contentSecurityPolicy builds a Swagger-compatible CSP and strips CR/LF.
     *
     * @return void
     */
    public function testSwaggerUiContentSecurityPolicyDirectivesAndSanitization(): void
    {
        $csp = SwaggerUiRenderer::contentSecurityPolicy("nonce-123\r\nInjected: bad");

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self' https://cdn.jsdelivr.net 'nonce-nonce-123Injected: bad'", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net", $csp);
        $this->assertStringContainsString("img-src 'self' data: blob: https:", $csp);
        $this->assertStringContainsString("connect-src 'self' https://cdn.jsdelivr.net blob: data:", $csp);
        $this->assertStringNotContainsString("\r", $csp);
        $this->assertStringNotContainsString("\n", $csp);
    }

    /**
     * Enabling via Env with API_DOCS_UI=swagger mounts Swagger UI and attaches Swagger CSP header.
     *
     * @return void
     */
    public function testEnablingWithSwaggerUiMountsSwaggerPageAndCspHeader(): void
    {
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $this->setEnvKey('API_DOCS_ENABLED', '1');
        $this->setEnvKey('API_DOCS_UI', 'swagger');
        $this->setEnvKey('API_DOCS_PATH', '/api/docs');
        $this->setEnvKey('API_DOCS_TITLE', 'Swagger Orders API');

        $router = $this->createRouter();
        $router->get('/api/ping', static fn (): string => 'pong');

        $mounted = OpenApiRouteRegistrar::register($router);
        $this->assertTrue($mounted);

        $uiRoute = $this->findRouteByPath($router->getRouteList(), '/api/docs');
        $this->assertNotNull($uiRoute);

        /** @var callable(): Response $uiHandler */
        $uiHandler = $uiRoute['execute'];
        $uiResponse = $uiHandler();

        $this->assertInstanceOf(Response::class, $uiResponse);
        $this->assertSame(200, $uiResponse->status());
        $this->assertSame('text/html; charset=UTF-8', $uiResponse->header('Content-Type'));
        $this->assertSame(SwaggerUiRenderer::contentSecurityPolicy(), $uiResponse->header('Content-Security-Policy'));
        $this->assertStringContainsString('<title>Swagger Orders API</title>', $uiResponse->body());
        $this->assertStringContainsString('<div id="swagger-ui"></div>', $uiResponse->body());
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js', $uiResponse->body());
        $this->assertStringContainsString('url: "/api/docs/openapi.json"', $uiResponse->body());
        $this->assertStringContainsString('nonce="' . SecurityHeaders::cspNonce() . '"', $uiResponse->body());
        $this->assertStringNotContainsString('@scalar/api-reference', $uiResponse->body());
    }

    /**
     * ConfigValidator accepts valid apiDocs* keys and rejects invalid shapes.
     *
     * @return void
     */
    public function testConfigValidatorValidatesOptionalApiDocsConfig(): void
    {
        $base = [
            'baseUrl' => 'http://localhost:8080/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
            'apiDocsEnabled' => true,
            'apiDocsUi' => 'swagger',
            'apiDocsPath' => '/api/docs',
            'apiDocsPrefix' => '/api',
            'apiDocsTitle' => 'My API',
            'apiDocsVersion' => '1.0.0',
            'apiDocsDescription' => 'API docs',
        ];

        $this->seedConfig($base);
        ConfigValidator::validate();
        $this->addToAssertionCount(1);

        $mixedCase = $base;
        $mixedCase['apiDocsUi'] = 'Scalar';
        $this->seedConfig($mixedCase);
        ConfigValidator::validate();
        $this->addToAssertionCount(1);

        $invalid = $base;
        $invalid['apiDocsPath'] = 'api/docs';
        $this->seedConfig($invalid);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("'apiDocsPath' must be a non-empty string starting with '/'");
        ConfigValidator::validate();
    }

    /**
     * ConfigValidator rejects invalid apiDocsUi values.
     *
     * @return void
     */
    public function testConfigValidatorRejectsInvalidApiDocsUi(): void
    {
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
            'apiDocsUi' => 'redoc',
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("'apiDocsUi' must be one of scalar, swagger");
        ConfigValidator::validate();
    }

    /**
     * ConfigValidator rejects non-string apiDocsUi values.
     *
     * @return void
     */
    public function testConfigValidatorRejectsNonStringApiDocsUi(): void
    {
        $this->seedConfig([
            'baseUrl' => 'http://localhost:8080/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
            'apiDocsUi' => 123,
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("'apiDocsUi' must be one of scalar, swagger");
        ConfigValidator::validate();
    }

    /**
     * CLI docs:generate command is registered, listed in help, and exports valid OpenAPI JSON.
     *
     * @return void
     */
    public function testCliDocsGenerateExportsValidOpenApiJson(): void
    {
        $this->assertTrue(Cli::isFrameworkCommand('docs:generate'));

        ob_start();
        Cli::printHelp();
        $help = (string) ob_get_clean();
        $this->assertStringContainsString('docs:generate [output-path]', $help);

        $outputPath = sys_get_temp_dir() . '/roolith-openapi-test-' . uniqid('', true) . '.json';
        $this->tempFiles[] = $outputPath;

        ob_start();
        $exitCode = Cli::run(['roolith', 'docs:generate', $outputPath]);
        $output = (string) ob_get_clean();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('OpenAPI specification generated:', $output);
        $this->assertFileExists($outputPath);

        $raw = file_get_contents($outputPath);
        $this->assertIsString($raw);

        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded);
        $this->assertSame('3.1.0', $decoded['openapi']);
        $this->assertArrayHasKey('paths', $decoded);
        $this->assertArrayHasKey('/example', $decoded['paths']);
    }

    /**
     * Create a fresh isolated Router instance.
     *
     * @return Router
     */
    private function createRouter(): Router
    {
        return new Router([], new RouterResponse(), new RouterRequest());
    }

    /**
     * Find a route entry by path from a route list.
     *
     * @param array<int, array<string, mixed>> $routes Route list.
     * @param string $path Route path to find.
     * @return array<string, mixed>|null
     */
    private function findRouteByPath(array $routes, string $path): ?array
    {
        foreach ($routes as $route) {
            if (($route['path'] ?? null) === $path) {
                return $route;
            }
        }

        return null;
    }

    /**
     * Seed isolated Config state for the default environment.
     *
     * @param array<string, mixed> $defaultConfig Config values.
     * @return void
     */
    private function seedConfig(array $defaultConfig): void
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
    private function setEnvKey(string $key, string $value): void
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
    private function unsetEnvKey(string $key): void
    {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
    }
}
