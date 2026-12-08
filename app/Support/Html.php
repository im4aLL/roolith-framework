<?php
namespace App\Support;

/**
 * HTML output escaping helpers.
 */
final class Html
{
    /**
     * Escape a value for HTML body or attribute context.
     *
     * @param mixed $value Raw value to escape.
     * @return string Escaped string safe for HTML output.
     */
    public static function escape(mixed $value): string
    {
        if (is_array($value)) {
            return '';
        }

        if (is_object($value) && !method_exists($value, '__toString')) {
            return '';
        }

        if (is_bool($value)) {
            $value = $value ? '1' : '';
        } elseif ($value === null) {
            $value = '';
        } elseif (is_object($value)) {
            $value = (string) $value;
        } elseif (!is_string($value) && !is_scalar($value)) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
