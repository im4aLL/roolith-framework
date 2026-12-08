<?php
namespace App\Support;

use App\Core\Env;
use Throwable;

/**
 * CLI-aware debug dump helper.
 */
final class Debug
{
    /**
     * Format a value for debug output without echoing.
     *
     * @param mixed $value Value to format.
     * @return string Formatted debug string.
     */
    public static function format(mixed $value): string
    {
        try {
            $dumped = print_r($value, true);
        } catch (Throwable) {
            $dumped = get_debug_type($value);
        }

        if (!is_string($dumped)) {
            $dumped = get_debug_type($value);
        }

        if (self::isCli()) {
            return $dumped . PHP_EOL;
        }

        return '<pre>' . Html::escape($dumped) . '</pre>';
    }

    /**
     * Print a value for debugging.
     *
     * @param mixed $value Value to print.
     * @param bool $exit Terminate after printing, dev environments only.
     * @return void
     */
    public static function dump(mixed $value, bool $exit = false): void
    {
        echo self::format($value);

        if ($exit && Env::isDevelopment()) {
            exit(0);
        }
    }

    /**
     * Check whether the current SAPI is CLI.
     *
     * @return bool True when running under CLI, false for web SAPIs.
     */
    public static function isCli(): bool
    {
        $sapi = php_sapi_name();

        return $sapi === 'cli' || $sapi === 'phpdbg';
    }
}
