<?php

namespace Tests;

use App\Core\RequestTelemetry;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Roolith\Configuration\Config;
use RuntimeException;

class AnalyticsTrackingTest extends TestCase
{
    private ?string $originalRequestUri = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__));
        }

        if (!defined('ROOLITH_CONFIG_ROOT')) {
            define('ROOLITH_CONFIG_ROOT', APP_ROOT . '/config');
        }

        if (!defined('APP_ENABLE_CMS')) {
            define('APP_ENABLE_CMS', true);
        }

        $this->originalRequestUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : null;
        Config::reset();
    }

    protected function tearDown(): void
    {
        if ($this->originalRequestUri === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $this->originalRequestUri;
        }

        Config::reset();
        parent::tearDown();
    }

    public function testIsAdminPathMatchesAdminRoutesOnly(): void
    {
        $this->assertTrue(RequestTelemetry::isAdminPath('/admin', 'https://example.com'));
        $this->assertTrue(RequestTelemetry::isAdminPath('/admin/', 'https://example.com'));
        $this->assertTrue(RequestTelemetry::isAdminPath('/admin/login?next=/', 'https://example.com'));
        $this->assertTrue(RequestTelemetry::isAdminPath('/ADMIN/analytics/overview', 'https://example.com'));
        $this->assertTrue(RequestTelemetry::isAdminPath('/blog/admin/pages', 'https://example.com/blog'));

        $this->assertFalse(RequestTelemetry::isAdminPath('/', 'https://example.com'));
        $this->assertFalse(RequestTelemetry::isAdminPath('/blog/my-post', 'https://example.com'));
        $this->assertFalse(RequestTelemetry::isAdminPath('/api/posts', 'https://example.com'));
        $this->assertFalse(RequestTelemetry::isAdminPath('/admin-guide', 'https://example.com'));
        $this->assertFalse(RequestTelemetry::isAdminPath('/administrator', 'https://example.com'));
        $this->assertFalse(RequestTelemetry::isAdminPath('/blog/posts', 'https://example.com/blog'));
    }

    public function testTrackSkipsAdminRoutesAndUnsetRequestUri(): void
    {
        $calls = 0;
        $factory = static function () use (&$calls): object {
            return new class ($calls) {
                private int $calls;

                public function __construct(int &$calls)
                {
                    $this->calls = &$calls;
                }

                public function track(): void
                {
                    $this->calls++;
                }
            };
        };

        $logger = new NullLogger();

        unset($_SERVER['REQUEST_URI']);
        RequestTelemetry::track($logger, $factory);
        $this->assertSame(0, $calls);

        $_SERVER['REQUEST_URI'] = '/admin/dashboard';
        RequestTelemetry::track($logger, $factory);
        $this->assertSame(0, $calls);
    }

    public function testTrackRecordsNonAdminRoutesAndEndpoints(): void
    {
        $calls = 0;
        $factory = static function () use (&$calls): object {
            return new class ($calls) {
                private int $calls;

                public function __construct(int &$calls)
                {
                    $this->calls = &$calls;
                }

                public function track(): void
                {
                    $this->calls++;
                }
            };
        };

        $logger = new NullLogger();

        $_SERVER['REQUEST_URI'] = '/api/posts';
        RequestTelemetry::track($logger, $factory);

        $_SERVER['REQUEST_URI'] = '/blog/hello-world';
        RequestTelemetry::track($logger, $factory);

        $this->assertSame(2, $calls);
    }

    public function testTrackLogsAndSwallowsTrackerExceptions(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var array<int, array{level: mixed, message: string}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message];
            }
        };

        $_SERVER['REQUEST_URI'] = '/api/posts';
        RequestTelemetry::track($logger, static function (): object {
            return new class {
                public function track(): void
                {
                    throw new RuntimeException('db unavailable');
                }
            };
        });

        $this->assertCount(1, $logger->records);
        $this->assertSame('warning', $logger->records[0]['level']);
        $this->assertSame('analytics tracking failed', $logger->records[0]['message']);
    }
}
