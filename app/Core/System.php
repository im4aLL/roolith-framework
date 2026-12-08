<?php
namespace App\Core;

use App\Core\Exceptions\Exception;
use Psr\Log\LoggerInterface;
use Roolith\Configuration\Config;
use Roolith\Configuration\Exception\InvalidArgumentException;
use Roolith\Route\Interfaces\RouterInterface;
use Roolith\Store\Interfaces\DatabaseInterface;
use Throwable;

/**
 * Application lifecycle: bootstrap, request handling, and teardown.
 */
class System
{
    /**
     * Active database connection, null when running without a database.
     *
     * @var DatabaseInterface|null
     */
    protected ?DatabaseInterface $db;

    /**
     * Per-request trace ID correlating bootstrap and error log lines.
     *
     * @var string
     */
    protected string $traceId;

    /**
     * PSR-3 logger writing to the configured log path.
     *
     * @var LoggerInterface
     */
    protected LoggerInterface $logger;

    /**
     * Per-request CSP nonce for inline script tags.
     *
     * @var string|null
     */
    private static ?string $cspNonce = null;

    /**
     * Whether complete() already ran for this instance.
     *
     * @var bool
     */
    protected bool $completed = false;

    /**
     * Whether the shutdown fallback was registered for this process.
     *
     * @var bool
     */
    private static bool $shutdownRegistered = false;

    /**
     * Last constructed System for the shutdown fallback.
     *
     * @var static|null
     */
    private static ?System $shutdownInstance = null;

    /**
     * Build the app shell with an optional injected logger.
     *
     * @param LoggerInterface|null $logger Injected logger (tests) or null for the default file logger.
     */
    public function __construct(?LoggerInterface $logger = null)
    {
        $basePath = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2);

        Env::load($basePath);

        require_once $basePath . "/constant.php";

        $cmsConstantPath = $basePath . "/cms-constant.php";
        if (defined('APP_ENABLE_CMS') && APP_ENABLE_CMS && is_file($cmsConstantPath) && is_readable($cmsConstantPath)) {
            require_once $cmsConstantPath;
        }

        require_once $basePath . "/app/Utils/functions.php";

        try {
            Settings::applyDefaultTimezone();
        } catch (Throwable) {
        }

