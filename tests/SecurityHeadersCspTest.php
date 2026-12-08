<?php

namespace Tests;

use App\Core\ConfigValidator;
use App\Core\Exceptions\Exception;
use App\Core\SecurityHeaders;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Roolith\Configuration\Config;

class SecurityHeadersCspTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__));
        }

        if (!defined('ROOLITH_CONFIG_ROOT')) {
            define('ROOLITH_CONFIG_ROOT', APP_ROOT . '/config');
        }

        Config::reset();
        SecurityHeaders::resetCspNonce();
    }

    protected function tearDown(): void
    {
        SecurityHeaders::resetCspNonce();
        Config::reset();
        parent::tearDown();
    }

    /**
     * Override loaded config values in memory for isolated unit tests.
     *
     * @param array<string, mixed> $values
     */
    private function setConfigValues(array $values): void
    {
        Config::getInstance();

        $prop = new ReflectionProperty(Config::class, 'configArray');
        $prop->setValue(null, $values);
    }

    public function testSecurityHeadersIncludesConfiguredCspDirectives(): void
    {
        $this->setConfigValues([
            'csp' => [
                'style-src' => ["'unsafe-inline'", 'https://cdn.jsdelivr.net'],
                'font-src' => ['https://cdn.jsdelivr.net'],
                'img-src' => ['data:'],
                'script-src' => ['https://cdn.jsdelivr.net'],
                'connect-src' => ['https://cdn.jsdelivr.net'],
            ],
        ]);

        $headers = SecurityHeaders::headers();
        $nonce = SecurityHeaders::cspNonce();

        $this->assertSame(
            "default-src 'self'; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; font-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:; script-src 'self' https://cdn.jsdelivr.net 'nonce-{$nonce}'; connect-src 'self' https://cdn.jsdelivr.net",
            $headers['Content-Security-Policy']
        );
    }

    public function testCspNonceIsStableWithinRequestAndChangesAfterReset(): void
    {
        $first = SecurityHeaders::cspNonce();
        $second = SecurityHeaders::cspNonce();

        $this->assertSame($first, $second);
        $this->assertNotSame('', $first);

        SecurityHeaders::resetCspNonce();
        $afterReset = SecurityHeaders::cspNonce();

        $this->assertNotSame($first, $afterReset);
    }

    public function testScriptSrcWithUnsafeInlineOrNoneDoesNotAppendNonce(): void
    {
        $this->setConfigValues([
            'csp' => [
                'script-src' => ["'unsafe-inline'"],
            ],
        ]);

        $this->assertSame(
            "default-src 'self'; script-src 'self' 'unsafe-inline'",
            SecurityHeaders::headers()['Content-Security-Policy']
        );

        $this->setConfigValues([
            'csp' => [
                'script-src' => ["'none'"],
            ],
        ]);

        $this->assertSame(
            "default-src 'self'; script-src 'none'",
            SecurityHeaders::headers()['Content-Security-Policy']
        );
    }

    public function testSecurityHeadersFallsBackToDefaultSelfWhenCspMissing(): void
    {
        $this->setConfigValues([
            'baseUrl' => 'https://example.test/',
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $headers = SecurityHeaders::headers();

        $this->assertSame("default-src 'self'", $headers['Content-Security-Policy']);
    }

    public function testSecurityHeadersStripsCrLfFromConfiguredCsp(): void
    {
        $this->setConfigValues([
            'csp' => [
                "style-src\r\n" => ["https://cdn.jsdelivr.net\r\n"],
            ],
        ]);

        $headers = SecurityHeaders::headers();

        $this->assertSame(
            "default-src 'self'; style-src 'self' https://cdn.jsdelivr.net",
            $headers['Content-Security-Policy']
        );
    }

    public function testSecurityHeadersDeduplicatesSelfWhenAlreadyPresent(): void
    {
        $this->setConfigValues([
            'csp' => [
                'style-src' => ["'self'", 'https://cdn.jsdelivr.net'],
            ],
        ]);

        $headers = SecurityHeaders::headers();

        $this->assertSame(
            "default-src 'self'; style-src 'self' https://cdn.jsdelivr.net",
            $headers['Content-Security-Policy']
        );
    }

    public function testConfigValidatorAcceptsConfiguredCsp(): void
    {
        $this->setConfigValues([
            'baseUrl' => 'https://example.test/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
            'csp' => [
                'style-src' => ["'self'", 'https://cdn.jsdelivr.net'],
                'img-src' => ["'self'", 'data:'],
            ],
        ]);

        ConfigValidator::validate();
        $this->addToAssertionCount(1);
    }

    public function testConfigValidatorRejectsNonArrayCsp(): void
    {
        $this->setConfigValues([
            'baseUrl' => 'https://example.test/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
            'csp' => "default-src 'self'",
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("'csp' must be an associative array");
        ConfigValidator::validate();
    }

    public function testConfigValidatorRejectsEmptyCspDirectiveSources(): void
    {
        $this->setConfigValues([
            'baseUrl' => 'https://example.test/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
            'csp' => [
                'style-src' => [],
            ],
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("non-empty array of sources");
        ConfigValidator::validate();
    }
}
