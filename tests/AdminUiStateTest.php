<?php

namespace Tests;

use App\Controllers\Admin\AdminMiscController;
use PHPUnit\Framework\TestCase;

/**
 * Covers UI state allowlist validation, response contract, and cookie state helpers.
 */
class AdminUiStateTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $_serverBackup = [];

    /**
     * @var array<string, mixed>
     */
    private array $_postBackup = [];

    /**
     * @var array<string, mixed>
     */
    private array $_cookieBackup = [];

    /**
     * Back up superglobals before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__));
        }

        if (!defined('APP_VIEW_ROOT')) {
            define('APP_VIEW_ROOT', APP_ROOT . '/views');
        }

        if (!defined('ROOLITH_CONFIG_ROOT')) {
            define('ROOLITH_CONFIG_ROOT', APP_ROOT . '/config');
        }

        require_once APP_ROOT . '/cms-constant.php';
        require_once APP_ROOT . '/app/Utils/functions.php';
        require_once APP_ROOT . '/app/Utils/Admin/functions.php';

        $this->_serverBackup = $_SERVER;
        $this->_postBackup = $_POST;
        $this->_cookieBackup = $_COOKIE;
        $_POST = [];
        $_COOKIE = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    /**
     * Restore superglobals after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->_serverBackup;
        $_POST = $this->_postBackup;
        $_COOKIE = $this->_cookieBackup;

        parent::tearDown();
    }

    /**
     * Accepts valid hide_welcome_banner, hide_steps_banner, compact, and theme values.
     *
     * @return void
     */
    public function testStoreUiStatesAcceptsValidBannerCompactAndThemeValues(): void
    {
        $controller = new AdminMiscController();

        $_POST = [
            'hide_welcome_banner' => '1',
            'hide_steps_banner' => '0',
            'compact' => 'compact',
            'theme' => 'theme-dark',
        ];

        $firstResult = $controller->storeUiStates();
        $this->assertSame('success', $firstResult['status']);
        $this->assertSame([
            'hide_welcome_banner' => '1',
            'hide_steps_banner' => '0',
            'compact' => 'compact',
            'theme' => 'theme-dark',
        ], $firstResult['payload']);

        $_POST = [
            'hide_welcome_banner' => '0',
            'hide_steps_banner' => '1',
            'compact' => 'expanded',
            'theme' => 'theme-light',
        ];

        $secondResult = $controller->storeUiStates();
        $this->assertSame('success', $secondResult['status']);
        $this->assertSame([
            'hide_welcome_banner' => '0',
            'hide_steps_banner' => '1',
            'compact' => 'expanded',
            'theme' => 'theme-light',
        ], $secondResult['payload']);
    }

    /**
     * Rejects unknown keys and invalid values with an error response.
     *
     * @return void
     */
    public function testStoreUiStatesRejectsUnknownKeysAndInvalidValues(): void
    {
        $controller = new AdminMiscController();

        $_POST = [
            'arbitrary_cookie' => 'hacked',
            'hide_welcome_banner' => 'invalid',
            'hide_steps_banner' => 'yes',
            'compact' => 'mini',
            'theme' => 'solarized',
        ];

        $result = $controller->storeUiStates();
        $this->assertSame('error', $result['status']);
        $this->assertNull($result['payload']);
    }

    /**
     * Ignores unknown or invalid entries while persisting valid ones in a mixed request.
     *
     * @return void
     */
    public function testStoreUiStatesFiltersOutInvalidEntriesFromMixedPayload(): void
    {
        $controller = new AdminMiscController();

        $_POST = [
            'hide_welcome_banner' => '1',
            'hide_steps_banner' => 'true',
            'PHPSESSID' => 'spoofed',
        ];

        $result = $controller->storeUiStates();
        $this->assertSame('success', $result['status']);
        $this->assertSame([
            'hide_welcome_banner' => '1',
        ], $result['payload']);
    }

    /**
     * Returns null when unset and returns the stored string when present in cookies.
     *
     * @return void
     */
    public function testGetUiStateByKeyReadsCookieOrReturnsNull(): void
    {
        $this->assertNull(getUiStateByKey('hide_welcome_banner'));
        $this->assertNull(getUiStateByKey('hide_steps_banner'));

        $_COOKIE['hide_welcome_banner'] = '1';
        $_COOKIE['hide_steps_banner'] = '0';

        $this->assertSame('1', getUiStateByKey('hide_welcome_banner'));
        $this->assertSame('0', getUiStateByKey('hide_steps_banner'));
    }
}
