<?php

namespace Tests;

use App\Models\Admin\AdminAnalytics;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Regression tests for AdminAnalytics period resolution and session handling.
 */
class AdminAnalyticsPeriodTest extends TestCase
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $sessionBackup = null;

    /**
     * @var bool
     */
    private bool $hadSession = false;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->hadSession = isset($_SESSION);
        $this->sessionBackup = $this->hadSession ? $_SESSION : null;
        $_SESSION = [];
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if ($this->hadSession) {
            $_SESSION = $this->sessionBackup ?? [];
        } else {
            unset($_SESSION);
        }

        parent::tearDown();
    }

    /**
     * Read a private Carbon period boundary from an AdminAnalytics instance.
     *
     * @param AdminAnalytics $analytics
     * @param string $property
     * @return string|null
     */
    private function getPeriodBoundary(AdminAnalytics $analytics, string $property): ?string
    {
        $reflection = new ReflectionProperty($analytics, $property);
        $value = $reflection->getValue($analytics);

        return $value instanceof Carbon ? $value->toDateTimeString() : null;
    }

    /**
     * Fresh session resolves this_month up to now without mutating $_SESSION.
     *
     * @return void
     */
    public function testDefaultFreshSessionResolvesThisMonthWithoutWritingSession(): void
    {
        Carbon::setTestNow('2026-12-17 15:30:00');

        $analytics = new AdminAnalytics();
        $period = $analytics->getPeriodName();

        $this->assertArrayNotHasKey('analytics_period', $_SESSION);
        $this->assertSame('this_month', $period['name']);
        $this->assertSame('Dec 1, 2026', $period['start']);
        $this->assertSame('Dec 17, 2026', $period['end']);
        $this->assertSame('2026-12-01 00:00:00', $this->getPeriodBoundary($analytics, '_currentPeriodStart'));
        $this->assertSame('2026-12-17 15:30:00', $this->getPeriodBoundary($analytics, '_currentPeriodEnd'));
    }

    /**
     * Stored this_month in session recomputes currentPeriodEnd on new instance construction.
     *
     * @return void
     */
    public function testStaleThisMonthSessionRefreshesToCurrentTimeOnConstruct(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $initial = new AdminAnalytics();
        $stored = $initial->setPeriod('this_month');

        $this->assertSame('2026-12-10 10:00:00', $stored['currentPeriodEnd']);
        $this->assertSame('2026-12-10 10:00:00', $_SESSION['analytics_period']['currentPeriodEnd']);

        Carbon::setTestNow('2026-12-17 15:30:00');
        $refreshed = new AdminAnalytics();
        $period = $refreshed->getPeriodName();

        $this->assertSame('this_month', $period['name']);
        $this->assertSame('2026-12-01 00:00:00', $this->getPeriodBoundary($refreshed, '_currentPeriodStart'));
        $this->assertSame('2026-12-17 15:30:00', $this->getPeriodBoundary($refreshed, '_currentPeriodEnd'));
        $this->assertSame($stored, $_SESSION['analytics_period']);
    }

    /**
     * All rolling named presets recompute from current Carbon::now() on construction.
     *
     * @return void
     */
    public function testAllRollingNamedPresetsRefreshFromCurrentTime(): void
    {
        $presets = [
            'today' => ['2026-12-17 00:00:00', '2026-12-17 15:30:00', '2026-12-16 00:00:00', '2026-12-16 23:59:59'],
            'yesterday' => ['2026-12-16 00:00:00', '2026-12-16 23:59:59', '2026-12-15 00:00:00', '2026-12-15 23:59:59'],
            'last_7_days' => ['2026-12-10 15:30:00', '2026-12-17 15:30:00', '2026-12-02 00:00:00', '2026-12-09 23:59:59'],
            'this_month' => ['2026-12-01 00:00:00', '2026-12-17 15:30:00', '2026-11-01 00:00:00', '2026-11-30 23:59:59'],
            'last_month' => ['2026-11-01 00:00:00', '2026-11-30 23:59:59', '2026-10-01 00:00:00', '2026-10-31 23:59:59'],
            'last_6_months' => ['2026-06-01 00:00:00', '2026-12-17 15:30:00', '2025-12-01 00:00:00', '2026-05-31 23:59:59'],
            'this_year' => ['2026-01-01 00:00:00', '2026-12-17 15:30:00', '2025-01-01 00:00:00', '2025-12-31 23:59:59'],
        ];

        foreach ($presets as $preset => [$expectedStart, $expectedEnd, $expectedPrevStart, $expectedPrevEnd]) {
            Carbon::setTestNow('2026-11-15 08:00:00');
            $writer = new AdminAnalytics();
            $writer->setPeriod($preset);

            Carbon::setTestNow('2026-12-17 15:30:00');
            $reader = new AdminAnalytics();

            $this->assertSame($preset, $reader->getPeriodName()['name']);
            $this->assertSame($expectedStart, $this->getPeriodBoundary($reader, '_currentPeriodStart'), $preset);
            $this->assertSame($expectedEnd, $this->getPeriodBoundary($reader, '_currentPeriodEnd'), $preset);
            $this->assertSame($expectedPrevStart, $this->getPeriodBoundary($reader, '_previousPeriodStart'), $preset);
            $this->assertSame($expectedPrevEnd, $this->getPeriodBoundary($reader, '_previousPeriodEnd'), $preset);
        }
    }

    /**
     * Month-end dates do not overflow when computing last_month and last_6_months.
     *
     * @return void
     */
    public function testMonthEndDatesDoNotOverflowForMonthPresets(): void
    {
        Carbon::setTestNow('2026-03-31 10:00:00');
        $marchWriter = new AdminAnalytics();
        $marchWriter->setPeriod('last_month');

        $marchReader = new AdminAnalytics();
        $this->assertSame('last_month', $marchReader->getPeriodName()['name']);
        $this->assertSame('2026-02-01 00:00:00', $this->getPeriodBoundary($marchReader, '_currentPeriodStart'));
        $this->assertSame('2026-02-28 23:59:59', $this->getPeriodBoundary($marchReader, '_currentPeriodEnd'));
        $this->assertSame('2026-01-01 00:00:00', $this->getPeriodBoundary($marchReader, '_previousPeriodStart'));
        $this->assertSame('2026-01-31 23:59:59', $this->getPeriodBoundary($marchReader, '_previousPeriodEnd'));

        Carbon::setTestNow('2026-08-31 10:00:00');
        $augustWriter = new AdminAnalytics();
        $augustWriter->setPeriod('last_6_months');

        $augustReader = new AdminAnalytics();
        $this->assertSame('last_6_months', $augustReader->getPeriodName()['name']);
        $this->assertSame('2026-02-01 00:00:00', $this->getPeriodBoundary($augustReader, '_currentPeriodStart'));
        $this->assertSame('2026-08-31 10:00:00', $this->getPeriodBoundary($augustReader, '_currentPeriodEnd'));
        $this->assertSame('2025-08-01 00:00:00', $this->getPeriodBoundary($augustReader, '_previousPeriodStart'));
        $this->assertSame('2026-01-31 23:59:59', $this->getPeriodBoundary($augustReader, '_previousPeriodEnd'));
    }

    /**
     * Lifetime preset keeps bounds null and returns false from getOverviewStats().
     *
     * @return void
     */
    public function testLifetimePresetKeepsNullBoundsAndReturnsFalseOverview(): void
    {
        Carbon::setTestNow('2026-12-17 15:30:00');
        $writer = new AdminAnalytics();
        $writer->setPeriod('lifetime');

        $reader = new AdminAnalytics();
        $period = $reader->getPeriodName();

        $this->assertSame('lifetime', $period['name']);
        $this->assertNull($period['start']);
        $this->assertNull($period['end']);
        $this->assertNull($period['label']);
        $this->assertNull($this->getPeriodBoundary($reader, '_currentPeriodStart'));
        $this->assertNull($this->getPeriodBoundary($reader, '_currentPeriodEnd'));
        $this->assertFalse($reader->getOverviewStats());
    }

    /**
     * Custom date range persists and restores exact bounds across time advancement.
     *
     * @return void
     */
    public function testCustomPeriodPreservesExactDatesAcrossTimeAdvancement(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        $writer = new AdminAnalytics();
        $writer->setPeriodByDate(
            Carbon::parse('2026-11-05 00:00:00'),
            Carbon::parse('2026-11-20 23:59:59')
        );

        Carbon::setTestNow('2026-12-17 15:30:00');
        $reader = new AdminAnalytics();
        $period = $reader->getPeriodName();

        $this->assertSame('custom', $period['name']);
        $this->assertSame('2026-11-05 00:00:00', $this->getPeriodBoundary($reader, '_currentPeriodStart'));
        $this->assertSame('2026-11-20 23:59:59', $this->getPeriodBoundary($reader, '_currentPeriodEnd'));
        $this->assertSame('2026-10-20 00:00:00', $this->getPeriodBoundary($reader, '_previousPeriodStart'));
        $this->assertSame('2026-11-04 23:59:59', $this->getPeriodBoundary($reader, '_previousPeriodEnd'));
    }

    /**
     * Malformed session payloads fall back safely to this_month.
     *
     * @return void
     */
    public function testMalformedSessionFallsBackToThisMonth(): void
    {
        Carbon::setTestNow('2026-12-17 15:30:00');

        $malformedPayloads = [
            'not-an-array',
            [],
            ['periodName' => 'custom'],
            [
                'periodName' => 'unknown_preset',
                'currentPeriodStart' => '2026-11-05 00:00:00',
                'currentPeriodEnd' => '2026-11-20 23:59:59',
                'previousPeriodStart' => '2026-10-20 00:00:00',
                'previousPeriodEnd' => '2026-11-04 23:59:59',
            ],
            [
                'periodName' => 'custom',
                'currentPeriodStart' => '2026-11-01 00:00:00',
                'currentPeriodEnd' => '',
                'previousPeriodStart' => '2026-10-01 00:00:00',
                'previousPeriodEnd' => '2026-10-31 23:59:59',
            ],
            [
                'periodName' => 'custom',
                'currentPeriodStart' => '2026-11-05 00:00:00',
                'currentPeriodEnd' => '2026-11-20 23:59:59',
                'previousPeriodStart' => '',
                'previousPeriodEnd' => '2026-11-04 23:59:59',
            ],
            [
                'periodName' => 'custom',
                'currentPeriodStart' => 'not-a-valid-date',
                'currentPeriodEnd' => '2026-11-20 23:59:59',
                'previousPeriodStart' => '2026-10-01 00:00:00',
                'previousPeriodEnd' => '2026-10-31 23:59:59',
            ],
            [
                'periodName' => 'custom',
                'currentPeriodStart' => '2026-11-05 00:00:00',
                'currentPeriodEnd' => '2026-11-20 23:59:59',
                'previousPeriodStart' => '2026-10-20 00:00:00',
                'previousPeriodEnd' => 'not-a-valid-date',
            ],
        ];

        foreach ($malformedPayloads as $payload) {
            $_SESSION['analytics_period'] = $payload;

            $analytics = new AdminAnalytics();
            $period = $analytics->getPeriodName();

            $this->assertSame('this_month', $period['name']);
            $this->assertSame('2026-12-01 00:00:00', $this->getPeriodBoundary($analytics, '_currentPeriodStart'));
            $this->assertSame('2026-12-17 15:30:00', $this->getPeriodBoundary($analytics, '_currentPeriodEnd'));
            $this->assertSame($payload, $_SESSION['analytics_period']);
        }
    }
}
