<?php
namespace Tests;

use App\Controllers\Admin\AdminLogController;
use App\Core\Csrf;
use App\Core\DatabaseFactory;
use App\Core\Log;
use App\Core\Response;
use App\Core\RouterFactory;
use App\Core\RouterResponse;
use App\Core\Storage;
use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Utils\Admin\LogViewer;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use ReflectionClass;
use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Response as VendorResponse;
use Roolith\Store\Interfaces\DatabaseInterface;
use Stringable;

/**
 * Unit and integration tests for LogViewer, Response::streamFile(),
 * AdminLogController, and admin log route security boundaries.
 */
class AdminLogViewerTest extends TestCase
{
    private string $_tempDir = '';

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

        $this->_tempDir = sys_get_temp_dir() . '/roolith-log-viewer-test-' . bin2hex(random_bytes(6));
        mkdir($this->_tempDir, 0775, true);
    }

    /**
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

        Log::setLogger(new NullLogger());
        RouterFactory::reset();
        $this->_removeDirectory($this->_tempDir);
    }

    /**
     * Verify listFiles() returns only valid .log files sorted by mtime descending.
     *
     * @return void
     */
    public function testListFilesFiltersAndSortsNewestFirst(): void
    {
        $oldFile = $this->_tempDir . '/old.log';
        $newFile = $this->_tempDir . '/app.log';
        $dotFile = $this->_tempDir . '/.hidden.log';
        $txtFile = $this->_tempDir . '/notes.txt';
        $subDir = $this->_tempDir . '/nested.log';

        file_put_contents($oldFile, "old\n");
        file_put_contents($newFile, "new\n");
        file_put_contents($dotFile, "dot\n");
        file_put_contents($txtFile, "txt\n");
        mkdir($subDir, 0775, true);

        touch($oldFile, time() - 3600);
        touch($newFile, time());

        $viewer = new LogViewer($this->_tempDir, 'app.log');
        $files = $viewer->listFiles();

        $this->assertCount(2, $files);
        $this->assertSame('app.log', $files[0]['name']);
        $this->assertSame('old.log', $files[1]['name']);
        $this->assertSame('4 B', $files[0]['formattedSize']);
    }

    /**
     * Verify parseLine() handles context, empty context, and malformed raw lines.
     *
     * @return void
     */
    public function testParseLineHandlesStructuredAndRawLines(): void
    {
        $viewer = new LogViewer($this->_tempDir, 'app.log');

        $withContext = $viewer->parseLine('[2026-12-18 07:28:22] [trace-123] [ERROR] DB failed {"code":500,"nested":{"ok":false}}');
        $this->assertFalse($withContext['isRaw']);
        $this->assertSame('2026-12-18 07:28:22', $withContext['timestamp']);
        $this->assertSame('trace-123', $withContext['traceId']);
        $this->assertSame('ERROR', $withContext['level']);
        $this->assertSame('DB failed', $withContext['message']);
        $this->assertSame(['code' => 500, 'nested' => ['ok' => false]], $withContext['context']);
        $this->assertNotNull($withContext['contextPretty']);

        $withoutContext = $viewer->parseLine('[2026-12-18 07:28:22] [trace-fail] [INFO] should not throw ');
        $this->assertFalse($withoutContext['isRaw']);
        $this->assertSame('INFO', $withoutContext['level']);
        $this->assertSame('should not throw', $withoutContext['message']);
        $this->assertNull($withoutContext['context']);

        $rawLine = $viewer->parseLine('PHP Warning: Undefined array key 0');
        $this->assertTrue($rawLine['isRaw']);
        $this->assertSame('RAW', $rawLine['level']);
        $this->assertSame('PHP Warning: Undefined array key 0', $rawLine['message']);
    }

    /**
     * Verify readEntries() returns entries newest-first and queryEntries() filters and paginates.
     *
     * @return void
     */
    public function testQueryEntriesReturnsNewestFirstFiltersAndPaginates(): void
    {
        $logPath = $this->_tempDir . '/app.log';
        $lines = [];

        for ($i = 1; $i <= 30; $i++) {
            $level = $i % 2 === 0 ? 'ERROR' : 'INFO';
            $trace = $i <= 3 ? 'trace-alpha' : 'trace-' . $i;
            $lines[] = sprintf('[2026-12-18 07:00:%02d] [%s] [%s] Event number %d {"seq":%d}', $i, $trace, $level, $i, $i);
        }

        file_put_contents($logPath, implode("\n", $lines) . "\n");

        $viewer = new LogViewer($this->_tempDir, 'app.log');
        $recent = $viewer->readEntries('app.log', 2);

        $this->assertCount(2, $recent);
        $this->assertSame('Event number 30', $recent[0]['message']);
        $this->assertSame('Event number 29', $recent[1]['message']);

        $errorFiltered = $viewer->queryEntries('app.log', ['level' => 'error'], 1, 25, '/admin/logs?file=app.log&level=ERROR');
        $this->assertSame(15, $errorFiltered['total']);
        $this->assertCount(15, $errorFiltered['entries']);
        $this->assertSame('ERROR', $errorFiltered['entries'][0]['level']);

        $traceFiltered = $viewer->queryEntries('app.log', ['trace' => 'trace-alpha'], 1, 25, '/admin/logs');
        $this->assertSame(3, $traceFiltered['total']);

        $searchFiltered = $viewer->queryEntries('app.log', ['q' => 'event number 14'], 1, 25, '/admin/logs');
        $this->assertSame(1, $searchFiltered['total']);
        $this->assertSame('Event number 14', $searchFiltered['entries'][0]['message']);

        $paged = $viewer->queryEntries('app.log', [], 2, 25, '/admin/logs?file=app.log');
        $this->assertSame(30, $paged['total']);
        $this->assertSame(2, $paged['pagination']->currentPage);
        $this->assertSame(2, $paged['pagination']->lastPage);
        $this->assertCount(5, $paged['entries']);
        $this->assertSame([1, 2], $paged['pageNumbers']);
    }

    /**
     * Verify byte scan cap sets isTruncated = true on oversized files.
     *
     * @return void
     */
    public function testQueryEntriesEnforcesByteScanCap(): void
    {
        $logPath = $this->_tempDir . '/large.log';
        $content = '';

        for ($i = 1; $i <= 50; $i++) {
            $content .= "[2026-12-18 07:00:00] [t{$i}] [INFO] " . str_repeat('x', 80) . " {$i} \n";
        }

        file_put_contents($logPath, $content);

        $viewer = new LogViewer($this->_tempDir, 'large.log');
        $result = $viewer->queryEntries('large.log', [], 1, 25, '/admin/logs', 512);

        $this->assertTrue($result['isTruncated']);
        $this->assertGreaterThan(0, $result['total']);
        $this->assertLessThan(50, $result['total']);
    }

    /**
     * Verify path traversal and symlink escapes are rejected.
     *
     * @return void
     */
    public function testResolveSafeFilePathRejectsTraversalAndSymlinks(): void
    {
        $outsideFile = sys_get_temp_dir() . '/roolith-outside-' . bin2hex(random_bytes(4)) . '.log';
        file_put_contents($outsideFile, "secret\n");

        $symlinkPath = $this->_tempDir . '/escape.log';
        set_error_handler(static function (): bool {
            return true;
        });

        try {
            $symlinkCreated = symlink($outsideFile, $symlinkPath);
        } finally {
            restore_error_handler();
        }

        $subDir = $this->_tempDir . '/sub';
        mkdir($subDir, 0775, true);
        file_put_contents($subDir . '/nested.log', "nested\n");
        file_put_contents($this->_tempDir . '/valid.log', "ok\n");

        $viewer = new LogViewer($this->_tempDir, 'valid.log');

        try {
            $this->assertNotNull($viewer->resolveSafeFilePath('valid.log'));
            $this->assertNull($viewer->resolveSafeFilePath('../.env'));
            $this->assertNull($viewer->resolveSafeFilePath('../../etc/passwd'));
            $this->assertNull($viewer->resolveSafeFilePath('sub/nested.log'));
            $this->assertNull($viewer->resolveSafeFilePath('sub\\nested.log'));
            $this->assertNull($viewer->resolveSafeFilePath("valid.log\0.txt"));
            $this->assertNull($viewer->resolveSafeFilePath('.hidden.log'));

            if ($symlinkCreated) {
                $this->assertNull($viewer->resolveSafeFilePath('escape.log'));
            }
        } finally {
            if (file_exists($outsideFile)) {
                unlink($outsideFile);
            }
        }
    }

    /**
     * Verify clearFile() truncates valid files and refuses invalid paths.
     *
     * @return void
     */
    public function testClearFileTruncatesValidFileAndRejectsInvalidPaths(): void
    {
        $logPath = $this->_tempDir . '/app.log';
        file_put_contents($logPath, "[2026-12-18 07:00:00] [t1] [INFO] line 1 \n");

        $viewer = new LogViewer($this->_tempDir, 'app.log');

        $this->assertFalse($viewer->clearFile('../app.log'));
        $this->assertTrue($viewer->clearFile('app.log'));
        $this->assertFileExists($logPath);
        $this->assertSame(0, filesize($logPath));
    }

    /**
     * Verify missing directories and empty files do not throw.
     *
     * @return void
     */
    public function testHandlesMissingDirectoryAndEmptyFilesGracefully(): void
    {
        $missingViewer = new LogViewer($this->_tempDir . '/does-not-exist', 'app.log');
        $this->assertSame([], $missingViewer->listFiles());
        $this->assertSame([], $missingViewer->readEntries('app.log'));

        $emptyPath = $this->_tempDir . '/empty.log';
        file_put_contents($emptyPath, '');

        $viewer = new LogViewer($this->_tempDir, 'empty.log');
        $result = $viewer->queryEntries('empty.log');

        $this->assertSame([], $result['entries']);
        $this->assertSame(0, $result['total']);
        $this->assertFalse($result['isTruncated']);
    }

    /**
     * Verify Response::streamFile() and RouterResponse::body() stream file contents cleanly.
     *
     * @return void
     */
    public function testResponseStreamFileAndRouterResponseStreamContents(): void
    {
        $logPath = $this->_tempDir . '/stream.log';
        $payload = str_repeat("[2026-12-18 07:00:00] [t1] [INFO] stream line\n", 200);
        file_put_contents($logPath, $payload);

        $response = Response::streamFile($logPath, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="stream.log"',
        ]);

        $this->assertSame($logPath, $response->streamFilePath());
        $this->assertSame(200, $response->status());
        $this->assertSame('text/plain; charset=UTF-8', $response->header('content-type'));

        $routerResponse = new RouterResponse();
        ob_start();
        $routerResponse->body($response);
        $streamed = (string) ob_get_clean();

        $this->assertSame($payload, $streamed);
    }

    /**
     * Verify AdminLogController::download() returns 404 for invalid files and streams valid files.
     *
     * @return void
     */
    public function testControllerDownloadValidationAndStreaming(): void
    {
        $logPath = $this->_tempDir . '/app.log';
        file_put_contents($logPath, "hello log\n");

        $viewer = new LogViewer($this->_tempDir, 'app.log');
        $controller = new AdminLogController($viewer);

        $_GET['file'] = '../.env';
        $notFound = $controller->download();
        $this->assertSame(404, $notFound->status());

        $_GET['file'] = 'app.log';
        $ok = $controller->download();
        $this->assertSame(200, $ok->status());
        $this->assertSame(realpath($logPath), $ok->streamFilePath());
        $this->assertSame('text/plain; charset=UTF-8', $ok->header('Content-Type'));
        $this->assertSame('attachment; filename="app.log"', $ok->header('Content-Disposition'));
        $this->assertSame('nosniff', $ok->header('X-Content-Type-Options'));
        $this->assertSame('10', $ok->header('Content-Length'));
    }

    /**
     * Verify AdminLogController::clear() truncates the file, logs an audit entry, and redirects.
     *
     * @return void
     */
    public function testControllerClearTruncatesLogsAuditAndRedirects(): void
    {
        $logPath = $this->_tempDir . '/other.log';
        file_put_contents($logPath, "entry to clear\n");

        $spyLogger = new class extends AbstractLogger {
            /**
             * @var array<int, array{level: string, message: string, context: array<mixed>}>
             */
            public array $records = [];

            /**
             * @param mixed $level
             * @param string|Stringable $message
             * @param array<mixed> $context
             * @return void
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => (string) $level,
                    'message' => (string) $message,
                    'context' => $context,
                ];
            }
        };
        Log::setLogger($spyLogger);

        $router = RouterFactory::getInstance();
        $router->get('/admin/logs', AdminLogController::class . '@index')->name('admin.logs.index');

        $_POST['file'] = 'other.log';
        $viewer = new LogViewer($this->_tempDir, 'app.log');
        $controller = new AdminLogController($viewer);

        $response = $controller->clear();

        $this->assertSame(303, $response->status());
        $this->assertSame(0, filesize($logPath));
        $this->assertCount(1, $spyLogger->records);
        $this->assertSame('warning', $spyLogger->records[0]['level']);
        $this->assertSame('admin cleared log file', $spyLogger->records[0]['message']);
        $this->assertSame('other.log', $spyLogger->records[0]['context']['file']);
    }

    /**
     * Verify unauthenticated requests to admin log routes redirect to admin.auth.login,
     * POST /admin/logs/clear without CSRF returns 403, and cms-routes.php wires all three
     * log routes with [AdminAuthMiddleware::class, CsrfMiddleware::class].
     *
     * @return void
     */
    public function testAdminLogRoutesEnforceAuthAndCsrfMiddleware(): void
    {
        RouterFactory::reset();
        $router = RouterFactory::getInstance();
        require APP_ROOT . '/app/Http/cms-routes.php';

        /** @var array<int, array<string, mixed>> $routes */
        $routes = $router->getRouteList();
        $matched = [];

        foreach ($routes as $route) {
            $name = (string) ($route['name'] ?? '');

            if (in_array($name, ['admin.logs.index', 'admin.logs.download', 'admin.logs.clear'], true)) {
                $matched[$name] = $route;
            }
        }

        $this->assertArrayHasKey('admin.logs.index', $matched);
        $this->assertArrayHasKey('admin.logs.download', $matched);
        $this->assertArrayHasKey('admin.logs.clear', $matched);

        $this->assertSame('GET', strtoupper((string) ($matched['admin.logs.index']['method'] ?? '')));
        $this->assertSame(AdminLogController::class . '@index', $matched['admin.logs.index']['execute'] ?? '');
        $this->assertSame([AdminAuthMiddleware::class, CsrfMiddleware::class], $matched['admin.logs.index']['middleware'] ?? []);

        $this->assertSame('GET', strtoupper((string) ($matched['admin.logs.download']['method'] ?? '')));
        $this->assertSame(AdminLogController::class . '@download', $matched['admin.logs.download']['execute'] ?? '');
        $this->assertSame([AdminAuthMiddleware::class, CsrfMiddleware::class], $matched['admin.logs.download']['middleware'] ?? []);

        $this->assertSame('POST', strtoupper((string) ($matched['admin.logs.clear']['method'] ?? '')));
        $this->assertSame(AdminLogController::class . '@clear', $matched['admin.logs.clear']['execute'] ?? '');
        $this->assertSame([AdminAuthMiddleware::class, CsrfMiddleware::class], $matched['admin.logs.clear']['middleware'] ?? []);

        $authMiddleware = new AdminAuthMiddleware();
        $next = static fn (): Response => Response::text('allowed', 200);

        foreach (['/admin/logs', '/admin/logs/download', '/admin/logs/clear'] as $uri) {
            $_SERVER['REQUEST_METHOD'] = $uri === '/admin/logs/clear' ? 'POST' : 'GET';
            $_SERVER['REQUEST_URI'] = $uri;

            $result = $authMiddleware->process(new RouterRequest(), $next);
            $this->assertInstanceOf(VendorResponse::class, $result);
            $this->assertSame(303, $result->getStatusCode());
            $this->assertStringContainsString('/admin/login', (string) $result->getHeader('Location'));
        }

        Storage::setSession(APP_ADMIN_SESSION_KEY, 'admin@roolith.com');
        Csrf::token();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/admin/logs/clear';
        $_POST = [];

        $csrfMiddleware = new CsrfMiddleware();
        $csrfResult = $csrfMiddleware->process(new RouterRequest(), $next);
        $this->assertInstanceOf(VendorResponse::class, $csrfResult);
        $this->assertSame(403, $csrfResult->getStatusCode());
    }

    /**
     * Verify rendering admin-log.php escapes XSS payloads and truncates huge context payloads.
     *
     * @return void
     */
    public function testIndexViewEscapesXssAndCapsOversizedContext(): void
    {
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

        $hugePayload = str_repeat('A', LogViewer::MAX_LINE_DISPLAY_LENGTH + 500);
        $logPath = $this->_tempDir . '/app.log';
        file_put_contents(
            $logPath,
            "[2026-12-18 07:00:00] [<script>alert(1)</script>] [ERROR] GET /<script>alert(2)</script> "
            . json_encode(['xss' => '<script>alert(3)</script>', 'blob' => $hugePayload], JSON_UNESCAPED_SLASHES)
            . "\n"
        );

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/admin/logs';
        $_SESSION[APP_ADMIN_SESSION_KEY] = 'admin@roolith.com';
        require APP_ROOT . '/app/Http/cms-routes.php';

        $controller = new AdminLogController(new LogViewer($this->_tempDir, 'app.log'));
        $html = $controller->index();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<script>alert(2)</script>', $html);
        $this->assertStringNotContainsString('<script>alert(3)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(2)&lt;/script&gt;', $html);
        $this->assertStringContainsString('truncated; download full log to inspect', $html);
    }

    /**
     * Verify AdminLogController::clear() rejects traversal filenames without touching disk or logging audit.
     *
     * @return void
     */
    public function testControllerClearRejectsInvalidFilenameWithoutAuditOrDiskChange(): void
    {
        $logPath = $this->_tempDir . '/app.log';
        file_put_contents($logPath, "keep this\n");

        $spyLogger = new class extends AbstractLogger {
            /**
             * @var array<int, array{level: string, message: string}>
             */
            public array $records = [];

            /**
             * @param mixed $level
             * @param string|Stringable $message
             * @param array<mixed> $context
             * @return void
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'message' => (string) $message];
            }
        };
        Log::setLogger($spyLogger);

        $router = RouterFactory::getInstance();
        $router->get('/admin/logs', AdminLogController::class . '@index')->name('admin.logs.index');

        $_POST['file'] = '../app.log';
        $controller = new AdminLogController(new LogViewer($this->_tempDir, 'app.log'));
        $response = $controller->clear();

        $this->assertSame(303, $response->status());
        $this->assertSame("keep this\n", file_get_contents($logPath));
        $this->assertSame([], $spyLogger->records);
        $this->assertSame('Invalid or unavailable log file.', Storage::getTemp('_admin_log_error'));
    }

    /**
     * Verify custom non-.log default filename and download filename sanitization.
     *
     * @return void
     */
    public function testCustomNonLogDefaultFileAndSanitizeDownloadFilename(): void
    {
        file_put_contents($this->_tempDir . '/custom.txt', "[2026-12-18 07:00:00] [t1] [INFO] custom \n");
        file_put_contents($this->_tempDir . '/other.txt', "ignored\n");

        $viewer = new LogViewer($this->_tempDir, 'custom.txt');
        $files = $viewer->listFiles();

        $this->assertCount(1, $files);
        $this->assertSame('custom.txt', $files[0]['name']);
        $this->assertNotNull($viewer->resolveSafeFilePath('custom.txt'));
        $this->assertNull($viewer->resolveSafeFilePath('other.txt'));

        $this->assertSame('my_log_1.log', LogViewer::sanitizeDownloadFilename('my"log;1.log'));
        $this->assertSame('app.log', LogViewer::sanitizeDownloadFilename('.hidden'));
        $this->assertSame('a_b_c.log', LogViewer::sanitizeDownloadFilename("a/b\x00c.log"));
    }

    /**
     * Verify Response::withBody(), Response::send(), and RouterResponse::renderBody() stream invariants.
     *
     * @return void
     */
    public function testResponseStreamInvariants(): void
    {
        $logPath = $this->_tempDir . '/send.log';
        file_put_contents($logPath, "streamed-via-send\n");

        $streamed = Response::streamFile($logPath, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $replaced = $streamed->withBody('replaced-body');

        $this->assertNull($replaced->streamFilePath());
        $this->assertSame('replaced-body', $replaced->body());

        $routerResponse = new RouterResponse();
        $this->assertSame('', $routerResponse->renderBody($streamed));

        ob_start();
        $streamed->send();
        $sentOutput = (string) ob_get_clean();
        $this->assertSame("streamed-via-send\n", $sentOutput);
    }

    /**
     * Verify invalid UTF-8 bytes are scrubbed in parseLine() and truncateUtf8() respects character boundaries.
     *
     * @return void
     */
    public function testUtf8ScrubbingAndMultibyteTruncation(): void
    {
        $viewer = new LogViewer($this->_tempDir, 'app.log');
        $parsed = $viewer->parseLine("[2026-12-18 07:00:00] [t1] [ERROR] Café \xFF\xFE failure ");

        $escaped = escape($parsed['message']);
        $this->assertNotSame('', $escaped);
        $this->assertStringContainsString('Caf', $escaped);
        $this->assertStringContainsString('failure', $escaped);

        $truncated = LogViewer::truncateUtf8('éééé', 5);
        $this->assertSame('éé', $truncated);
    }

    /**
     * Recursively delete a temporary directory.
     *
     * @param string $dir Directory path.
     * @return void
     */
    private function _removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);

        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;

            if (is_dir($path) && !is_link($path)) {
                $this->_removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
