<?php
namespace Tests;

use App\Controllers\Admin\AdminMessageController;
use App\Core\DatabaseFactory;
use App\Core\Exceptions\Exception;
use App\Core\Request;
use App\Core\RouterFactory;
use ErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Roolith\Store\Interfaces\DatabaseInterface;
use Roolith\Store\Responses\InsertResponse;

/**
 * Covers AdminMessageController field decoding, view rendering, and sendMessage normalization.
 */
class AdminMessageTest extends TestCase
{
    /**
     * Back up POST around each test.
     *
     * @var array<string, mixed>
     */
    private array $postBackup = [];

    /**
     * Back up GET around each test.
     *
     * @var array<string, mixed>
     */
    private array $getBackup = [];

    /**
     * Back up REQUEST_METHOD around each test.
     *
     * @var mixed
     */
    private mixed $requestMethodBackup = null;

    /**
     * Snapshot superglobals and reset shared request, router, and database state before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->postBackup = $_POST;
        $this->getBackup = $_GET;
        $this->requestMethodBackup = $_SERVER['REQUEST_METHOD'] ?? null;
        $_POST = [];
        $_GET = [];

        Request::resetForTests();
        RouterFactory::resetForTests();
        DatabaseFactory::resetForTests();
    }

    /**
     * Restore superglobals and reset shared request, router, and database state after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_POST = $this->postBackup;
        $_GET = $this->getBackup;

        if ($this->requestMethodBackup === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->requestMethodBackup;
        }

        Request::resetForTests();
        RouterFactory::resetForTests();
        DatabaseFactory::resetForTests();
    }

    /**
     * Controller show() must handle null fields without E_DEPRECATED and pass an empty array to the view.
     *
     * @return void
     */
    public function testControllerShowHandlesNullFieldsWithoutDeprecation(): void
    {
        $this->_stubDatabaseForFind('4', $this->_makeMessageRecord(4, null));
        $controller = $this->_createCapturingController();

        $this->_runWithStrictErrors(static fn (): bool|string => $controller->show('4'));

        $this->assertSame('admin/message/admin-message-show', $controller->capturedView);
        $this->assertSame([], $controller->capturedData['message']->fields);
    }

    /**
     * Controller show() must normalize empty, whitespace, malformed JSON, and JSON scalar strings to an empty array.
     *
     * @param mixed $rawFields Raw stored fields value.
     * @param array<int|string, mixed> $expected Expected decoded fields array.
     * @return void
     */
    #[DataProvider('showFieldsProvider')]
    public function testControllerShowNormalizesFields(mixed $rawFields, array $expected): void
    {
        $this->_stubDatabaseForFind('1', $this->_makeMessageRecord(1, $rawFields));
        $controller = $this->_createCapturingController();

        $controller->show('1');

        $this->assertSame('admin/message/admin-message-show', $controller->capturedView);
        $this->assertSame($expected, $controller->capturedData['message']->fields);
    }

    /**
     * Provide stored fields variants for controller show() decoding tests.
     *
     * @return array<string, array{0: mixed, 1: array<int|string, mixed>}>
     */
    public static function showFieldsProvider(): array
    {
        return [
            'empty string' => ['', []],
            'whitespace string' => ['   ', []],
            'valid json object' => ['{"a":"111","b":"2222"}', ['a' => '111', 'b' => '2222']],
            'malformed json' => ['{invalid', []],
            'json string scalar' => ['"text"', []],
            'json number scalar' => ['123', []],
            'json bool scalar' => ['true', []],
            'json null scalar' => ['null', []],
            'already decoded array' => [['company' => 'Acme', 'nested' => ['a' => 1]], ['company' => 'Acme', 'nested' => ['a' => 1]]],
        ];
    }

    /**
     * Controller show() must throw Exception when the requested message is not found.
     *
     * @return void
     */
    public function testControllerShowThrowsExceptionWhenMessageNotFound(): void
    {
        $this->_stubDatabaseForFind('9999', false);
        $controller = $this->_createCapturingController();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Message 9999 not found');

        $controller->show('9999');
    }

    /**
     * Controller show() must throw Exception for non-numeric missing IDs.
     *
     * @return void
     */
    public function testControllerShowThrowsExceptionForInvalidId(): void
    {
        $this->_stubDatabaseForFind('abc', false);
        $controller = $this->_createCapturingController();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Message abc not found');

        $controller->show('abc');
    }

    /**
     * Message detail view must escape HTML/script content, serialize nested arrays, and handle null message safely.
     *
     * @return void
     */
    public function testShowViewEscapesOutputFormatsNestedFieldsAndHandlesNullMessage(): void
    {
        $message = (object) [
            'id' => 4,
            'reference' => '<script>ref</script>',
            'name' => '<b>Jane</b>',
            'type' => 'contact<img src=x>',
            'email' => 'jane@example.com?a=1&b=2',
            'fields' => [
                '<script>k</script>' => ['nested' => '<script>v</script>'],
                'plain' => 'ok',
            ],
            'message' => null,
            'is_seen' => 0,
            'created_at' => '2025-07-23 04:09:24',
        ];

        $rendered = $this->_renderShowView($message);

        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringNotContainsString('<b>Jane</b>', $rendered);
        $this->assertStringNotContainsString('<img src=x>', $rendered);
        $this->assertStringContainsString('&lt;script&gt;ref&lt;/script&gt;', $rendered);
        $this->assertStringContainsString('&lt;b&gt;Jane&lt;/b&gt;', $rendered);
        $this->assertStringContainsString('&lt;script&gt;k&lt;/script&gt;', $rendered);
        $this->assertStringContainsString('{&quot;nested&quot;:&quot;&lt;script&gt;v&lt;\/script&gt;&quot;}', $rendered);
    }

