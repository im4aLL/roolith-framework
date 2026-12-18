<?php
namespace Tests;

use App\Services\Admin\AdminLoginAttemptStoreInterface;
use App\Services\Admin\AdminLoginGuard;
use ArrayObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Unit tests for AdminLoginGuard IP/email throttling, dual-bucket independence,
 * frozen-clock Retry-After, success reset, retention pruning, and log sanitization.
 */
class AdminLoginGuardTest extends TestCase
{
    /**
     * @return void
     */
    protected function tearDown(): void
    {
        AdminLoginGuard::setNowForTests(null);
    }

    /**
     * @return void
     */
    public function testEmailThresholdLockoutAndRetryAfterWithFrozenClock(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 5, 10, 900, 900, 30);

        $now = 1_700_000_000;
        AdminLoginGuard::setNowForTests($now);

        for ($i = 0; $i < 4; $i++) {
            $guard->recordFailure("10.0.0." . ($i + 1), 'Admin@Roolith.com', 'Mozilla/5.0');
            $this->assertFalse($guard->isLocked("10.0.0.99", 'admin@roolith.com'));
        }

        $guard->recordFailure('10.0.0.5', 'admin@roolith.com', 'Mozilla/5.0');
        $this->assertTrue($guard->isLocked('10.0.0.99', 'admin@roolith.com'));
        $this->assertSame(900, $guard->retryAfterSeconds('10.0.0.99', 'admin@roolith.com'));

        AdminLoginGuard::setNowForTests($now + 300);
        $this->assertTrue($guard->isLocked('10.0.0.99', 'admin@roolith.com'));
        $this->assertSame(600, $guard->retryAfterSeconds('10.0.0.99', 'admin@roolith.com'));

