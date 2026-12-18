<?php
namespace Tests;

use App\Core\Response;
use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Models\Admin\AdminUser;
use PHPUnit\Framework\TestCase;
use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Response as VendorResponse;

/**
 * Unit tests for hardened AdminAuthMiddleware session, user existence,
 * idle timeout, AJAX 401, and no-store cache headers.
 */
class AdminAuthMiddlewareTest extends TestCase
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $_sessionBackup = null;

    private bool $_hadSession = false;

    /**
     * @var array<string, mixed>
     */
    private array $_serverBackup = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__));
        }

        require_once APP_ROOT . '/cms-constant.php';
        require_once APP_ROOT . '/app/Utils/functions.php';

        $this->_hadSession = isset($_SESSION);
        $this->_sessionBackup = $this->_hadSession ? $_SESSION : null;
        $this->_serverBackup = $_SERVER;
        $_SESSION = [];
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        AdminAuthMiddleware::setNowForTests(null);
        $_SERVER = $this->_serverBackup;

        if ($this->_hadSession) {
            $_SESSION = $this->_sessionBackup ?? [];
        } else {
            unset($_SESSION);
        }
    }

    /**
     * @return void
     */
    public function testUnauthenticatedBrowserRequestRedirectsWithNoStoreHeaders(): void
    {
        $middleware = new AdminAuthMiddleware(static fn(): bool => false, 1800);
        $called = false;

        $result = $middleware->process(new RouterRequest(), static function () use (&$called): string {
            $called = true;
            return 'ok';
        });

        $this->assertFalse($called);
        $this->assertInstanceOf(VendorResponse::class, $result);
        $this->assertSame(303, $result->getStatusCode());
        $this->assertSame('no-store, no-cache, must-revalidate, private', $result->getHeader('Cache-Control'));
        $this->assertSame('no-cache', $result->getHeader('Pragma'));
    }

    /**
     * @return void
     */
    public function testUnauthenticatedAjaxRequestReturns401Json(): void
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $middleware = new AdminAuthMiddleware(static fn(): bool => false, 1800);
        $called = false;

        $result = $middleware->process(new RouterRequest(), static function () use (&$called): string {
            $called = true;
            return 'ok';
        });

        $this->assertFalse($called);
        $this->assertInstanceOf(Response::class, $result);
        $this->assertSame(401, $result->status());
        $this->assertSame('no-store, no-cache, must-revalidate, private', $result->header('Cache-Control'));
    }

    /**
     * @return void
     */
    public function testFalsyAndNonStringSessionValuesAreRejected(): void
    {
        $middleware = new AdminAuthMiddleware(static fn(): object => (object) ['id' => 1], 1800);

        foreach (['', '   ', 0, false, ['admin@roolith.com']] as $badValue) {
            $_SESSION[APP_ADMIN_SESSION_KEY] = $badValue;
            $called = false;

            $result = $middleware->process(new RouterRequest(), static function () use (&$called): string {
                $called = true;
                return 'ok';
            });

            $this->assertFalse($called);
            $this->assertInstanceOf(VendorResponse::class, $result);
            $this->assertSame(303, $result->getStatusCode());
        }
    }

    /**
     * @return void
     */
    public function testDeletedUserSessionIsInvalidatedAndRejected(): void
    {
        $_SESSION[APP_ADMIN_SESSION_KEY] = 'deleted@roolith.com';
        $_SESSION[AdminUser::LAST_ACTIVITY_SESSION_KEY] = time();

        $middleware = new AdminAuthMiddleware(static fn(): bool => false, 1800);
        $called = false;

        $result = $middleware->process(new RouterRequest(), static function () use (&$called): string {
            $called = true;
            return 'ok';
        });

        $this->assertFalse($called);
        $this->assertArrayNotHasKey(APP_ADMIN_SESSION_KEY, $_SESSION);
        $this->assertInstanceOf(VendorResponse::class, $result);
        $this->assertSame(303, $result->getStatusCode());
    }

    /**
     * @return void
     */
    public function testIdleTimeoutExpiryAndActivityTimestampRefresh(): void
    {
        $now = 1_700_000_000;
        AdminAuthMiddleware::setNowForTests($now);

        $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';
        $_SESSION[AdminUser::LAST_ACTIVITY_SESSION_KEY] = $now - 100;

        $middleware = new AdminAuthMiddleware(static fn(): object => (object) ['id' => 1], 1800);
        $called = false;

        $validResult = $middleware->process(new RouterRequest(), static function () use (&$called): Response {
            $called = true;
            return Response::html('dashboard');
        });

        $this->assertTrue($called);
        $this->assertInstanceOf(Response::class, $validResult);
        $this->assertSame('no-store, no-cache, must-revalidate, private', $validResult->header('Cache-Control'));
        $this->assertSame($now, $_SESSION[AdminUser::LAST_ACTIVITY_SESSION_KEY]);

        AdminAuthMiddleware::setNowForTests($now + 1801);
        $called = false;

        $expiredResult = $middleware->process(new RouterRequest(), static function () use (&$called): Response {
            $called = true;
            return Response::html('dashboard');
        });

        $this->assertFalse($called);
        $this->assertArrayNotHasKey(APP_ADMIN_SESSION_KEY, $_SESSION);
        $this->assertInstanceOf(VendorResponse::class, $expiredResult);
        $this->assertSame(303, $expiredResult->getStatusCode());
    }
}
