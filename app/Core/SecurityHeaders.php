<?php
namespace App\Core;

use Roolith\Configuration\Config;
use Throwable;

/**
 * Baseline HTTP security headers and per-request CSP nonce management.
 */
final class SecurityHeaders
{
    /** @var string|null */
    private static ?string $cspNonce = null;

    /**
     * Return baseline security headers for the current request.
     *
     * @return array<string, string>
     */
    public static function headers(): array
    {
        return [
            'Content-Security-Policy' => self::buildCspHeader(),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        ];
    }

    /**
     * Return the lazily generated per-request CSP script nonce.
     *
     * @return string
     */
    public static function cspNonce(): string
    {
        if (self::$cspNonce === null) {
            self::$cspNonce = base64_encode(random_bytes(16));
        }

        return self::$cspNonce;
    }

    /**
     * Reset the cached CSP nonce for tests.
     *
     * @return void
     */
    public static function resetCspNonce(): void
    {
        self::$cspNonce = null;
    }

    /**
     * Determine whether baseline security headers are enabled.
     *
     * @return bool
     */
    public static function isEnabled(): bool
    {
        try {
            $configured = Config::get('securityHeaders');

            if (is_bool($configured)) {
                return $configured;
            }
        } catch (Throwable) {
        }

        try {
            $raw = Env::get('SECURITY_HEADERS');

            if ($raw === null) {
                return true;
            }

            return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Send baseline security headers unless disabled or already sent.
     *
     * @return void
     */
    public static function send(): void
    {
        try {
            $enabled = self::isEnabled();
        } catch (Throwable) {
            $enabled = true;
        }

        if (!$enabled || headers_sent()) {
            return;
        }

        try {
            $isHttps = PreProcessor::currentScheme() === 'https';

            foreach (self::headers() as $name => $value) {
                if ($name === 'Strict-Transport-Security' && !$isHttps) {
                    continue;
                }

                header($name . ': ' . $value);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Build the Content-Security-Policy header value from config.
     *
     * @return string
     */
    private static function buildCspHeader(): string
    {
        $directives = ['default-src' => ["'self'"]];

        try {
            $configured = Config::get('csp');
        } catch (Throwable) {
            $configured = null;
        }

        if (is_array($configured)) {
            foreach ($configured as $directive => $sources) {
                if (!is_string($directive) || trim($directive) === '' || !is_array($sources)) {
                    continue;
                }

                $validSources = array_values(array_filter(
                    array_map(
                        static fn (mixed $source): string => is_string($source) ? str_replace(["\r", "\n"], '', trim($source)) : '',
                        $sources
                    ),
                    static fn (string $source): bool => $source !== ''
                ));

                if ($validSources !== []) {
                    if (!in_array("'none'", $validSources, true)) {
                        $validSources = array_values(array_unique(["'self'", ...$validSources]));
                    }

                    $directives[str_replace(["\r", "\n"], '', trim($directive))] = $validSources;
                }
            }
        }

        if (
            isset($directives['script-src'])
            && !in_array("'none'", $directives['script-src'], true)
            && !in_array("'unsafe-inline'", $directives['script-src'], true)
        ) {
            $nonceToken = "'nonce-" . self::cspNonce() . "'";
            if (!in_array($nonceToken, $directives['script-src'], true)) {
                $directives['script-src'][] = $nonceToken;
            }
        }

        $parts = [];
        foreach ($directives as $directive => $sources) {
            $parts[] = $directive . ' ' . implode(' ', $sources);
        }

        return implode('; ', $parts);
    }
}
