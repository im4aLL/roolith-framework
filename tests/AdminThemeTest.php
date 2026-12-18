<?php

namespace Tests;

use App\Controllers\Admin\AdminThemeController;
use App\Core\DatabaseFactory;
use App\Core\Response;
use App\Core\RouterFactory;
use App\Core\Storage;
use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Services\Admin\AdminThemeManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Roolith\Store\Interfaces\DatabaseInterface;
use Roolith\Store\Responses\InsertResponse;
use Roolith\Store\Responses\UpdateResponse;
use RuntimeException;

/**
 * Unit and controller tests for AdminThemeManager, AdminThemeController, and theme routes.
 */
class AdminThemeTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $_serverBackup = [];

    /**
     * @var array<string, mixed>
     */
    private array $_getBackup = [];

    /**
     * @var array<string, mixed>
     */
    private array $_postBackup = [];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $_sessionBackup = null;

    private bool $_hadSession = false;

    /**
     * Prepare environment constants and backup superglobals.
     *
     * @return void
     */
    protected function setUp(): void
    {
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
        $this->_getBackup = $_GET;
        $this->_postBackup = $_POST;
        $this->_hadSession = isset($_SESSION);
        $this->_sessionBackup = $this->_hadSession ? $_SESSION : null;
        $_SESSION = [];
    }

    /**
     * Restore superglobals and reset framework singletons.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->_serverBackup;
        $_GET = $this->_getBackup;
        $_POST = $this->_postBackup;

        if ($this->_hadSession && is_array($this->_sessionBackup)) {
            $_SESSION = $this->_sessionBackup;
        } else {
            unset($_SESSION);
        }

        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');
        $dbProp->setValue(null, null);

        RouterFactory::reset();
    }

    /**
     * Verify themes() returns all five presets in expected order with required metadata.
     *
     * @return void
     */
    public function testThemesRegistryOrderAndMetadata(): void
    {
        $manager = new AdminThemeManager(static fn (): ?string => null);
        $themes = $manager->themes();

        $this->assertSame(['default', 'indigo', 'emerald', 'amber', 'rose'], array_keys($themes));

        foreach ($themes as $key => $theme) {
            $this->assertSame($key, $theme['key']);
            $this->assertNotSame('', $theme['name']);
            $this->assertNotSame('', $theme['description']);
            $this->assertCount(3, $theme['swatches']['light']);
            $this->assertCount(3, $theme['swatches']['dark']);
        }
    }

    /**
     * Verify isValidTheme() enforces the strict allowlist.
     *
     * @return void
     */
    public function testIsValidThemeEnforcesAllowlist(): void
    {
        $manager = new AdminThemeManager(static fn (): ?string => null);

        foreach (['default', 'indigo', 'emerald', 'amber', 'rose'] as $valid) {
            $this->assertTrue($manager->isValidTheme($valid));
        }

        $this->assertFalse($manager->isValidTheme(''));
        $this->assertFalse($manager->isValidTheme('INDIGO'));
        $this->assertFalse($manager->isValidTheme('neon'));
        $this->assertFalse($manager->isValidTheme('indigo" onclick="alert(1)'));
    }

    /**
     * Verify getActiveTheme() falls back to default on missing, invalid, or failing reads.
     *
     * @return void
     */
    public function testGetActiveThemeFallbacksAndValidValues(): void
    {
        $nullManager = new AdminThemeManager(static fn (): ?string => null);
        $this->assertSame(AdminThemeManager::DEFAULT_THEME, $nullManager->getActiveTheme());

        $invalidManager = new AdminThemeManager(static fn (): string => 'nonexistent');
        $this->assertSame(AdminThemeManager::DEFAULT_THEME, $invalidManager->getActiveTheme());

        $throwingManager = new AdminThemeManager(static function (): ?string {
            throw new RuntimeException('DB unavailable');
        });
        $this->assertSame(AdminThemeManager::DEFAULT_THEME, $throwingManager->getActiveTheme());

        $validManager = new AdminThemeManager(static fn (): string => ' emerald ');
        $this->assertSame('emerald', $validManager->getActiveTheme());

        $classicManager = new AdminThemeManager(static fn (): string => 'default');
        $this->assertSame('default', $classicManager->getActiveTheme());
    }

    /**
     * Verify setActiveTheme() validates before writing and handles writer failures safely.
     *
     * @return void
     */
    public function testSetActiveThemeValidatesAndPersists(): void
    {
        $saved = null;
        $writerCalls = 0;

        $manager = new AdminThemeManager(
            static function () use (&$saved): ?string {
                return $saved;
            },
            static function (string $theme) use (&$saved, &$writerCalls): bool {
                $writerCalls++;
                $saved = $theme;

                return true;
            }
        );

        $this->assertFalse($manager->setActiveTheme('invalid-theme'));
        $this->assertSame(0, $writerCalls);
        $this->assertNull($saved);

        $this->assertTrue($manager->setActiveTheme(' amber '));
        $this->assertSame(1, $writerCalls);
        $this->assertSame('amber', $saved);
        $this->assertSame('amber', $manager->getActiveTheme());

        $failingManager = new AdminThemeManager(
            static fn (): ?string => null,
            static function (): bool {
                throw new RuntimeException('Write failed');
            }
        );
        $this->assertFalse($failingManager->setActiveTheme('rose'));
    }

    /**
     * Verify setActiveTheme() uses ORM insert when no row exists and update when a row exists.
     *
     * @return void
     */
    public function testSetActiveThemeOrmInsertAndUpdateBranches(): void
    {
        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');

        // Insert branch: no existing admin-theme row
        $insertDb = $this->createMock(DatabaseInterface::class);
        $insertDb->method('table')->willReturnSelf();
        $insertDb->method('where')->willReturnSelf();
        $insertDb->method('first')->willReturn(false);
        $insertDb->expects($this->once())
            ->method('insert')
            ->with([
                'item' => AdminThemeManager::SETTING_KEY,
                'value' => 'amber',
                'type' => AdminThemeManager::SETTING_TYPE,
            ])
            ->willReturn(new InsertResponse(['affectedRow' => 1, 'insertedId' => 10]));
        $insertDb->expects($this->never())->method('update');

        $dbProp->setValue(null, $insertDb);
        $manager = new AdminThemeManager();
        $this->assertTrue($manager->setActiveTheme('amber'));

        // Update branch: existing admin-theme row
        $updateDb = $this->createMock(DatabaseInterface::class);
        $updateDb->method('table')->willReturnSelf();
        $updateDb->method('where')->willReturnSelf();
        $updateDb->method('first')->willReturn((object) ['id' => 10, 'item' => 'admin-theme', 'value' => 'amber']);
        $updateDb->expects($this->once())
            ->method('update')
            ->with(
                ['value' => 'rose', 'type' => AdminThemeManager::SETTING_TYPE],
                ['item' => AdminThemeManager::SETTING_KEY]
            )
            ->willReturn(new UpdateResponse(['affectedRow' => 1]));
        $updateDb->expects($this->never())->method('insert');

        $dbProp->setValue(null, $updateDb);
        $this->assertTrue($manager->setActiveTheme('rose'));
    }

    /**
     * Verify AdminThemeController::update() saves valid themes and redirects with success flash.
     *
     * @return void
     */
    public function testControllerUpdateSavesValidThemeAndRedirects(): void
    {
        require APP_ROOT . '/app/Http/cms-routes.php';

        $stored = 'indigo';
        $manager = new AdminThemeManager(
            static function () use (&$stored): string {
                return $stored;
            },
            static function (string $theme) use (&$stored): bool {
                $stored = $theme;

                return true;
            }
        );

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['theme' => 'rose'];

        $controller = new AdminThemeController($manager);
        $response = $controller->update();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(303, $response->status());
        $this->assertStringEndsWith('/admin/themes', (string) $response->header('Location'));
        $this->assertSame('rose', $stored);
        $this->assertSame(
            'Default admin theme updated to "Rose Obsidian".',
            Storage::getTemp('_admin_theme_success')
        );
        $this->assertFalse(Storage::getTemp('_admin_theme_error'));
    }

    /**
     * Verify AdminThemeController::update() rejects invalid themes with error flash and 303 redirect.
     *
     * @return void
     */
    public function testControllerUpdateRejectsInvalidThemeAndRedirects(): void
    {
        require APP_ROOT . '/app/Http/cms-routes.php';

        $writerCalled = false;
        $manager = new AdminThemeManager(
            static fn (): string => 'indigo',
            static function () use (&$writerCalled): bool {
                $writerCalled = true;

                return true;
            }
        );

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['theme' => 'unknown-theme'];

        $controller = new AdminThemeController($manager);
        $response = $controller->update();

        $this->assertSame(303, $response->status());
        $this->assertStringEndsWith('/admin/themes', (string) $response->header('Location'));
        $this->assertFalse($writerCalled);
        $this->assertSame('Invalid theme selected.', Storage::getTemp('_admin_theme_error'));
        $this->assertFalse(Storage::getTemp('_admin_theme_success'));
    }

    /**
     * Verify AdminThemeController::update() reports persistence errors cleanly.
     *
     * @return void
     */
    public function testControllerUpdateReportsPersistenceFailure(): void
    {
        require APP_ROOT . '/app/Http/cms-routes.php';

        $manager = new AdminThemeManager(
            static fn (): string => 'indigo',
            static fn (): bool => false
        );

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['theme' => 'emerald'];

        $controller = new AdminThemeController($manager);
        $response = $controller->update();

        $this->assertSame(303, $response->status());
        $this->assertSame('Unable to save default admin theme.', Storage::getTemp('_admin_theme_error'));
        $this->assertFalse(Storage::getTemp('_admin_theme_success'));
    }

    /**
     * Verify AdminThemeController::update() rejects non-string POST input safely.
     *
     * @return void
     */
    public function testControllerUpdateRejectsNonStringPostInput(): void
    {
        require APP_ROOT . '/app/Http/cms-routes.php';

        $writerCalled = false;
        $manager = new AdminThemeManager(
            static fn (): string => 'indigo',
            static function () use (&$writerCalled): bool {
                $writerCalled = true;

                return true;
            }
        );

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['theme' => ['indigo']];

        $controller = new AdminThemeController($manager);
        $response = $controller->update();

        $this->assertSame(303, $response->status());
        $this->assertStringEndsWith('/admin/themes', (string) $response->header('Location'));
        $this->assertFalse($writerCalled);
        $this->assertSame('Invalid theme selected.', Storage::getTemp('_admin_theme_error'));
        $this->assertFalse(Storage::getTemp('_admin_theme_success'));
    }

    /**
     * Verify AdminThemeController::index() renders escaped flash success and error messages.
     *
     * @return void
     */
    public function testControllerIndexRendersEscapedFlashMessages(): void
    {
        require APP_ROOT . '/app/Http/cms-routes.php';

        $fakeDb = $this->createStub(DatabaseInterface::class);
        $fakeDb->method('query')->willReturnSelf();
        $fakeDb->method('table')->willReturnSelf();
        $fakeDb->method('where')->willReturnSelf();
        $fakeDb->method('first')->willReturn((object) [
            'id' => 1,
            'name' => 'Admin',
            'email' => 'admin@roolith.com',
            'role' => 'Administrator',
            'value' => 'false',
            'page_count' => 0,
            'category_count' => 0,
            'module_count' => 0,
            'module_settings_count' => 0,
            'unread_message_count' => 0,
            'custom_field_count' => 0,
            'recent_failed_login_count' => 0,
        ]);

        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');
        $dbProp->setValue(null, $fakeDb);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/admin/themes';
        $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';

        Storage::temp('_admin_theme_success', 'Saved <script>alert("ok")</script>');
        Storage::temp('_admin_theme_error', 'Failed <img src=x onerror=alert(1)>');

        $manager = new AdminThemeManager(static fn (): string => 'indigo');
        $controller = new AdminThemeController($manager);
        $html = $controller->index();

        $this->assertStringContainsString('message-success', $html);
        $this->assertStringContainsString('message-danger', $html);
        $this->assertStringNotContainsString('<script>alert("ok")</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        $this->assertStringContainsString('Saved &lt;script&gt;alert(&quot;ok&quot;)&lt;/script&gt;', $html);
        $this->assertStringContainsString('Failed &lt;img src=x onerror=alert(1)&gt;', $html);
    }

    /**
     * Verify AdminThemeController::index() renders theme cards and protects routes with auth/CSRF middleware.
     *
     * @return void
     */
    public function testThemeRoutesAndIndexViewRendering(): void
    {
        require APP_ROOT . '/app/Http/cms-routes.php';

        /** @var array<int, array<string, mixed>> $routes */
        $routes = RouterFactory::getInstance()->getRouteList();
        $matched = [];

        foreach ($routes as $route) {
            $name = (string) ($route['name'] ?? '');

            if (in_array($name, ['admin.themes.index', 'admin.themes.update'], true)) {
                $matched[$name] = $route;
            }
        }

        $this->assertArrayHasKey('admin.themes.index', $matched);
        $this->assertArrayHasKey('admin.themes.update', $matched);
        $this->assertSame('GET', strtoupper((string) ($matched['admin.themes.index']['method'] ?? '')));
        $this->assertSame(AdminThemeController::class . '@index', $matched['admin.themes.index']['execute'] ?? '');
        $this->assertSame([AdminAuthMiddleware::class, CsrfMiddleware::class], $matched['admin.themes.index']['middleware'] ?? []);
        $this->assertSame('POST', strtoupper((string) ($matched['admin.themes.update']['method'] ?? '')));
        $this->assertSame(AdminThemeController::class . '@update', $matched['admin.themes.update']['execute'] ?? '');
        $this->assertSame([AdminAuthMiddleware::class, CsrfMiddleware::class], $matched['admin.themes.update']['middleware'] ?? []);

        $fakeDb = $this->createStub(DatabaseInterface::class);
        $fakeDb->method('query')->willReturnSelf();
        $fakeDb->method('table')->willReturnSelf();
        $fakeDb->method('where')->willReturnSelf();
        $fakeDb->method('first')->willReturn((object) [
            'id' => 1,
            'name' => 'Admin',
            'email' => 'admin@roolith.com',
            'role' => 'Administrator',
            'value' => 'false',
            'page_count' => 0,
            'category_count' => 0,
            'module_count' => 0,
            'module_settings_count' => 0,
            'unread_message_count' => 0,
            'custom_field_count' => 0,
            'recent_failed_login_count' => 0,
        ]);

        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');
        $dbProp->setValue(null, $fakeDb);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/admin/themes';
        $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';

        $manager = new AdminThemeManager(static fn (): string => 'emerald');
        $controller = new AdminThemeController($manager);
        $html = $controller->index();

        $this->assertStringContainsString('data-admin-theme="emerald"', $html);
        $this->assertStringContainsString('Classic', $html);
        $this->assertStringContainsString('Indigo Slate', $html);
        $this->assertStringContainsString('Emerald Forest', $html);
        $this->assertStringContainsString('Amber Stone', $html);
        $this->assertStringContainsString('Rose Obsidian', $html);
        $this->assertStringContainsString('data-preview-theme="amber"', $html);
        $this->assertStringContainsString('Current Default', $html);
    }
}