    /**
     * Message detail view must render cleanly when decoded fields is an empty array.
     *
     * @return void
     */
    public function testShowViewRendersCleanlyWithEmptyFieldsArray(): void
    {
        $message = $this->_makeMessageRecord(4, []);

        $rendered = $this->_renderShowView($message);

        $this->assertStringContainsString('RF-607297-1753243764', $rendered);
        $this->assertStringContainsString('yyyy', $rendered);
        $this->assertStringContainsString('c@a.com', $rendered);
        $this->assertStringContainsString('holaasdasdsdad', $rendered);
        $this->assertStringNotContainsString('<dt></dt>', $rendered);
    }

    /**
     * Controller sendMessage() must normalize valid fields inputs before ORM insert.
     *
     * @param mixed $fieldsInput Raw fields value in POST payload.
     * @param string|null $expectedStored Expected fields value passed to insert().
     * @return void
     */
    #[DataProvider('validSendMessageFieldsProvider')]
    public function testSendMessageNormalizesValidFields(mixed $fieldsInput, ?string $expectedStored): void
    {
        $this->_ensureHelperFunctionsLoaded();
        $inserted = $this->_stubDatabaseForInsert();
        $controller = $this->_createCapturingController();

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'name' => 'Jane',
            'type' => 'contact',
            'email' => 'jane@example.com',
            'message' => 'Hello',
            'fields' => $fieldsInput,
        ];

        $response = $controller->sendMessage();

