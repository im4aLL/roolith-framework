<?php
namespace Tests;

use App\Core\SecurityHeaders;
use PHPUnit\Framework\TestCase;
use Roolith\Configuration\Config;

/**
 * Covers baseline security headers.
 */
class SecurityHeadersTest extends TestCase
{
    /**
     * Initialize config root and reset cached state before each test.
     *
     * @return void
     */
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

    /**
     * Reset cached config and CSP nonce after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        SecurityHeaders::resetCspNonce();
        Config::reset();
        parent::tearDown();
    }

    /**
     * Baseline map must contain all five headers with safe values.
     *
     * @return void
     */
    public function testSecurityHeadersContainBaseline(): void
    {
        $headers = SecurityHeaders::headers();
        $nonce = SecurityHeaders::cspNonce();

        $this->assertSame(
            "default-src 'self'; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; img-src 'self' data: https://www.gravatar.com https://static.cdnlogo.com https://api.iconify.design; script-src 'self' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net 'nonce-{$nonce}'; connect-src 'self' https://cdn.jsdelivr.net; frame-src 'self' https://youtube.com https://www.youtube.com https://www.youtube-nocookie.com",
            $headers['Content-Security-Policy']
        );
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
        $this->assertSame('SAMEORIGIN', $headers['X-Frame-Options']);
        $this->assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy']);
        $this->assertSame('max-age=31536000; includeSubDomains', $headers['Strict-Transport-Security']);
    }
}