        AdminLoginGuard::setNowForTests($now + 900);
        $this->assertFalse($guard->isLocked('10.0.0.99', 'admin@roolith.com'));
        $this->assertSame(0, $guard->retryAfterSeconds('10.0.0.99', 'admin@roolith.com'));
    }

    /**
     * @return void
     */
    public function testIpThresholdAndDualBucketIndependence(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 5, 10, 900, 900, 30);

        AdminLoginGuard::setNowForTests(1_700_000_000);

        for ($i = 0; $i < 5; $i++) {
            $guard->recordFailure('192.168.1.50', 'locked@roolith.com');
        }

        $this->assertTrue($guard->isLocked('203.0.113.10', 'locked@roolith.com'));
        $this->assertFalse($guard->isLocked('203.0.113.10', 'other@roolith.com'));

        for ($i = 0; $i < 10; $i++) {
            $guard->recordFailure('198.51.100.25', "spray{$i}@roolith.com");
        }

        $this->assertTrue($guard->isLocked('198.51.100.25', 'fresh@roolith.com'));
    }

    /**
     * @return void
     */
    public function testSuccessResetsFailureWindowWithoutDeletingAuditHistory(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 3, 10, 900, 900, 30);

        AdminLoginGuard::setNowForTests(1_700_000_000);

        $guard->recordFailure('10.1.1.1', 'admin@roolith.com');
        $guard->recordFailure('10.1.1.1', 'admin@roolith.com');
        $guard->recordSuccess('10.1.1.1', 'admin@roolith.com');

        $this->assertFalse($guard->isLocked('10.1.1.1', 'admin@roolith.com'));

        $guard->recordFailure('10.1.1.1', 'admin@roolith.com');
        $this->assertFalse($guard->isLocked('10.1.1.1', 'admin@roolith.com'));

        $this->assertCount(4, $rows);
    }

    /**
     * @return void
     */
    public function testRetentionPruningDeletesExpiredRowsOnly(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 5, 10, 900, 900, 30);

        $now = 1_700_000_000;
        AdminLoginGuard::setNowForTests($now - (31 * 86400));
        $guard->recordFailure('10.0.0.1', 'old@roolith.com');

        AdminLoginGuard::setNowForTests($now);
        $guard->recordFailure('10.0.0.2', 'recent@roolith.com');

        $pruned = $guard->pruneExpired();

        $this->assertSame(1, $pruned);
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertIsArray($row);
        $this->assertSame('recent@roolith.com', $row['email']);
    }

    /**
     * @return void
     */
    public function testLogEmissionSanitizesCrLfAndNeverLogsPasswords(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 5, 10, 900, 900, 30);

        AdminLoginGuard::setNowForTests(1_700_000_000);
        $guard->recordFailure(
            "10.0.0.1\r\nFAKE",
            "Admin@Roolith.com\r\nINJECT",
            "EvilAgent\r\n[INFO] forged",
            'invalid_credentials'
        );

        $this->assertCount(1, $records);
        $entry = $records[0];
        $this->assertIsArray($entry);
        $this->assertSame('warning', $entry['level']);
        $this->assertIsArray($entry['context']);
        $this->assertIsString($entry['context']['email']);
        $this->assertStringNotContainsString("\r", $entry['context']['email']);
        $this->assertStringNotContainsString("\n", $entry['context']['email']);
        $this->assertStringNotContainsString("\r", (string) $entry['context']['user_agent']);
        $this->assertStringNotContainsString("\n", (string) $entry['context']['user_agent']);
        $this->assertArrayNotHasKey('password', $entry['context']);
    }

    /**
     * @return void
     */
    public function testStaggeredFailuresStayLockedForFullCooldown(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 5, 10, 900, 900, 30);

        $t0 = 1_700_000_000;
        AdminLoginGuard::setNowForTests($t0);

        for ($i = 0; $i < 4; $i++) {
            $guard->recordFailure('10.2.2.2', 'staggered@roolith.com');
        }

        AdminLoginGuard::setNowForTests($t0 + 840);
        $guard->recordFailure('10.2.2.2', 'staggered@roolith.com');

        AdminLoginGuard::setNowForTests($t0 + 901);
        $this->assertTrue($guard->isLocked('10.2.2.2', 'staggered@roolith.com'));
        $this->assertSame(839, $guard->retryAfterSeconds('10.2.2.2', 'staggered@roolith.com'));

        AdminLoginGuard::setNowForTests($t0 + 1740);
        $this->assertFalse($guard->isLocked('10.2.2.2', 'staggered@roolith.com'));
    }

    /**
     * @return void
     */
    public function testLockoutLongerThanWindowPersistsForFullLockoutDuration(): void
    {
        $rows = new ArrayObject();
        $records = new ArrayObject();
        $store = $this->_createInMemoryStore($rows);
        $logger = $this->_createSpyLogger($records);
        $guard = new AdminLoginGuard($store, $logger, 5, 10, 300, 900, 30);

        $t0 = 1_700_000_000;
        AdminLoginGuard::setNowForTests($t0);

        for ($i = 0; $i < 5; $i++) {
            $guard->recordFailure('10.3.3.3', 'shortwin@roolith.com');
        }

        AdminLoginGuard::setNowForTests($t0 + 301);
        $this->assertTrue($guard->isLocked('10.3.3.3', 'shortwin@roolith.com'));
        $this->assertSame(599, $guard->retryAfterSeconds('10.3.3.3', 'shortwin@roolith.com'));

        AdminLoginGuard::setNowForTests($t0 + 900);
        $this->assertFalse($guard->isLocked('10.3.3.3', 'shortwin@roolith.com'));
    }

    /**
     * Create an in-memory attempt store double for deterministic unit tests.
     *
     * @param ArrayObject<int, array<string, mixed>> $rows
     * @return AdminLoginAttemptStoreInterface
     */
    private function _createInMemoryStore(ArrayObject $rows): AdminLoginAttemptStoreInterface
    {
        return new class($rows) implements AdminLoginAttemptStoreInterface {
            /**
             * @var ArrayObject<int, array<string, mixed>>
             */
            private ArrayObject $_rows;
            private int $_nextId = 1;

            /**
             * @param ArrayObject<int, array<string, mixed>> $rows
             */
            public function __construct(ArrayObject $rows)
            {
                $this->_rows = $rows;
            }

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
                $this->_rows[] = [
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
                $before = count($this->_rows);
                $kept = array_values(array_filter(
                    $this->_rows->getArrayCopy(),
                    static fn(array $row): bool => (string) $row['created_at'] >= $cutoffDateTime
                ));
                $this->_rows->exchangeArray($kept);

                return $before - count($this->_rows);
            }

            /**
             * Compute window stats for a given key.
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

                foreach ($this->_rows as $row) {
                    if ($row[$column] === $value && $row['status'] === 'success' && $row['created_at'] >= $lookbackSince) {
                        $lastSuccessId = max($lastSuccessId, (int) $row['id']);
                    }
                }

                $latestAt = null;

                foreach ($this->_rows as $row) {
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

                foreach ($this->_rows as $row) {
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

    /**
     * Create a spy PSR-3 logger capturing emitted records.
     *
     * @param ArrayObject<int, array<string, mixed>> $records
     * @return AbstractLogger
     */
    private function _createSpyLogger(ArrayObject $records): AbstractLogger
    {
        return new class($records) extends AbstractLogger {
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
                $this->_records[] = [
                    'level' => $level,
                    'message' => (string) $message,
                    'context' => $context,
                ];
            }
        };
    }
}