        $this->db = null;
        try {
            $this->traceId = bin2hex(random_bytes(8));
        } catch (Throwable) {
            $this->traceId = uniqid('trace-', true);
        }
        $this->logger = $logger ?? new Logger(Logger::defaultLogPath(), $this->traceId, Logger::defaultLogEnabled());
        Log::setLogger($this->logger);
        $this->registerCustomError();
        $this->registerShutdownFallback();
    }

    /**
     * Get the PSR-3 logger for this request.
     *
     * @return LoggerInterface Active logger.
     */
    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    /**
     * Get the per-request trace ID.
     *
     * @return string Trace ID correlating log lines for this request.
     */
    public function getTraceId(): string
    {
        return $this->traceId;
    }

    /**
     * Bootstrap application.
     *
     * @return static Self for chaining.
     * @throws Exception When bootstrap fails, chained to the cause.
     */
    public function bootstrap(): static
    {
        $this->logger->info('bootstrap started', ['env' => Env::appEnv()]);

        try {
            Config::setEnv(Env::appEnv());
        } catch (InvalidArgumentException $e) {
            $this->logger->error('bootstrap failed', ['error' => $e->getMessage()]);
            throw new Exception(
                "Invalid configuration: APP_ENV '" . Env::appEnv() . "' is not a valid Roolith env name. " .
                "Use letters, numbers, '-' or '_' (e.g. APP_ENV=production).",
                0,
                $e
            );
        }

        $this->logger->info('config env synced', ['env' => Env::appEnv()]);

        try {
            ConfigValidator::validate();
            $this->logger->info('config validated');

            try {
                Settings::applyDefaultTimezone();
            } catch (Throwable) {
            }

            Session::start();
            $this->sendSecurityHeaders();

            $this->preProcessor();
        } catch (InvalidArgumentException $e) {
            $this->logger->error('bootstrap failed', ['error' => $e->getMessage()]);
            throw new Exception($e->getMessage(), 0, $e);
        } catch (Exception $e) {
            $this->logger->error('bootstrap failed', ['error' => $e->getMessage()]);
            throw new Exception($e->getMessage(), 0, $e);
        }

        try {
            $dbConfig = Config::get("database");
        } catch (InvalidArgumentException $e) {
            $this->logger->error('bootstrap failed', ['error' => $e->getMessage()]);
            throw new Exception("Invalid configuration: cannot read database config: " . $e->getMessage(), 0, $e);
        }

        try {
            $this->connectToDatabase($dbConfig);
        } catch (Exception $e) {
            $this->logger->error('database connect failed', ['error' => $e->getMessage()]);
            throw new Exception("Database connection failed: " . $e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            $this->logger->error('database connect failed', ['error' => $e->getMessage()]);
            throw new Exception("Database connection failed: " . $e->getMessage(), 0, $e);
        }

        $this->logger->info('bootstrap completed');

        return $this;
    }

    /**
     * Close application.
     *
     * @return static Self for chaining.
     */
    public function complete(): static
    {
        if ($this->completed) {
            return $this;
        }

        $this->completed = true;

        try {
            $this->disconnectFromDatabase();
        } catch (Throwable) {
        }

        try {
            Storage::removeTemp();
        } catch (Throwable) {
        }

        return $this;
    }

    /**
     * Boot and serve the current HTTP request (front-controller entry).
     *
     * @return void
     */
    public static function run(): void
    {
        try {
            $app = new self();
            $app->bootstrap()
                ->processRequest()
                ->complete();
        } catch (Exceptions\RedirectException $e) {
            try {
                ($app ?? null)?->emit($e->getResponse());
            } catch (Throwable) {
            } finally {
                try {
                    ($app ?? null)?->complete();
                } catch (Throwable) {
                }
            }
        } catch (Throwable $e) {
            ErrorHandler::handle($app ?? null, $e);
        }
    }

    /**
     * Reset completion state for tests.
     *
     * @return void
     */
    public function resetCompletionForTests(): void
    {
        $this->completed = false;
    }

    /**
     * Reset static shutdown state for tests.
     *
     * @return void
     */
    public static function resetShutdownForTests(): void
    {
        self::$shutdownRegistered = false;
        self::$shutdownInstance = null;
    }

    /**
     * Emit an immutable response (status, headers, body).
     *
     * @param Response $response Response to emit.
     * @return void
     */
    public function emit(Response $response): void
    {
        $response->send();
    }

    /**
     * Process route
     *
     * @return static Self for chaining.
     * @throws Exception When routes.php does not return a RouterInterface.
     */
    public function processRequest(): static
    {
        RouterFactory::reset();

        $router = require APP_ROOT . "/app/Http/routes.php";

        if (!$router instanceof RouterInterface) {
            $this->logger->error('router bootstrap failed', ['error' => 'routes.php must return RouterInterface']);

            throw new Exception("Router bootstrap failed: app/Http/routes.php must return a RouterInterface.");
        }

        $this->assertRouteHandlers($router);
        $this->trackAnalytics();
        $this->router($router);

        return $this;
    }

    /**
     * Determine whether the current request path targets an admin route.
     *
     * Strips any configured baseUrl path prefix and query string before
     * matching `/admin` or `/admin/*` (case-insensitive) so public slugs
     * like `/admin-guide` are not mistaken for admin routes.
     *
     * @param string|null $requestUri Raw request URI; defaults to $_SERVER['REQUEST_URI'].
     * @param string|null $baseUrl Optional baseUrl override; defaults to Config::get('baseUrl').
     * @return bool True when the path is an admin route.
     */
    public static function isAdminRequestPath(?string $requestUri = null, ?string $baseUrl = null): bool
    {
        $rawUri = $requestUri ?? (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($rawUri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        $resolvedBaseUrl = $baseUrl;

        if ($resolvedBaseUrl === null) {
            try {
                $configured = Config::get('baseUrl');
                $resolvedBaseUrl = is_string($configured) ? $configured : null;
            } catch (Throwable) {
                $resolvedBaseUrl = null;
            }
        }

        if ($resolvedBaseUrl !== null && $resolvedBaseUrl !== '') {
            $basePath = parse_url($resolvedBaseUrl, PHP_URL_PATH);

            if (is_string($basePath) && $basePath !== '' && $basePath !== '/') {
                $trimmedBase = rtrim($basePath, '/');

                if ($trimmedBase !== '' && str_starts_with($path, $trimmedBase)) {
                    $remainder = substr($path, strlen($trimmedBase));

                    if ($remainder === '' || str_starts_with($remainder, '/')) {
                        $path = $remainder === '' ? '/' : $remainder;
                    }
                }
            }
        }

        $normalized = strtolower($path);

        return $normalized === '/admin' || str_starts_with($normalized, '/admin/');
    }

    /**
     * Record request telemetry for non-admin CMS routes.
     *
     * Runs before router dispatch so cookies and sessions can be written
     * before any controller or endpoint emits headers/output. Skips when
     * CMS mode is off, no HTTP request URI is present, the CMS tracker
     * class is absent, or the request targets `/admin`. Failures are
     * logged and swallowed so telemetry never breaks a request.
     *
     * @param callable|null $trackerFactory Optional factory returning an object with track(): void (tests).
     * @return void
     */
    protected function trackAnalytics(?callable $trackerFactory = null): void
    {
        if (!defined('APP_ENABLE_CMS') || !APP_ENABLE_CMS) {
            return;
        }

        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }

        if (self::isAdminRequestPath((string) $_SERVER['REQUEST_URI'])) {
            return;
        }

        $trackerClass = 'App\\Utils\\Admin\\AnalyticsTracker';

        if ($trackerFactory === null && !class_exists($trackerClass)) {
            return;
        }

        try {
            $tracker = $trackerFactory !== null
                ? $trackerFactory()
                /** @phpstan-ignore class.notFound */
                : new $trackerClass();

            if (is_object($tracker) && method_exists($tracker, 'track')) {
                $tracker->track();
            }
        } catch (Throwable $e) {
            $this->logger->warning('analytics tracking failed', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500),
            ]);
        }
    }

    /**
     * Assert string-based Controller@method handlers resolve.
     *
     * @param object $router Active router (RouterInterface plus optional getRouteList).
     * @return void
     */
    public function assertRouteHandlers(object $router): void
    {
        try {
            if (!method_exists($router, 'getRouteList')) {
                return;
            }

            $routes = $router->getRouteList();
        } catch (Throwable $e) {
            $this->logger->warning('route list unavailable', ['error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 200)]);

            return;
        }

        if (!is_array($routes)) {
            return;
        }

        /** @var array<int, array<string, mixed>> $routeList */
        $routeList = $routes;
        $errors = RouteValidator::validateRouteList($routeList);

        foreach ($errors as $error) {
            $this->logger->warning('invalid route handler', ['error' => substr(str_replace(["\r", "\n"], ' ', $error), 0, 500)]);
        }

        if ($errors !== []) {
            $this->logger->info('route validation completed with errors', ['count' => count($errors)]);
        } else {
            $this->logger->info('route validation completed', ['count' => count($routeList)]);
        }
    }

    /**
     * Run the router for the current request.
     *
     * @param RouterInterface $router Active router.
     * @return static Self for chaining.
     */
    protected function router(RouterInterface $router): static
    {
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $this->logger->info('router dispatch started', ['method' => $method, 'uri' => substr($uri, 0, 500)]);

        try {
            $router->run();
        } catch (Throwable $e) {
            $this->logger->error('router dispatch failed', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500),
                'class' => get_class($e),
                'method' => $method,
                'uri' => substr($uri, 0, 500),
            ]);

            throw $e;
        }

        try {
            $code = http_response_code();

            if ($code === 404) {
                $this->logger->warning('route not found', ['method' => $method, 'uri' => substr($uri, 0, 500)]);
            } else {
                $this->logger->info('router dispatch completed', ['code' => $code === false ? 200 : $code]);
            }
        } catch (Throwable) {
        }

        return $this;
    }

    /**
     * Connect to database.
     *
     * @param array<string, mixed>|null $databaseConfig Validated database config (array) or null to skip.
     * @return static Self for chaining.
     * @throws Exception When the database connection fails, chained to the driver error when available.
     */
    protected function connectToDatabase(?array $databaseConfig): static
    {
        if ($databaseConfig === null || $databaseConfig === []) {
            return $this;
        }

        $this->db = DatabaseFactory::getInstance();

        try {
            $isConnected = $this->db->connect($databaseConfig);
        } catch (Throwable $e) {
            throw new Exception("Unable to connect to the database: " . $e->getMessage(), 0, $e);
        }

        if (!$isConnected) {
            throw new Exception("Unable to connect to the database");
        }

        return $this;
    }

    /**
     * Disconnect from the database when connected.
     *
     * @return static Self for chaining.
     */
    protected function disconnectFromDatabase(): static
    {
        $this->db?->disconnect();

        return $this;
    }

    /**
     * Pre processor
     *
     * @return void
     * @throws Exceptions\RedirectException When a canonical redirect is needed.
     * @throws InvalidArgumentException When config lookup fails.
     */
    private function preProcessor(): void
    {
        $pending = null;

        if (Config::get("forceNonWww")) {
            $pending = PreProcessor::forceNonWww($this->logger);
        } else {
            $pending = PreProcessor::forceWww($this->logger);
        }

        if ($pending instanceof Response) {
            throw new Exceptions\RedirectException($pending->header('Location') ?? '/', $pending->status());
        }
    }

    /**
     * Baseline security headers sent on every response.
     *
     * @return array<string, string> Header name to value map.
     */
    public static function securityHeaders(): array
    {
        return [
            'Content-Security-Policy' => self::buildCspHeader(),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        ];
    }

    /**
     * Return the per-request Content-Security-Policy script nonce.
     *
     * @return string Base64-encoded CSP nonce.
     */
    public static function cspNonce(): string
    {
        if (self::$cspNonce === null) {
            self::$cspNonce = base64_encode(random_bytes(16));
        }

        return self::$cspNonce;
    }

    /**
     * Reset the cached CSP nonce (intended for test isolation).
     *
     * @return void
     */
    public static function resetCspNonce(): void
    {
        self::$cspNonce = null;
    }

    /**
     * Build the Content-Security-Policy header from config.
     *
     * @return string Formatted CSP header value.
     */
    private static function buildCspHeader(): string
    {
        $directives = ['default-src' => ["'self'"]];

        try {
            $configured = Config::get('csp');
        } catch (Throwable) {
            $configured = null;
        }

        if (is_array($configured)) {
            foreach ($configured as $directive => $sources) {
                if (!is_string($directive) || trim($directive) === '' || !is_array($sources)) {
                    continue;
                }

                $validSources = array_values(array_filter(
                    array_map(
                        static fn (mixed $source): string => is_string($source) ? str_replace(["\r", "\n"], '', trim($source)) : '',
                        $sources
                    ),
                    static fn (string $source): bool => $source !== ''
                ));

                if ($validSources !== []) {
                    if (!in_array("'none'", $validSources, true)) {
                        $validSources = array_values(array_unique(["'self'", ...$validSources]));
                    }

                    $directives[str_replace(["\r", "\n"], '', trim($directive))] = $validSources;
                }
            }
        }

        if (
            isset($directives['script-src'])
            && !in_array("'none'", $directives['script-src'], true)
            && !in_array("'unsafe-inline'", $directives['script-src'], true)
        ) {
            $nonceToken = "'nonce-" . self::cspNonce() . "'";
            if (!in_array($nonceToken, $directives['script-src'], true)) {
                $directives['script-src'][] = $nonceToken;
            }
        }

        $parts = [];
        foreach ($directives as $directive => $sources) {
            $parts[] = $directive . ' ' . implode(' ', $sources);
        }

        return implode('; ', $parts);
    }

    /**
     * Whether baseline security headers are enabled.
     *
     * @return bool True when baseline headers should be sent.
     */
    public static function isSecurityHeadersEnabled(): bool
    {
        try {
            $configured = Config::get('securityHeaders');

            if (is_bool($configured)) {
                return $configured;
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get('SECURITY_HEADERS');

            if ($raw === null) {
                return true;
            }

            return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Send baseline security headers unless disabled or already sent.
     *
     * @return void
     */
    public function sendSecurityHeaders(): void
    {
        try {
            $enabled = self::isSecurityHeadersEnabled();
        } catch (Throwable) {
            $enabled = true;
        }

        if (!$enabled) {
            return;
        }

        if (headers_sent()) {
            return;
        }

        try {
            $isHttps = PreProcessor::currentScheme() === 'https';

            foreach (self::securityHeaders() as $name => $value) {
                if ($name === 'Strict-Transport-Security' && !$isHttps) {
                    continue;
                }

                header($name . ': ' . $value);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * Register custom error
     *
     * @return void
     */
    private function registerCustomError(): void
    {
        if (Env::isDevelopment()) {
            $whoops = new \Whoops\Run();
            $whoops->pushHandler(new \Whoops\Handler\PrettyPageHandler());
            $whoops->register();

            return;
        }

        ini_set("display_errors", "0");
        ini_set("log_errors", "1");
        error_reporting(E_ALL);
    }

    /**
     * Register the shutdown fallback ensuring complete() always runs.
     *
     * @return void
     */
    private function registerShutdownFallback(): void
    {
        self::$shutdownInstance = $this;

        if (self::$shutdownRegistered) {
            return;
        }

        self::$shutdownRegistered = true;

        register_shutdown_function(static function (): void {
            try {
                self::$shutdownInstance?->complete();
            } catch (Throwable) {
            }
        });
    }

    /**
     * Whether the shutdown fallback is registered (test seam).
     *
     * @return bool True after any System construction in this process.
     */
    public static function isShutdownFallbackRegistered(): bool
    {
        return self::$shutdownRegistered;
    }
}
