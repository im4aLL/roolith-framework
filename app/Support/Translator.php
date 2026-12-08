<?php
namespace App\Support;

use App\Utils\Str;

/**
 * Translation helper.
 */
final class Translator
{
    /**
     * Get a translated message.
     *
     * @param string $key Message key in dot notation (for example errors.required).
     * @return mixed Message value or null when missing.
     */
    public static function trans(string $key): mixed
    {
        return Str::getMessage($key);
    }
}
