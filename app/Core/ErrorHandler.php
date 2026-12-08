<?php
namespace App\Core;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Front-controller error registration and uncaught exception handling.
 */
final class ErrorHandler
{
    /**
     * Register PHP error handling for the active environment.
     *
     * @return void
     */
    public static function register(): void
    {
        if (Env::isDevelopment()) {
            $whoops = new \Whoops\Run();
            $whoops->pushHandler(new \Whoops\Handler\PrettyPageHandler());
            $whoops->register();

            return;
        }

        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);
    }

    /**
     * Return headers sent with the generic 500 error response.
     *
     * @return array<string, string>
     */
    public static function headersForErrorResponse(): array
    {
        return SecurityHeaders::headers();
    }

    /**
     * Handle an uncaught throwable from the front controller.
     *
     * @param System|null $app
     * @param Throwable $e
     * @return void
     * @throws Throwable
     */
    public static function handle(?System $app, Throwable $e): void
    {
        if ($e instanceof Exceptions\RedirectException) {
            try {
                if ($app instanceof System) {
                    $app->emit($e->getResponse());
                } else {
                    $e->getResponse()->send();
                }
            } catch (Throwable) {
            } finally {
                try {
                    $app?->complete();
                } catch (Throwable) {
                }
            }

            return;
        }

        $traceId = self::resolveTraceId($app);

        try {
            self::resolveLogger($app, $traceId)->error('unhandled exception', [
                'error' => $e->getMessage(),
                'class' => get_class($e),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
        } catch (Throwable) {
        }

        if (Env::isDevelopment()) {
            throw $e;
        }

        ini_set('display_errors', '0');
        ini_set('log_errors', '1');

        if (!headers_sent()) {
            http_response_code(500);

            try {
                foreach (SecurityHeaders::headers() as $name => $value) {
                    header($name . ': ' . $value);
                }
            } catch (Throwable) {
            }
        }

        echo 'Internal Server Error (trace: ' . htmlspecialchars($traceId, ENT_QUOTES, 'UTF-8') . ')';
    }

    /**
     * Resolve the trace ID for the current request.
     *
     * @param System|null $app
     * @return string
     */
    public static function resolveTraceId(?System $app): string
    {
        if ($app instanceof System) {
            try {
                return $app->getTraceId();
            } catch (Throwable) {
                return self::generateTraceId();
            }
        }

        return self::generateTraceId();
    }

    /**
     * Generate a fresh trace ID with a non-crypto fallback.
     *
     * @return string
     */
    public static function generateTraceId(): string
    {
        try {
            return bin2hex(random_bytes(8));
        } catch (Throwable) {
            return uniqid('trace-', true);
        }
    }

    /**
     * Resolve the logger for error reporting.
     *
     * @param System|null $app
     * @param string $traceId
     * @return LoggerInterface
     */
    public static function resolveLogger(?System $app, string $traceId): LoggerInterface
    {
        if ($app instanceof System) {
            return $app->getLogger();
        }

        return new Logger(Logger::defaultLogPath(), $traceId, Logger::defaultLogEnabled());
    }
}
