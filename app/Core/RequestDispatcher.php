<?php
namespace App\Core;

use App\Core\Exceptions\Exception;
use App\Core\OpenApi\OpenApiRouteRegistrar;
use Psr\Log\LoggerInterface;
use Roolith\Route\Interfaces\RouterInterface;
use Throwable;

/**
 * Loads application routes, validates string handlers, and dispatches requests.
 */
final class RequestDispatcher
{
    /**
     * Load routes, validate handlers, track telemetry, and run the router.
     *
     * @param LoggerInterface $logger
     * @return void
     * @throws Exception
     * @throws Throwable
     */
    public static function dispatch(LoggerInterface $logger): void
    {
        RouterFactory::reset();

        $basePath = defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__, 2);
        $router = require $basePath . '/app/Http/routes.php';

        if (!$router instanceof RouterInterface) {
            $logger->error('router bootstrap failed', ['error' => 'routes.php must return RouterInterface']);

            throw new Exception('Router bootstrap failed: app/Http/routes.php must return a RouterInterface.');
        }

        OpenApiRouteRegistrar::register($router);
        self::assertRouteHandlers($router, $logger);
        RequestTelemetry::track($logger);
        self::runRouter($router, $logger);
    }

    /**
     * Validate string-based Controller@method handlers and log mismatches.
     *
     * @param object $router
     * @param LoggerInterface $logger
     * @return void
     */
    public static function assertRouteHandlers(object $router, LoggerInterface $logger): void
    {
        try {
            if (!method_exists($router, 'getRouteList')) {
                return;
            }

            $routes = $router->getRouteList();
        } catch (Throwable $e) {
            $logger->warning('route list unavailable', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 200),
            ]);

            return;
        }

        if (!is_array($routes)) {
            return;
        }

        /** @var array<int, array<string, mixed>> $routeList */
        $routeList = $routes;
        $errors = RouteValidator::validateRouteList($routeList);

        foreach ($errors as $error) {
            $logger->warning('invalid route handler', [
                'error' => substr(str_replace(["\r", "\n"], ' ', $error), 0, 500),
            ]);
        }

        if ($errors !== []) {
            $logger->info('route validation completed with errors', ['count' => count($errors)]);
        } else {
            $logger->info('route validation completed', ['count' => count($routeList)]);
        }
    }

    /**
     * Run the router for the current request with correlated logging.
     *
     * @param RouterInterface $router
     * @param LoggerInterface $logger
     * @return void
     * @throws Throwable
     */
    private static function runRouter(RouterInterface $router, LoggerInterface $logger): void
    {
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $logger->info('router dispatch started', ['method' => $method, 'uri' => substr($uri, 0, 500)]);

        try {
            $router->run();
        } catch (Throwable $e) {
            $logger->error('router dispatch failed', [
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
                $logger->warning('route not found', ['method' => $method, 'uri' => substr($uri, 0, 500)]);
            } else {
                $logger->info('router dispatch completed', ['code' => $code === false ? 200 : $code]);
            }
        } catch (Throwable) {
        }
    }
}
