<?php
namespace App\Core;

use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Router;

/**
 * Shared router factory with a resettable singleton.
 */
class RouterFactory
{
    /**
     * Cached router instance.
     *
     * @var Router|null
     */
    private static ?Router $router = null;

    /**
     * Private constructor to enforce factory use.
     */
    private function __construct() {}

    /**
     * Get the shared router instance.
     *
     * @return Router Shared router.
     */    public static function getInstance(): Router
    {
        if (self::$router === null) {
            self::$router = new Router([], new RouterResponse(), new RouterRequest());
        }

        return self::$router;
    }

    /**
     * Clear the cached router instance.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$router = null;
    }

    /**
     * Clear the cached router instance (test seam).
     *
     * @return void
     */
    public static function resetForTests(): void
    {
        self::reset();
    }
}