        $this->assertSame('success', $response['status']);
        $this->assertSame($expectedStored, $inserted->payload['fields']);
    }

    /**
     * Provide valid fields payloads and their normalized database values for sendMessage().
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function validSendMessageFieldsProvider(): array
    {
        return [
            'empty array' => [[], null],
            'non-empty array' => [['a' => '1'], '{"a":"1"}'],
            'empty string' => ['', null],
            'whitespace string' => ['   ', null],
            'explicit null' => [null, null],
            'valid non-empty json string' => ['{"a":"1"}', '{"a":"1"}'],
            'empty json array string' => ['[]', null],
        ];
    }

    /**
     * Controller sendMessage() must omit fields when the fields key is absent from the request.
     *
     * @return void
     */
    public function testSendMessageWithoutFieldsKeyOmitsFieldsOnInsert(): void
    {
        $this->_ensureHelperFunctionsLoaded();
        $inserted = $this->_stubDatabaseForInsert();
        $controller = $this->_createCapturingController();

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'name' => 'Jane',
            'type' => 'contact',
            'email' => 'jane@example.com',
            'message' => 'Hello',
        ];

        $response = $controller->sendMessage();

        $this->assertSame('success', $response['status']);
        $this->assertArrayNotHasKey('fields', $inserted->payload);
    }

    /**
     * Controller sendMessage() must reject invalid JSON strings, JSON scalars, and unsupported field types.
     *
     * @param mixed $invalidFields Invalid fields value in POST payload.
     * @return void
     */
    #[DataProvider('invalidSendMessageFieldsProvider')]
    public function testSendMessageRejectsInvalidFields(mixed $invalidFields): void
    {
        $this->_ensureHelperFunctionsLoaded();
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects($this->never())->method('table');
        $this->_setDatabaseInstance($db);

        $controller = $this->_createCapturingController();

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'name' => 'Jane',
            'type' => 'contact',
            'email' => 'jane@example.com',
            'message' => 'Hello',
            'fields' => $invalidFields,
        ];

        $response = $controller->sendMessage();

        $this->assertSame('error', $response['status']);
        $this->assertSame('Invalid fields payload', $response['message']);
        $this->assertIsArray($response['payload']);
        $this->assertArrayHasKey('fields', $response['payload']);
        $this->assertNotEmpty($response['payload']['fields']);
    }

    /**
     * Provide invalid fields payloads that sendMessage() must reject.
     *
     * @return array<string, array{0: mixed}>
     */
    public static function invalidSendMessageFieldsProvider(): array
    {
        return [
            'malformed json string' => ['{invalid'],
            'json string scalar' => ['"text"'],
            'json number scalar' => ['123'],
            'json bool scalar' => ['true'],
            'json null scalar' => ['null'],
            'unsupported integer' => [123],
            'unsupported boolean' => [true],
            'array with invalid utf8' => [['label' => "\xB1\x31"]],
        ];
    }

    /**
     * Render the admin message detail view in an isolated stub scope under strict error handling.
     *
     * @param object $message Message data object.
     * @return string Rendered HTML.
     */
    private function _renderShowView(object $message): string
    {
        $this->_ensureHelperFunctionsLoaded();
        $router = RouterFactory::getInstance();
        $router->setBaseUrl('http://localhost');
        $router->get('/admin', static fn (): string => '')->name('admin.home');
        $router->get('/admin/messages', static fn (): string => '')->name('admin.messages.index');
        $router->post('/admin/messages/{param}/destroy', static fn (): string => '')->name('admin.messages._destroy');
        $router->post('/admin/messages/{param}', static fn (): string => '')->name('admin.messages.update');

        $viewStub = new class {
            /**
             * No-op partial injector for isolated view rendering.
             *
             * @param string $path Partial view path.
             * @return void
             */
            public function inject(string $path): void
            {
            }

            /**
             * Render the message detail template in this stub's object scope.
             *
             * @param object $message Message data object.
             * @return string Rendered HTML.
             */
            public function render(object $message): string
            {
                ob_start();
                include dirname(__DIR__) . '/views/admin/message/admin-message-show.php';

                return (string) ob_get_clean();
            }
        };

        return $this->_runWithStrictErrors(static fn (): string => $viewStub->render($message));
    }

    /**
     * Build a stub message record object for controller tests.
     *
     * @param int $id Message ID.
     * @param mixed $fields Raw fields value.
     * @return object
     */
    private function _makeMessageRecord(int $id, mixed $fields): object
    {
        return (object) [
            'id' => $id,
            'reference' => 'RF-607297-1753243764',
            'name' => 'yyyy',
            'type' => 'contact',
            'email' => 'c@a.com',
            'message' => 'holaasdasdsdad',
            'fields' => $fields,
            'is_seen' => 0,
            'created_at' => '2025-07-23 04:09:24',
        ];
    }

    /**
     * Execute a callable with PHP warnings, notices, and deprecations converted to ErrorException.
     *
     * @param callable(): mixed $callback Callable to execute under strict error handling.
     * @return mixed Callback return value.
     */
    private function _runWithStrictErrors(callable $callback): mixed
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Stub DatabaseFactory to return a mock DatabaseInterface whose find() returns the given record.
     *
     * @param int|string $expectedId Expected message ID passed to find().
     * @param object|false $record Record returned by find().
     * @return void
     */
    private function _stubDatabaseForFind(int|string $expectedId, object|false $record): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects($this->once())
            ->method('table')
            ->with('messages')
            ->willReturnSelf();
        $db->expects($this->once())
            ->method('find')
            ->with($expectedId)
            ->willReturn($record);

        $this->_setDatabaseInstance($db);
    }

    /**
     * Stub DatabaseFactory to capture the row passed to insert().
     *
     * @return object{payload: array<string, mixed>} Capture container populated on insert().
     */
    private function _stubDatabaseForInsert(): object
    {
        $captured = (object) ['payload' => []];

        $db = $this->createMock(DatabaseInterface::class);
        $db->expects($this->once())
            ->method('table')
            ->with('messages')
            ->willReturnSelf();
        $db->expects($this->once())
            ->method('insert')
            ->willReturnCallback(static function (array $data) use ($captured): InsertResponse {
                $captured->payload = $data;

                return new InsertResponse(['affectedRow' => 1, 'insertedId' => 1]);
            });

        $this->_setDatabaseInstance($db);

        return $captured;
    }

    /**
     * Inject a DatabaseInterface mock into DatabaseFactory for the current test.
     *
     * @param DatabaseInterface $db Mock database instance.
     * @return void
     */
    private function _setDatabaseInstance(DatabaseInterface $db): void
    {
        $ref = new ReflectionClass(DatabaseFactory::class);
        $prop = $ref->getProperty('db');
        $prop->setValue(null, $db);
    }

    /**
     * Ensure global helper functions are loaded for view and sendMessage() tests.
     *
     * @return void
     */
    private function _ensureHelperFunctionsLoaded(): void
    {
        if (!function_exists('generateUniqueNumber')) {
            require_once dirname(__DIR__) . '/app/Utils/functions.php';
        }

        if (!function_exists('diffForHumans')) {
            require_once dirname(__DIR__) . '/app/Utils/Admin/functions.php';
        }
    }

    /**
     * Create an AdminMessageController test double that captures view() arguments without rendering templates.
     *
     * @return AdminMessageController&object{capturedView: string, capturedData: array<string, mixed>}
     */
    private function _createCapturingController(): AdminMessageController
    {
        return new class extends AdminMessageController {
            public string $capturedView = '';

            /**
             * @var array<string, mixed>
             */
            public array $capturedData = [];

            /**
             * Skip parent template engine setup in unit tests.
             */
            public function __construct()
            {
            }

            /**
             * Capture the view name and data passed by the controller.
             *
             * @param string $filename View name.
             * @param array<string, mixed> $data View data.
             * @return string Rendered stub string.
             */
            public function view($filename, array $data = []): string
            {
                $this->capturedView = $filename;
                $this->capturedData = $data;

                return 'rendered';
            }
        };
    }
}
