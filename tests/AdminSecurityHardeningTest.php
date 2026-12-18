<?php
namespace Tests;

use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminCategoryController;
use App\Controllers\Admin\AdminCustomFieldController;
use App\Controllers\Admin\AdminMiscController;
use App\Controllers\Admin\AdminModuleSettingController;
use App\Controllers\Admin\AdminSecurityController;
use App\Core\ConfigValidator;
use App\Core\Csrf;
use App\Core\DatabaseFactory;
use App\Core\Env;
use App\Core\Exceptions\Exception as CoreException;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\RouterFactory;
use App\Core\Storage;
use App\Core\Validator;
use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Models\Admin\AdminUser;
use App\Services\Admin\AdminLoginAttemptStoreInterface;
use App\Services\Admin\AdminLoginGuard;
use App\Utils\Util;
use ArrayObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionClass;
use Roolith\Configuration\Config;
use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Response as VendorResponse;
use Roolith\Store\Interfaces\DatabaseInterface;
use Roolith\Store\Interfaces\PaginatorInterface;
use Roolith\Store\Responses\InsertResponse;
use Roolith\Store\Responses\UpdateResponse;
use Stringable;

/**
 * Integration and regression tests for admin login brute-force protection,
 * CSRF enforcement, password update hardening, UI state cookie allowlisting,
 * CRUD _csrf stripping, and admin route middleware wiring.
 */
