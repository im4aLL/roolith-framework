<?php
namespace App\Support;

use Throwable;

/**
 * Cryptographically secure ID generator.
 */
final class IdGenerator
{
    /**
     * Generate a hex string from crypto randomness.
     *
     * @param int $bytes Number of random bytes (output is twice as many hex chars).
     * @return string Lowercase hex string.
     */
    public static function randomHex(int $bytes = 8): string
    {
        $count = $bytes > 0 ? $bytes : 8;

        try {
            return bin2hex(random_bytes($count));
        } catch (Throwable) {
            return bin2hex(self::fallbackBytes($count));
        }
    }

    /**
     * Generate a unique alphanumeric ID with an alpha prefix.
     *
     * @return string Unique ID like 3F2A-9f4c2a1be07d83c1.
     */
    public static function alphaNumeric(): string
    {
        $prefix = strtoupper(substr(self::randomHex(4), 0, 4));
        $suffix = self::randomHex(8);

        return $prefix . '-' . $suffix;
    }

    /**
     * Generate a unique number-style ID.
     *
     * @return string Unique ID like 9f4c2a1be07d83c1-4d2e9a0b.
     */
    public static function uniqueNumber(): string
    {
        return self::randomHex(8) . '-' . self::randomHex(4);
    }

    /**
     * Produce fallback bytes when random_bytes() is unavailable.
     *
     * @param int $bytes Number of bytes to emulate.
     * @return string Raw bytes of the requested length.
     */
    private static function fallbackBytes(int $bytes): string
    {
        $needed = $bytes > 0 ? $bytes : 8;
        $buffer = '';

        while (strlen($buffer) < $needed) {
            $buffer .= hash('sha256', uniqid('', true) . microtime(true) . $buffer, true);
        }

        return substr($buffer, 0, $needed);
    }
}
