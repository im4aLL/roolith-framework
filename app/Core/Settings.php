<?php
namespace App\Core;

use Carbon\Carbon;

/**
 * App settings: locale and timezone resolution plus language cookie.
 */
class Settings
{
    /**
     * Cookie name holding the locale.
     *
     * @var string
     */
    public const LANG_COOKIE_NAME = 'lang';

    /**
     * Default locale (BC alias for defaultLocale() fallback).
     *
     * @var string
     */
    public const LANG_DEFAULT = 'en';

    /**
     * Default timezone when none is configured (sane UTC default).
     *
     * @var string
     */
    public const TIMEZONE_DEFAULT = 'UTC';

    /**
     * Resolve the default locale from config/env with a sane fallback.
     *
     * @return string Configured locale or en.
     */
    public static function defaultLocale(): string
    {
        try {
            $configured = \Roolith\Configuration\Config::get('locale');
        } catch (\Throwable) {
            $configured = null;
        }

        if (is_string($configured) && preg_match(Language::LOCALE_PATTERN, trim($configured)) === 1) {
            return trim($configured);
        }

        try {
            $env = Env::get('APP_LOCALE');
        } catch (\Throwable) {
            $env = null;
        }

        if (is_string($env) && preg_match(Language::LOCALE_PATTERN, trim($env)) === 1) {
            return trim($env);
        }

        return self::LANG_DEFAULT;
    }

    /**
     * Resolve the app timezone from config/env with a sane UTC default.
     *
     * @return string Valid PHP timezone identifier.
     */
    public static function defaultTimezone(): string
    {
        try {
            $configured = \Roolith\Configuration\Config::get('timezone');
        } catch (\Throwable) {
            $configured = null;
        }

        if (is_string($configured) && trim($configured) !== '' && in_array(trim($configured), timezone_identifiers_list(), true)) {
            return trim($configured);
        }

        try {
            $env = Env::get('APP_TIMEZONE');
        } catch (\Throwable) {
            $env = null;
        }

        if (is_string($env) && trim($env) !== '' && in_array(trim($env), timezone_identifiers_list(), true)) {
            return trim($env);
        }

        return self::TIMEZONE_DEFAULT;
    }

    /**
     * Apply the resolved timezone to the PHP process.
     *
     * @return string Applied timezone identifier.
     */
    public static function applyDefaultTimezone(): string
    {
        $timezone = self::defaultTimezone();

        try {
            date_default_timezone_set($timezone);
        } catch (\Throwable) {
        }

        return $timezone;
    }

    /**
     * Set language
     *
     * @param string $lang Requested locale name.
     * @return bool True when the cookie was queued.
     */
    public static function setLang(string $lang): bool
    {
        return Storage::setCookie(self::LANG_COOKIE_NAME, Language::sanitizeLang($lang), Carbon::now()->addMonths(1));
    }

    /**
     * Get language.
     *
     * @return string Sanitized locale name or the configured default.
     */
    public static function getLang(): string
    {
        $lang = Request::cookie(self::LANG_COOKIE_NAME);

        if (!is_string($lang) || trim($lang) === '') {
            return self::defaultLocale();
        }

        $sanitized = Language::sanitizeLang($lang);

        if ($sanitized === Language::FALLBACK_LANG && trim($lang) !== Language::FALLBACK_LANG) {
            $default = self::defaultLocale();

            if ($default !== Language::FALLBACK_LANG) {
                return $default;
            }
        }

        return $sanitized;
    }
}
