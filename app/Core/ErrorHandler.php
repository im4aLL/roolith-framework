<?php
namespace App\Core;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Front-controller exception handling for uncaught throwables.
 */
final class ErrorHandler
{
    /**
     * Headers sent with the generic 500 response (test seam).
     *
     * @return array<string, string> Header name to value map.
     */
    public static function headersForErrorResponse(): array
    {
        return System::securityHeaders();
    }

    /**
     * Handle an uncaught throwable from the front controller.
     *
     * @param System|null $app Booted app (null when boot failed before System existed).
     * @param Throwable $e Uncaught throwable.
     * @return void
     * @throws Throwable Rethrows $e unchanged when APP_ENV is exactly `development`.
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
                foreach (System::securityHeaders() as $name => $value) {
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
     * @param System|null $app Booted app or null.
     * @return string Trace ID for the error response and log line.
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
     * @return string Random hex ID, or a uniqid fallback when randomness fails.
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
     * @param System|null $app Booted app or null.
     * @param string $traceId Trace ID for the fallback logger.
     * @return LoggerInterface Logger to record the unhandled exception.
     */
    public static function resolveLogger(?System $app, string $traceId): LoggerInterface
    {
        if ($app instanceof System) {
            return $app->getLogger();
        }

        return new Logger(Logger::defaultLogPath(), $traceId, Logger::defaultLogEnabled());
    }
}
