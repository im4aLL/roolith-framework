<?php
namespace App\Core;

use Roolith\Store\Database;
use Roolith\Store\Interfaces\DatabaseInterface;

/**
 * Shared database factory with a resettable singleton.
 */
class DatabaseFactory
{
    /**
     * Cached database instance.
     *
     * @var DatabaseInterface|null
     */
    private static DatabaseInterface|null $db = null;

    /**
     * Private constructor to enforce factory use.
     */
    private function __construct() {}

    /**
     * Get the shared database instance.
     *
     * @return DatabaseInterface Shared database instance.
     */
    public static function getInstance(): DatabaseInterface
    {
        if (self::$db === null) {
            self::$db = new Database();
            self::$db->debugMode(self::isDebugEnabled());
        }

        return self::$db;
    }

    /**
     * Check whether query debug should be on for the current environment.
     *
     * @return bool True in development, false otherwise.
     */
    public static function isDebugEnabled(): bool
    {
        return Env::isDevelopment();
    }

    /**
     * Run a callback inside a database transaction.
     *
     * @param callable $callback Work to run transactionally (receives DatabaseInterface).
     * @return mixed Callback return value.
     */
    public static function transaction(callable $callback): mixed
    {
        return self::getInstance()->transaction($callback);
    }

    /**
     * Clear the cached database instance.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$db = null;
    }

    /**
     * Clear the cached database instance (test seam).
     *
     * @return void
     */
    public static function resetForTests(): void
    {
        self::reset();
    }
}
