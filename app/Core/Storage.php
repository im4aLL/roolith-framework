<?php
namespace App\Core;

use Carbon\Carbon;
use Roolith\Configuration\Config;
use Throwable;

class Storage
{
    /**
     * Session key holding one-request flash data.
     *
     * @var string
     */
    protected static string $tempKey = '_temp_';

    /**
     * Clear facade state for tests (test seam).
     *
     * @return void
     */
    public static function resetForTests(): void
    {
        self::$tempKey = '_temp_';
    }

    /**
     * Set cookie with hardened defaults.
     *
     * @param string $name Cookie name.
     * @param mixed $value Cookie value cast to string.
     * @param Carbon $expiration Expiry moment.
     * @return bool True when the cookie header was queued.
     */
    public static function setCookie(string $name, mixed $value, Carbon $expiration): bool
    {
        return setcookie($name, (string) $value, self::cookieOptions($expiration->getTimestamp()));
    }

    /**
     * Delete cookie using the same path and domain it was set with.
     *
     * @param string $name Cookie name.
     * @return bool True when the expiry header was queued.
     */
    public static function deleteCookie(string $name): bool
    {
        $result = setcookie($name, '', self::cookieOptions(time() - 3600));

        unset($_COOKIE[$name]);

        return $result;
    }

    /**
     * Build hardened cookie options shared by set and delete.
     *
     * @param int $expires Unix timestamp for expiry.
     * @return array{expires: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string} Options for setcookie().
     */
    public static function cookieOptions(int $expires): array
    {
        return [
            'expires' => $expires,
            'path' => self::configString('cookiePath', '/'),
            'domain' => self::configString('cookieDomain', ''),
            'secure' => self::configBool('cookieSecure', Session::defaultSecure()),
            'httponly' => true,
            'samesite' => self::configSameSite(),
        ];
    }

    /**
     * Get cookie by name
     *
     * @param string $name Cookie name.
     * @return mixed Cookie value or null when missing.
     */
    public static function getCookie(string $name): mixed
    {
        return $_COOKIE[$name] ?? null;
    }

    /**
     * Set session value, starting the session once via Session helper.
     *
     * @param string $name Session key.
     * @param mixed $value Session value.
     * @return bool True when stored, false when the session failed to start.
     */
    public static function setSession(string $name, mixed $value): bool
    {
        $started = Session::start();

        if (!$started) {
            return false;
        }

        $_SESSION[$name] = $value;

        return true;
    }

    /**
     * Get session value by name
     *
     * @param string $name Session key.
     * @return mixed Session value or false when missing (including stored null).
     */
    public static function getSession(string $name): mixed
    {
        return $_SESSION[$name] ?? false;
    }

    /**
     * Has session
     *
     * @param string $name Session key.
     * @return boolean True when the key exists.
     */
    public static function hasSession(string $name): bool
    {
        return isset($_SESSION[$name]);
    }

    /**
     * Delete session
     *
     * @param string $name Session key.
     * @return bool True when a value was removed.
     */
    public static function deleteSession(string $name): bool
    {
        if (self::hasSession($name)) {
            unset($_SESSION[$name]);

            return true;
        }

        return false;
    }

    /**
     * Set flash data for the next request.
     *
     * @param string $name Flash key.
     * @param mixed $value Flash value.
     * @return bool True when stored, false when the session failed to start.
     */
    public static function temp(string $name, mixed $value): bool
    {
        if (!self::hasSession(self::$tempKey) || !is_array($_SESSION[self::$tempKey])) {
            if (!self::setSession(self::$tempKey, ['current' => [], 'next' => []])) {
                return false;
            }
        }

        if (!isset($_SESSION[self::$tempKey]['next']) || !is_array($_SESSION[self::$tempKey]['next'])) {
            $_SESSION[self::$tempKey]['next'] = [];
        }

        $_SESSION[self::$tempKey]['next'][$name] = $value;

        return true;
    }

