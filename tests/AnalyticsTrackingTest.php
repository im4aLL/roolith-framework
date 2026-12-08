<?php

namespace Tests;

use App\Core\System;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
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

    public function testIsAdminRequestPathMatchesAdminRoutesOnly(): void
    {
        $this->assertTrue(System::isAdminRequestPath('/admin', 'https://example.com'));
        $this->assertTrue(System::isAdminRequestPath('/admin/', 'https://example.com'));
        $this->assertTrue(System::isAdminRequestPath('/admin/login?next=/', 'https://example.com'));
        $this->assertTrue(System::isAdminRequestPath('/ADMIN/analytics/overview', 'https://example.com'));
        $this->assertTrue(System::isAdminRequestPath('/blog/admin/pages', 'https://example.com/blog'));

        $this->assertFalse(System::isAdminRequestPath('/', 'https://example.com'));
        $this->assertFalse(System::isAdminRequestPath('/blog/my-post', 'https://example.com'));
        $this->assertFalse(System::isAdminRequestPath('/api/posts', 'https://example.com'));
        $this->assertFalse(System::isAdminRequestPath('/admin-guide', 'https://example.com'));
        $this->assertFalse(System::isAdminRequestPath('/administrator', 'https://example.com'));
        $this->assertFalse(System::isAdminRequestPath('/blog/posts', 'https://example.com/blog'));
    }

    public function testTrackAnalyticsSkipsAdminRoutesAndUnsetRequestUri(): void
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

        $system = $this->createSystemWithLogger();
        $method = new ReflectionMethod($system, 'trackAnalytics');

        unset($_SERVER['REQUEST_URI']);
        $method->invoke($system, $factory);
        $this->assertSame(0, $calls);

        $_SERVER['REQUEST_URI'] = '/admin/dashboard';
        $method->invoke($system, $factory);
        $this->assertSame(0, $calls);
    }

    public function testTrackAnalyticsTracksNonAdminRoutesAndEndpoints(): void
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

        $system = $this->createSystemWithLogger();
        $method = new ReflectionMethod($system, 'trackAnalytics');

        $_SERVER['REQUEST_URI'] = '/api/posts';
        $method->invoke($system, $factory);

        $_SERVER['REQUEST_URI'] = '/blog/hello-world';
        $method->invoke($system, $factory);

        $this->assertSame(2, $calls);
    }

    public function testTrackAnalyticsLogsAndSwallowsTrackerExceptions(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var array<int, array{level: mixed, message: string}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message];
            }
        };

        $system = $this->createSystemWithLogger($logger);
        $method = new ReflectionMethod($system, 'trackAnalytics');

        $_SERVER['REQUEST_URI'] = '/api/posts';
        $method->invoke($system, static function (): object {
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

    /**
     * Build a System instance without triggering global Whoops handler registration.
     *
     * @param \Psr\Log\LoggerInterface|null $logger Optional logger instance.
     * @return System
     */
    private function createSystemWithLogger(?\Psr\Log\LoggerInterface $logger = null): System
    {
        $reflection = new ReflectionClass(System::class);
        /** @var System $system */
        $system = $reflection->newInstanceWithoutConstructor();

        $loggerProp = new ReflectionProperty(System::class, 'logger');
        $loggerProp->setValue($system, $logger ?? new \Psr\Log\NullLogger());

        return $system;
    }
}