class AdminSecurityHardeningTest extends TestCase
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
     * @var array<string, mixed>|null
     */
    private ?array $_sessionBackup = null;

    private bool $_hadSession = false;

    /**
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

        $ref = new ReflectionClass(Config::class);
        $configProp = $ref->getProperty('configArray');
        $currentConfig = $configProp->getValue();

        if (!is_array($currentConfig) || !isset($currentConfig['baseUrl'])) {
            $configProp->setValue(null, [
                'baseUrl' => 'http://localhost:8080/',
                'viteDevServer' => '',
                'database' => null,
                'version' => '1.0.0',
                'forceNonWww' => true,
            ]);
        }

        $this->_serverBackup = $_SERVER;
        $this->_postBackup = $_POST;
        $this->_cookieBackup = $_COOKIE;
        $this->_hadSession = isset($_SESSION);
        $this->_sessionBackup = $this->_hadSession ? $_SESSION : null;

        $_SESSION = [];
        $_POST = [];
        $_COOKIE = [];
        $_SERVER['REMOTE_ADDR'] = '198.51.100.42';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        AdminLoginGuard::setNowForTests(null);
        Log::resetForTests();
        DatabaseFactory::resetForTests();
        RouterFactory::reset();
        $_SERVER = $this->_serverBackup;
        $_POST = $this->_postBackup;
        $_COOKIE = $this->_cookieBackup;

        if ($this->_hadSession) {
            $_SESSION = $this->_sessionBackup ?? [];
        } else {
            unset($_SESSION);
        }
    }

    /**
     * @return void
     */
    public function testPostLoginWithoutCsrfReturns403(): void
    {
        $middleware = new CsrfMiddleware();
        $request = new RouterRequest();
        $called = false;

        $result = $middleware->process($request, static function () use (&$called): string {
            $called = true;
            return 'ok';
        });

        $this->assertFalse($called);
        $this->assertInstanceOf(VendorResponse::class, $result);
        $this->assertSame(403, $result->getStatusCode());

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $ajaxResult = $middleware->process($request, static function () use (&$called): string {
            $called = true;
            return 'ok';
        });

        $this->assertFalse($called);
        $this->assertInstanceOf(Response::class, $ajaxResult);
        $this->assertSame(403, $ajaxResult->status());
    }

    /**
     * @return void
     */
    public function testCookieRotatingBruteForceWithValidCsrfTriggers429AndRetryAfter(): void
    {
        $store = $this->_createInMemoryStore();
        $guard = new AdminLoginGuard($store, null, 3, 10, 900, 900, 30);
        AdminLoginGuard::setNowForTests(1_700_000_000);

        $userStub = $this->createStub(AdminUser::class);
        $userStub->method('isValidUser')->willReturn(false);

        $controller = new AdminAuthController($userStub, new Validator(), $guard);
        $csrfMiddleware = new CsrfMiddleware();
        $routerRequest = new RouterRequest();

        for ($i = 0; $i < 3; $i++) {
            $_SESSION = [];
            $token = Csrf::token();
            $_POST = [
                Csrf::FIELD => $token,
                'email' => 'admin@roolith.com',
                'password' => 'wrong-pass',
            ];

            $response = $csrfMiddleware->process($routerRequest, static fn(): string|Response => $controller->verifyCredential());
            $this->assertInstanceOf(Response::class, $response);
            $this->assertSame(303, $response->status());
        }

        $_SESSION = [];
        $_POST = [
            Csrf::FIELD => Csrf::token(),
            'email' => 'admin@roolith.com',
            'password' => 'wrong-pass',
        ];

        $blockedResponse = $csrfMiddleware->process($routerRequest, static fn(): string|Response => $controller->verifyCredential());
        $this->assertInstanceOf(Response::class, $blockedResponse);
        $this->assertSame(429, $blockedResponse->status());
        $this->assertSame('900', $blockedResponse->header('Retry-After'));
    }

    /**
     * @return void
     */
    public function testLoginViewRendersWithoutDashboardQueriesAndSetsNoStoreHeaders(): void
    {
        $userStub = $this->createStub(AdminUser::class);
        $guard = new AdminLoginGuard($this->_createInMemoryStore());
        $controller = new AdminAuthController($userStub, new Validator(), $guard);

        $response = $controller->login();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(200, $response->status());
        $this->assertSame('no-store, no-cache, must-revalidate, private', $response->header('Cache-Control'));
        $this->assertSame('no-cache', $response->header('Pragma'));
        $this->assertStringContainsString('name="_csrf"', $response->body());
        $this->assertStringNotContainsString('Reset password', $response->body());
    }

    /**
     * @return void
     */
    public function testUpdatePasswordValidatesLengthMismatchNonStringAndRateLimits(): void
    {
        $store = $this->_createInMemoryStore();
        /** @var ArrayObject<int, array<string, mixed>> $logRecords */
        $logRecords = new ArrayObject();
        $spyLogger = new class($logRecords) extends AbstractLogger {
            /**
             * @var ArrayObject<int, array<string, mixed>>
             */
            private ArrayObject $_records;

            /**
             * @param ArrayObject<int, array<string, mixed>> $records
             */
            public function __construct(ArrayObject $records)
            {
                $this->_records = $records;
            }

            /**
             * @inheritDoc
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->_records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
        Log::setLogger($spyLogger);

        $guard = new AdminLoginGuard($store, $spyLogger, 3, 10, 900, 900, 30);
        $now = 1_700_000_000;
        AdminLoginGuard::setNowForTests($now);

        $currentHash = password_hash('CurrentPass123!', PASSWORD_DEFAULT);
        $updatedHashes = [];

        $userStub = $this->createStub(AdminUser::class);
        $controller = new AdminAuthController(
            $userStub,
            new Validator(),
            $guard,
            static fn(): object => (object) ['id' => 1, 'email' => 'admin@roolith.com', 'password' => $currentHash],
            static function (int|string $id, string $hash) use (&$updatedHashes): bool {
                $updatedHashes[] = $hash;
                return true;
            }
        );

        $_POST = [
            'current_password' => 'secret12345',
            'new_password' => ['array-attack'],
            're_new_password' => '1234567890',
        ];
        $arrayRes = $controller->updatePassword();
        $this->assertSame(303, $arrayRes->status());
        $this->assertSame('Invalid password input.', Storage::getTemp('change_pass_error'));

        $_POST = [
            'current_password' => 'secret12345',
            'new_password' => 'short9',
            're_new_password' => 'short9',
        ];
        $shortRes = $controller->updatePassword();
        $this->assertSame(303, $shortRes->status());
        $this->assertSame('Password must be at least 10 characters.', Storage::getTemp('change_pass_error'));

        $_POST = [
            'current_password' => 'secret12345',
            'new_password' => 'longenough123',
            're_new_password' => 'different123',
        ];
        $mismatchRes = $controller->updatePassword();
        $this->assertSame(303, $mismatchRes->status());
        $this->assertSame('New password does not match.', Storage::getTemp('change_pass_error'));

        for ($i = 0; $i < 3; $i++) {
            $_POST = [
                'current_password' => 'WrongCurrentPass!',
                'new_password' => 'NewValidPass123!',
                're_new_password' => 'NewValidPass123!',
            ];
            $wrongRes = $controller->updatePassword();
            $this->assertSame(303, $wrongRes->status());
            $this->assertSame('Current password does not match.', Storage::getTemp('change_pass_error'));
        }

        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_POST = [
            'current_password' => 'CurrentPass123!',
            'new_password' => 'NewValidPass123!',
            're_new_password' => 'NewValidPass123!',
        ];
        $lockedRes = $controller->updatePassword();
        $this->assertSame(429, $lockedRes->status());
        $this->assertSame('900', $lockedRes->header('Retry-After'));

        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        AdminLoginGuard::setNowForTests($now + 901);
        $oldCsrf = Csrf::token();
        $successRes = $controller->updatePassword();
        $this->assertSame(303, $successRes->status());
        $this->assertSame('Password has been changed.', Storage::getTemp('change_pass_msg'));
        $this->assertCount(1, $updatedHashes);
        $this->assertTrue(password_verify('NewValidPass123!', $updatedHashes[0]));
        $this->assertNotSame($oldCsrf, Csrf::token());
        $this->assertFalse($guard->isLocked('198.51.100.42', 'admin@roolith.com'));

        $messages = array_column($logRecords->getArrayCopy(), 'message');
        $this->assertContains('admin password changed', $messages);

        $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';
        $logoutRes = $controller->logout();
        $this->assertSame(303, $logoutRes->status());
        $this->assertContains('admin logout', array_column($logRecords->getArrayCopy(), 'message'));
    }

    /**
     * @return void
     */
    public function testStoreUiStatesEnforcesFourKeyAllowlist(): void
    {
        $controller = new AdminMiscController();

        $_POST = [
            'compact' => 'compact',
            'theme' => 'theme-dark',
            'hide_welcome_banner' => '1',
            'hide_steps_banner' => '0',
            'evil_cookie' => 'injected',
        ];

        $result = $controller->storeUiStates();
        $this->assertSame('success', $result['status']);
        $this->assertSame([
            'compact' => 'compact',
            'theme' => 'theme-dark',
            'hide_welcome_banner' => '1',
            'hide_steps_banner' => '0',
        ], $result['payload']);

        $_POST = [
            'foo' => 'bar',
            'theme' => 'theme-invalid',
        ];
        $rejected = $controller->storeUiStates();
        $this->assertSame('error', $rejected['status']);
    }

    /**
     * @return void
     */
    public function testCrudInputFilteringExcludesCsrfField(): void
    {
        $capturedPayloads = [];
        $fakeDb = $this->createStub(DatabaseInterface::class);
        $fakeDb->method('table')->willReturnSelf();
        $fakeDb->method('where')->willReturnSelf();
        $fakeDb->method('select')->willReturnSelf();
        $fakeDb->method('find')->willReturnCallback(
            static fn(mixed $id): object => (object) ['id' => (int) $id, 'name' => 'Existing']
        );
        $fakeDb->method('first')->willReturn(false);
        $insertStub = $this->createStub(InsertResponse::class);
        $insertStub->method('success')->willReturn(true);
        $updateStub = $this->createStub(UpdateResponse::class);
        $updateStub->method('success')->willReturn(true);

        $fakeDb->method('insert')->willReturnCallback(
            static function (mixed $array) use (&$capturedPayloads, $insertStub): InsertResponse {
                $capturedPayloads[] = ['op' => 'insert', 'data' => $array];
                return $insertStub;
            }
        );
        $fakeDb->method('update')->willReturnCallback(
            static function (mixed $array) use (&$capturedPayloads, $updateStub): UpdateResponse {
                $capturedPayloads[] = ['op' => 'update', 'data' => $array];
                return $updateStub;
            }
        );

        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');
        $dbProp->setValue(null, $fakeDb);

        try {
            $_POST = [
                Csrf::FIELD => 'csrf-token-value',
                'name' => 'News',
                'slug' => 'news',
                'body' => '<p>Hello</p>',
            ];
            (new AdminCategoryController())->update(1);

            $_POST = [
                Csrf::FIELD => 'csrf-token-value',
                'name' => 'Hero Settings',
                'settings' => ['name' => ['title'], 'type' => ['text']],
            ];
            (new AdminModuleSettingController())->store();
            (new AdminModuleSettingController())->update(1);

            $_POST = [
                Csrf::FIELD => 'csrf-token-value',
                'entity_type' => 'page',
                'field_type' => 'text',
                'label' => 'Subtitle',
                'instructions' => 'Enter subtitle',
                'field_key' => 'subtitle',
            ];
            (new AdminCustomFieldController())->store();
            (new AdminCustomFieldController())->update(1);

            $this->assertCount(5, $capturedPayloads);

            foreach ($capturedPayloads as $entry) {
                $this->assertIsArray($entry['data']);
                $this->assertArrayNotHasKey(Csrf::FIELD, $entry['data']);
            }
        } finally {
            DatabaseFactory::resetForTests();
        }

        $_POST = [
            Csrf::FIELD => 'csrf-token-value',
            'title' => 'Hero',
            'status' => 'published',
            'group_name' => 'home',
            'custom_value' => 'abc',
        ];
        $moduleOtherFields = Util::except(Request::all(), ['title', 'status', 'group_name', Csrf::FIELD]);
        $this->assertArrayNotHasKey(Csrf::FIELD, $moduleOtherFields);
        $this->assertArrayHasKey('custom_value', $moduleOtherFields);
    }

    /**
     * @return void
     */
    public function testAdminUserTimingSafeValidationAndSessionLifecycle(): void
    {
        $validHash = password_hash('ValidAdminPass123!', PASSWORD_DEFAULT);
        $returnUser = false;

        $fakeDb = $this->createStub(DatabaseInterface::class);
        $fakeDb->method('table')->willReturnSelf();
        $fakeDb->method('where')->willReturnCallback(
            static function (mixed $column, mixed $value) use (&$returnUser, $fakeDb): DatabaseInterface {
                $returnUser = ($value === 'admin@roolith.com');
                return $fakeDb;
            }
        );
        $fakeDb->method('first')->willReturnCallback(
            static function () use (&$returnUser, $validHash): object|bool {
                return $returnUser
                    ? (object) ['id' => 1, 'email' => 'admin@roolith.com', 'password' => $validHash]
                    : false;
            }
        );
        $updateStub = $this->createStub(UpdateResponse::class);
        $updateStub->method('success')->willReturn(true);
        $fakeDb->method('update')->willReturn($updateStub);

        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');
        $dbProp->setValue(null, $fakeDb);

        try {
            $userModel = new AdminUser();
            $this->assertFalse($userModel->isValidUser('missing@roolith.com', 'anything'));
            $this->assertFalse($userModel->isValidUser('admin@roolith.com', 'wrong-password'));
            $this->assertTrue($userModel->isValidUser('admin@roolith.com', 'ValidAdminPass123!'));

            $initialCsrf = Csrf::token();
            $userModel->startSession('admin@roolith.com');
            $afterLoginCsrf = Csrf::token();
            $this->assertNotSame($initialCsrf, $afterLoginCsrf);

            $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';
            $_SESSION[AdminUser::LAST_ACTIVITY_SESSION_KEY] = time();
            $this->assertTrue($userModel->destroySession());
            $this->assertFalse(Storage::hasSession(APP_ADMIN_SESSION_KEY));
            $this->assertFalse(Storage::hasSession(AdminUser::LAST_ACTIVITY_SESSION_KEY));
            $this->assertNotSame($afterLoginCsrf, Csrf::token());
        } finally {
            DatabaseFactory::resetForTests();
        }
    }

    /**
     * @return void
     */
    public function testAdminSecurityControllerFiltersStatusAndEscapesOutput(): void
    {
        /** @var ArrayObject<int, array<int, mixed>> $capturedWhereCalls */
        $capturedWhereCalls = new ArrayObject();
        $paginator = $this->createStub(PaginatorInterface::class);
        $paginator->method('getDetails')->willReturn((object) [
            'data' => [
                (object) [
                    'status' => 'failed',
                    'email' => '<script>alert(1)</script>@roolith.com',
                    'ip_address' => '203.0.113.5',
                    'reason' => 'invalid_credentials',
                    'user_agent' => '<b>BadAgent</b>',
                    'created_at' => '2026-12-18 04:00:00',
                ],
            ],
            'total' => 1,
            'perPage' => 20,
            'currentPage' => 1,
            'lastPage' => 1,
        ]);
        $paginator->method('pageNumbers')->willReturn([1]);

        $fakeDb = $this->createStub(DatabaseInterface::class);
        $fakeDb->method('query')->willReturnSelf();
        $fakeDb->method('first')->willReturn((object) [
            'id' => 1,
            'name' => 'Admin',
            'role' => 'Administrator',
            'value' => 'false',
            'total' => 1,
            'page_count' => 0,
            'category_count' => 0,
            'module_count' => 0,
            'module_settings_count' => 0,
            'unread_message_count' => 0,
            'custom_field_count' => 0,
            'recent_failed_login_count' => 1,
        ]);
        $fakeDb->method('table')->willReturnSelf();
        $fakeDb->method('where')->willReturnCallback(
            static function (mixed ...$args) use ($capturedWhereCalls, $fakeDb): DatabaseInterface {
                $capturedWhereCalls[] = array_values($args);
                return $fakeDb;
            }
        );
        $fakeDb->method('orderBy')->willReturnSelf();
        $fakeDb->method('pluck')->willReturn([(object) ['id' => 1]]);
        $fakeDb->method('paginate')->willReturn($paginator);

        $dbRef = new ReflectionClass(DatabaseFactory::class);
        $dbProp = $dbRef->getProperty('db');
        $dbProp->setValue(null, $fakeDb);

        $getBackup = $_GET;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/admin/security/login-attempts';
        $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';
        require APP_ROOT . '/app/Http/cms-routes.php';

        try {
            $controller = new AdminSecurityController();
            $_GET['status'] = 'failed';
            $html = (string) $controller->loginAttempts();

            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;@roolith.com', $html);
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
            $this->assertStringContainsString('&lt;b&gt;BadAgent&lt;/b&gt;', $html);
            $statusFilters = array_values(array_filter(
                $capturedWhereCalls->getArrayCopy(),
                static fn (array $call): bool => ($call[0] ?? null) === 'status'
            ));
            $this->assertNotEmpty($statusFilters);
            $this->assertSame('failed', $statusFilters[0][1] ?? null);

            $capturedWhereCalls->exchangeArray([]);
            $_GET['status'] = 'malicious_status';
            $controller->loginAttempts();
            $fallbackStatusFilters = array_values(array_filter(
                $capturedWhereCalls->getArrayCopy(),
                static fn (array $call): bool => ($call[0] ?? null) === 'status'
            ));
            $this->assertSame([], $fallbackStatusFilters);
        } finally {
            $_GET = $getBackup;
            DatabaseFactory::resetForTests();
        }
    }

    /**
     * @return void
     */
    public function testAdminRoutesHaveAuthAndCsrfMiddlewareAndPostLogout(): void
    {
        RouterFactory::reset();
        $router = RouterFactory::getInstance();

        require APP_ROOT . '/app/Http/cms-routes.php';

        /** @var array<int, array<string, mixed>> $routes */
        $routes = $router->getRouteList();

        $foundLoginPost = false;
        $foundLogoutPost = false;
        $foundSecurityRoute = false;

        foreach ($routes as $route) {
            $url = (string) ($route['path'] ?? '');
            $method = strtoupper((string) ($route['method'] ?? ''));
            $middlewares = (array) ($route['middleware'] ?? []);

            if ($url === '/admin/login' && $method === 'POST') {
                $foundLoginPost = true;
                $this->assertContains(CsrfMiddleware::class, $middlewares);
            }

            if ($url === '/admin/logout') {
                $this->assertSame('POST', $method);
                $foundLogoutPost = true;
            }

            if ($url === '/admin/security/login-attempts' && $method === 'GET') {
                $foundSecurityRoute = true;
            }

            if (str_starts_with($url, '/admin/') && $url !== '/admin/login') {
                $this->assertContains(AdminAuthMiddleware::class, $middlewares, "Missing AdminAuthMiddleware on {$method} {$url}");
                $this->assertContains(CsrfMiddleware::class, $middlewares, "Missing CsrfMiddleware on {$method} {$url}");
            }
        }

        $this->assertTrue($foundLoginPost);
        $this->assertTrue($foundLogoutPost);
        $this->assertTrue($foundSecurityRoute);
    }

    /**
     * @return void
     */
    public function testConfigValidatorRejectsNonPositiveAdminSecurityEnvValues(): void
    {
        $ref = new ReflectionClass(Config::class);
        $configProp = $ref->getProperty('configArray');
        $originalConfig = $configProp->getValue();
        $configProp->setValue(null, [
            'baseUrl' => 'http://localhost:8080/',
            'database' => null,
            'version' => '1.0.0',
            'forceNonWww' => true,
        ]);

        $original = Env::get('ADMIN_LOGIN_MAX_ATTEMPTS');
        $_ENV['ADMIN_LOGIN_MAX_ATTEMPTS'] = '0';
        putenv('ADMIN_LOGIN_MAX_ATTEMPTS=0');

        try {
            $this->expectException(CoreException::class);
            ConfigValidator::validate();
        } finally {
            $configProp->setValue(null, $originalConfig);

            if ($original === null) {
                unset($_ENV['ADMIN_LOGIN_MAX_ATTEMPTS']);
                putenv('ADMIN_LOGIN_MAX_ATTEMPTS');
            } else {
                $_ENV['ADMIN_LOGIN_MAX_ATTEMPTS'] = $original;
                putenv("ADMIN_LOGIN_MAX_ATTEMPTS={$original}");
            }
        }
    }

    /**
     * Create an in-memory attempt store double.
     *
     * @return AdminLoginAttemptStoreInterface
     */
    private function _createInMemoryStore(): AdminLoginAttemptStoreInterface
    {
        return new class implements AdminLoginAttemptStoreInterface {
            /**
             * @var array<int, array<string, mixed>>
             */
            public array $rows = [];
            private int $_nextId = 1;

            /**
             * @inheritDoc
             */
            public function record(
                string $email,
                string $ipAddress,
                ?string $userAgent,
                string $status,
                ?string $reason = null,
                ?string $createdAt = null
            ): bool {
                $this->rows[] = [
                    'id' => $this->_nextId++,
                    'email' => $email,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent,
                    'status' => $status,
                    'reason' => $reason,
                    'created_at' => $createdAt ?? date('Y-m-d H:i:s'),
                ];

                return true;
            }

            /**
             * @inheritDoc
             */
            public function getFailureWindowStatsByIp(string $ipAddress, string $lookbackSince, int $windowSeconds): array
            {
                return $this->_statsFor('ip_address', $ipAddress, $lookbackSince, $windowSeconds);
            }

            /**
             * @inheritDoc
             */
            public function getFailureWindowStatsByEmail(string $email, string $lookbackSince, int $windowSeconds): array
            {
                return $this->_statsFor('email', $email, $lookbackSince, $windowSeconds);
            }

            /**
             * @inheritDoc
             */
            public function pruneOlderThan(string $cutoffDateTime): int
            {
                return 0;
            }

            /**
             * Compute window stats for a given column.
             *
             * @param string $column
             * @param string $value
             * @param string $lookbackSince
             * @param int $windowSeconds
             * @return array{count: int, latest_at: string|null}
             */
            private function _statsFor(string $column, string $value, string $lookbackSince, int $windowSeconds): array
            {
                $lastSuccessId = 0;

                foreach ($this->rows as $row) {
                    if ($row[$column] === $value && $row['status'] === 'success' && $row['created_at'] >= $lookbackSince) {
                        $lastSuccessId = max($lastSuccessId, (int) $row['id']);
                    }
                }

                $latestAt = null;

                foreach ($this->rows as $row) {
                    if (
                        $row[$column] === $value
                        && $row['status'] === 'failed'
                        && $row['created_at'] >= $lookbackSince
                        && (int) $row['id'] > $lastSuccessId
                    ) {
                        $latestAt = (string) $row['created_at'];
                    }
                }

                if ($latestAt === null) {
                    return [
                        'count' => 0,
                        'latest_at' => null,
                    ];
                }

                $latestTs = strtotime($latestAt);

                if ($latestTs === false) {
                    return [
                        'count' => 0,
                        'latest_at' => null,
                    ];
                }

                $windowStart = date('Y-m-d H:i:s', $latestTs - $windowSeconds);
                $count = 0;

                foreach ($this->rows as $row) {
                    if (
                        $row[$column] === $value
                        && $row['status'] === 'failed'
                        && $row['created_at'] >= $windowStart
                        && $row['created_at'] <= $latestAt
                        && (int) $row['id'] > $lastSuccessId
                    ) {
                        $count++;
                    }
                }

                return [
                    'count' => $count,
                    'latest_at' => $latestAt,
                ];
            }
        };
    }
}