    /**
     * Age flash data at the end of a request lifecycle.
     *
     * @return void
     */
    public static function ageTemp(): void
    {
        if (!self::hasSession(self::$tempKey) || !is_array($_SESSION[self::$tempKey])) {
            return;
        }

        $next = $_SESSION[self::$tempKey]['next'] ?? [];

        if (!is_array($next) || $next === []) {
            self::deleteSession(self::$tempKey);

            return;
        }

        $_SESSION[self::$tempKey] = [
            'current' => $next,
            'next' => [],
        ];
    }

    /**
     * Remove temp data
     *
     * @return boolean True when flash data was removed.
     */
    public static function removeTemp(): bool
    {
        return self::deleteSession(self::$tempKey);
    }

    /**
     * Get temp data by name
     *
     * @param string $name Flash key.
     * @return mixed Flash value or false when missing.
     */
    public static function getTemp(string $name): mixed
    {
        if (!self::hasSession(self::$tempKey) || !is_array($_SESSION[self::$tempKey])) {
            return false;
        }

        $flash = $_SESSION[self::$tempKey];

        if (isset($flash['current']) && is_array($flash['current']) && isset($flash['current'][$name])) {
            return $flash['current'][$name];
        }

        if (isset($flash['next']) && is_array($flash['next']) && isset($flash['next'][$name])) {
            return $flash['next'][$name];
        }

        return false;
    }

    /**
     * Read a string config key with a default, never throwing.
     *
     * @param string $key Config key to read.
     * @param string $default Fallback when missing or not a string.
     * @return string Configured string or the default.
     */
    private static function configString(string $key, string $default): string
    {
        try {
            $value = Config::get($key);
        } catch (Throwable) {
            $value = null;
        }

        if (is_string($value) && ($key !== 'cookiePath' || trim($value) !== '')) {
            return $value;
        }

        $envValue = self::readEnv(self::envKeyForString($key));

        if (is_string($envValue) && ($key !== 'cookiePath' || trim($envValue) !== '')) {
            return $envValue;
        }

        return $default;
    }

    /**
     * Read a bool config key with a default, never throwing.
     *
     * @param string $key Config key to read.
     * @param bool $default Fallback when missing or not a bool.
     * @return bool Configured bool or the default.
     */
    private static function configBool(string $key, bool $default): bool
    {
        try {
            $value = Config::get($key);
        } catch (Throwable) {
            $value = null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if ($key === 'cookieSecure') {
            $envValue = self::readEnv('COOKIE_SECURE');

            if ($envValue !== null) {
                return filter_var($envValue, FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $default;
    }

    /**
     * Read the SameSite config with a Lax default.
     *
     * @return string One of Lax, Strict, None.
     */
    private static function configSameSite(): string
    {
        try {
            $value = Config::get('cookieSameSite');
        } catch (Throwable) {
            $value = null;
        }

        if (in_array($value, ['Lax', 'Strict', 'None'], true)) {
            return $value;
        }

        $envValue = self::readEnv('COOKIE_SAMESITE');

        if (in_array($envValue, ['Lax', 'Strict', 'None'], true)) {
            return $envValue;
        }

        return 'Lax';
    }

    /**
     * Read an Env var without ever throwing.
     *
     * @param string|null $envKey Env var name or null when no fallback exists.
     * @return string|null Trimmed Env value or null when unset.
     */
    private static function readEnv(?string $envKey): ?string
    {
        if ($envKey === null) {
            return null;
        }

        try {
            return Env::get($envKey);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Map a string config key to its Env var name.
     *
     * @param string $key Config key to map.
     * @return string|null Env var name or null when no Env fallback exists.
     */
    private static function envKeyForString(string $key): ?string
    {
        return match ($key) {
            'cookiePath' => 'COOKIE_PATH',
            'cookieDomain' => 'COOKIE_DOMAIN',
            default => null,
        };
    }
}
