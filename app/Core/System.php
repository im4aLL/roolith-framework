<?php
namespace App\Core;

use App\Core\Discovery\DiscoveryRouteRegistrar;
use App\Core\Exceptions\Exception;
use Psr\Log\LoggerInterface;
use Roolith\Configuration\Config;
use Roolith\Configuration\Exception\InvalidArgumentException;
use Roolith\Store\Interfaces\DatabaseInterface;
use Throwable;

/**
 * Application lifecycle: bootstrap, request handling, and teardown.
 */
class System
{
    /** @var DatabaseInterface|null */
    protected ?DatabaseInterface $db;

    /** @var string */
    protected string $traceId;

    /** @var LoggerInterface */
    protected LoggerInterface $logger;

    /** @var bool */
    protected bool $completed = false;

    /** @var bool */
    private static bool $shutdownRegistered = false;

    /** @var static|null */
    private static ?System $shutdownInstance = null;

    /**
     * Build the app shell with an optional injected logger.
     *
     * @param LoggerInterface|null $logger
     */
    public function __construct(?LoggerInterface $logger = null)
    {
        $basePath = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2);

        Env::load($basePath);

        require_once $basePath . '/constant.php';

        $cmsConstantPath = $basePath . '/cms-constant.php';
        if (defined('APP_ENABLE_CMS') && APP_ENABLE_CMS && is_file($cmsConstantPath) && is_readable($cmsConstantPath)) {
            require_once $cmsConstantPath;
        }

        require_once $basePath . '/app/Utils/functions.php';

        try {
            Settings::applyDefaultTimezone();
        } catch (Throwable) {
        }

        $this->db = null;
        $this->traceId = ErrorHandler::generateTraceId();
        $this->logger = $logger ?? new Logger(Logger::defaultLogPath(), $this->traceId, Logger::defaultLogEnabled());
        Log::setLogger($this->logger);
        ErrorHandler::register();
        $this->registerShutdownFallback();
    }

    /**
     * Get the PSR-3 logger for this request.
     *
     * @return LoggerInterface
     */
    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    /**
     * Get the per-request trace ID.
     *
     * @return string
     */
    public function getTraceId(): string
    {
        return $this->traceId;
    }

    /**
     * Bootstrap application configuration, session, headers, and database.
     *
     * @return static
     * @throws Exception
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

            if (!DiscoveryRouteRegistrar::isStatelessDiscoveryRequest()) {
                Session::start();
            }

            SecurityHeaders::send();
            $this->preProcessor();
        } catch (InvalidArgumentException|Exception $e) {
            $this->logger->error('bootstrap failed', ['error' => $e->getMessage()]);
            throw new Exception($e->getMessage(), 0, $e);
        }

        try {
            $dbConfig = Config::get('database');
        } catch (InvalidArgumentException $e) {
            $this->logger->error('bootstrap failed', ['error' => $e->getMessage()]);
            throw new Exception('Invalid configuration: cannot read database config: ' . $e->getMessage(), 0, $e);
        }

        try {
            $this->connectToDatabase($dbConfig);
        } catch (Throwable $e) {
            $this->logger->error('database connect failed', ['error' => $e->getMessage()]);
            throw new Exception('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        $this->logger->info('bootstrap completed');

        return $this;
    }

    /**
     * Dispatch the current HTTP request through the router.
     *
     * @return static
     * @throws Exception
     */
    public function processRequest(): static
    {
        RequestDispatcher::dispatch($this->logger);

        return $this;
    }

    /**
     * Tear down per-request resources idempotently without throwing.
     *
     * @return static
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
            Storage::ageTemp();
        } catch (Throwable) {
        }

        return $this;
    }

    /**
     * Boot and serve the current HTTP request.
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
        } catch (Throwable $e) {
            ErrorHandler::handle($app ?? null, $e);
        }
    }

    /**
     * Emit an immutable response.
     *
     * @param Response $response
     * @return void
     */
    public function emit(Response $response): void
    {
        $response->send();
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
     * Whether the shutdown fallback is registered.
     *
     * @return bool
     */
    public static function isShutdownFallbackRegistered(): bool
    {
        return self::$shutdownRegistered;
    }

    /**
     * Connect to the database when configured.
     *
     * @param array<string, mixed>|null $databaseConfig
     * @return static
     * @throws Exception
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
            throw new Exception('Unable to connect to the database: ' . $e->getMessage(), 0, $e);
        }

        if (!$isConnected) {
            throw new Exception('Unable to connect to the database');
        }

        return $this;
    }

    /**
     * Disconnect from the database when connected.
     *
     * @return static
     */
    protected function disconnectFromDatabase(): static
    {
        $this->db?->disconnect();

        return $this;
    }

    /**
     * Run canonical www/non-www host redirects.
     *
     * @return void
     * @throws Exceptions\RedirectException
     * @throws InvalidArgumentException
     */
    private function preProcessor(): void
    {
        $pending = Config::get('forceNonWww')
            ? PreProcessor::forceNonWww($this->logger)
            : PreProcessor::forceWww($this->logger);

        if ($pending instanceof Response) {
            throw new Exceptions\RedirectException($pending->header('Location') ?? '/', $pending->status());
        }
    }

    /**
     * Register a process shutdown fallback so complete() always runs.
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
}
