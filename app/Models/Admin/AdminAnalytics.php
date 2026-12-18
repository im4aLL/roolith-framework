<?php

namespace App\Models\Admin;

use App\Core\Storage;
use Carbon\Carbon;
use App\Models\Model;

class AdminAnalytics extends Model
{
    protected string $table = "analytics";

    private Carbon|null $_currentPeriodStart = null;
    private Carbon|null $_currentPeriodEnd = null;
    private Carbon|null $_previousPeriodStart = null;
    private Carbon|null $_previousPeriodEnd = null;
    /**
     * @var array<int, string>
     */
    public array $periods = [
        "today",
        "yesterday",
        "last_7_days",
        "this_month",
        "last_month",
        "last_6_months",
        "this_year",
        "lifetime",
    ];
    public string $defaultPeriod = "this_month";
    private string $_periodSessionKey = "analytics_period";
    private string $_periodName = "this_month";

    /**
     * Initialize analytics period state from session or default preset.
     */
    public function __construct()
    {
        if (!Storage::hasSession($this->_periodSessionKey)) {
            $this->_applyPeriod($this->defaultPeriod);
            return;
        }

        $data = Storage::getSession($this->_periodSessionKey);

        if (!is_array($data)) {
            $this->_applyPeriod($this->defaultPeriod);
            return;
        }

        $periodName = isset($data["periodName"]) && is_string($data["periodName"]) ? $data["periodName"] : null;

        if ($periodName === null) {
            $this->_applyPeriod($this->defaultPeriod);
            return;
        }

        if (in_array($periodName, $this->periods, true)) {
            $this->_applyPeriod($periodName);
            return;
        }

        if ($periodName !== "custom") {
            $this->_applyPeriod($this->defaultPeriod);
            return;
        }

        $requiredKeys = ["currentPeriodStart", "currentPeriodEnd", "previousPeriodStart", "previousPeriodEnd"];
        foreach ($requiredKeys as $key) {
            if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === "") {
                $this->_applyPeriod($this->defaultPeriod);
                return;
            }
        }

        try {
            $this->_currentPeriodStart = Carbon::parse($data["currentPeriodStart"]);
            $this->_currentPeriodEnd = Carbon::parse($data["currentPeriodEnd"]);
            $this->_previousPeriodStart = Carbon::parse($data["previousPeriodStart"]);
            $this->_previousPeriodEnd = Carbon::parse($data["previousPeriodEnd"]);
            $this->_periodName = "custom";
        } catch (\Throwable) {
            $this->_applyPeriod($this->defaultPeriod);
        }
    }

    /**
     * Apply a named period in memory without writing to session.
     *
     * @param string $period
     * @return array{
     *     currentPeriodStart: string|null,
     *     currentPeriodEnd: string|null,
     *     previousPeriodStart: string|null,
     *     previousPeriodEnd: string|null,
     *     periodName: string
     * }
     */
    private function _applyPeriod(string $period): array
    {
        if (!in_array($period, $this->periods, true)) {
            $period = $this->defaultPeriod;
        }

        $this->_periodName = $period;

        if ($period === "lifetime") {
            $this->_currentPeriodStart = null;
            $this->_currentPeriodEnd = null;
            $this->_previousPeriodStart = null;
            $this->_previousPeriodEnd = null;

            return [
                "currentPeriodStart" => null,
                "currentPeriodEnd" => null,
                "previousPeriodStart" => null,
                "previousPeriodEnd" => null,
                "periodName" => $period,
            ];
        }

        $now = Carbon::now();

        [$start, $end] = match ($period) {
            "today" => [$now->copy()->startOfDay(), $now->copy()],
            "yesterday" => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            "last_7_days" => [$now->copy()->subDays(7), $now->copy()],
            "this_month" => [$now->copy()->startOfMonth(), $now->copy()],
            "last_month" => [$now->copy()->startOfMonth()->subMonth(), $now->copy()->startOfMonth()->subMonth()->endOfMonth()],
            "last_6_months" => [$now->copy()->startOfMonth()->subMonths(6), $now->copy()],
            "this_year" => [$now->copy()->startOfYear(), $now->copy()],
            default => [$now->copy()->startOfMonth(), $now->copy()],
        };

        $this->_currentPeriodEnd = $end;
        $this->_currentPeriodStart = $start;

        if ($period === "today" || $period === "yesterday") {
            $this->_previousPeriodEnd = $start->copy()->subDay()->endOfDay();
            $this->_previousPeriodStart = $this->_previousPeriodEnd->copy()->startOfDay();
        } elseif ($period === "last_7_days") {
            $this->_previousPeriodEnd = $start->copy()->subDay()->endOfDay();
            $this->_previousPeriodStart = $this->_previousPeriodEnd->copy()->subDays(7)->startOfDay();
        } elseif ($period === "this_month" || $period === "last_month") {
            $this->_previousPeriodEnd = $start->copy()->subMonth()->endOfMonth();
            $this->_previousPeriodStart = $this->_previousPeriodEnd->copy()->startOfMonth();
        } elseif ($period === "last_6_months") {
            $this->_previousPeriodEnd = $start->copy()->subDay()->endOfDay();
            $this->_previousPeriodStart = $start->copy()->subMonths(6)->startOfDay();
        } elseif ($period === "this_year") {
            $this->_previousPeriodEnd = $start->copy()->subYear()->endOfYear();
            $this->_previousPeriodStart = $this->_previousPeriodEnd->copy()->startOfYear();
        } else {
            $this->_previousPeriodEnd = $start->copy()->subMonth()->endOfMonth();
            $this->_previousPeriodStart = $this->_previousPeriodEnd->copy()->startOfMonth();
        }

        return [
            "currentPeriodStart" => $this->_currentPeriodStart->toDateTimeString(),
            "currentPeriodEnd" => $this->_currentPeriodEnd->toDateTimeString(),
            "previousPeriodStart" => $this->_previousPeriodStart->toDateTimeString(),
            "previousPeriodEnd" => $this->_previousPeriodEnd->toDateTimeString(),
            "periodName" => $period,
        ];
    }

    /**
     * Set period
     *
     * @param string $period
     * @return array{
     *     currentPeriodStart: string|null,
     *     currentPeriodEnd: string|null,
     *     previousPeriodStart: string|null,
     *     previousPeriodEnd: string|null,
     *     periodName: string
     * }
     */
    public function setPeriod(string $period): array
    {
        $data = $this->_applyPeriod($period);

        Storage::setSession($this->_periodSessionKey, $data);

        return $data;
    }

    /**
     * Set period by start and end date
     *
     * @param Carbon $start
     * @param Carbon $end
     * @return array<string, string>
     */
    public function setPeriodByDate(Carbon $start, Carbon $end): array
    {
        $this->_periodName = "custom";
        $this->_currentPeriodStart = $start;
        $this->_currentPeriodEnd = $end;

        $spanDays = (int) $this->_currentPeriodStart->copy()->startOfDay()->diffInDays(
            $this->_currentPeriodEnd->copy()->startOfDay()
        );

        $this->_previousPeriodEnd = $this->_currentPeriodStart->copy()->subDay()->endOfDay();
        $this->_previousPeriodStart = $this->_previousPeriodEnd->copy()->subDays($spanDays)->startOfDay();

        $data = [
            "currentPeriodStart" => $this->_currentPeriodStart->toDateTimeString(),
            "currentPeriodEnd" => $this->_currentPeriodEnd->toDateTimeString(),
            "previousPeriodStart" => $this->_previousPeriodStart->toDateTimeString(),
            "previousPeriodEnd" => $this->_previousPeriodEnd->toDateTimeString(),
            "periodName" => "custom",
        ];

        Storage::setSession($this->_periodSessionKey, $data);

        return $data;
    }

    /**
     * Get stats for a period
     *
     * @param Carbon $start
     * @param Carbon $end
     * @return array{
     *     unique_visitors: int,
     *     total_visits: int,
     *     pageviews: int,
     *     pages_per_visit: float,
     *     bounce_rate: float,
     *     avg_duration: float
     * }
     */
    private function _getPeriodStats(Carbon $start, Carbon $end): array
    {
        $startDateStr = $start->toDateTimeString();
        $endDateStr = $end->toDateTimeString();

        // Basic counts
        $basicQueryString = "SELECT
                COUNT(DISTINCT visitor_id) as unique_visitors,
                COUNT(DISTINCT session_id) as total_visits,
                COUNT(*) as pageviews
            FROM {$this->table}
            WHERE visit_time BETWEEN '$startDateStr' AND '$endDateStr'";
        $basic = $this->db()->query($basicQueryString)->first();

        if (!$basic) {
            return [
                "unique_visitors" => 0,
                "total_visits" => 0,
                "pageviews" => 0,
                "pages_per_visit" => 0.0,
                "bounce_rate" => 0.0,
                "avg_duration" => 0.0,
            ];
        }

        $uniqueVisitors = (int) $basic->unique_visitors;
        $totalVisits = (int) $basic->total_visits;
        $pageviews = (int) $basic->pageviews;

        // Pages per visit
        $pagesPerVisit = $totalVisits > 0 ? round($pageviews / $totalVisits, 2) : 0;

        // Bounce rate (sessions with only 1-page view)
        $bounceRateQueryString = "
            SELECT COUNT(*) as bounce_sessions
            FROM (
                SELECT session_id, COUNT(*) as page_count
                FROM {$this->table}
                WHERE visit_time BETWEEN '$startDateStr' AND '$endDateStr'
                GROUP BY session_id
                HAVING page_count = 1
            ) bounce
        ";
        $bounceRow = $this->db()->query($bounceRateQueryString)->first();
        $bounces = $bounceRow ? (int) ($bounceRow->bounce_sessions ?? 0) : 0;
        $bounceRate = $totalVisits > 0 ? round(($bounces / $totalVisits) * 100, 1) : 0;

        // Average session duration (simplified - time between first and last page in session)
        $avgDurationQueryString = "
            SELECT AVG(TIMESTAMPDIFF(SECOND, first_page, last_page)) as avg_duration
            FROM (
                SELECT
                    session_id,
                    MIN(visit_time) as first_page,
                    MAX(visit_time) as last_page
                FROM {$this->table}
                WHERE visit_time BETWEEN '$startDateStr' AND '$endDateStr'
                GROUP BY session_id
                HAVING COUNT(*) > 1
            ) sessions
        ";
        $avgRow = $this->db()->query($avgDurationQueryString)->first();
        $avgDuration = $avgRow ? (float) ($avgRow->avg_duration ?? 0) : 0.0;

        return [
            "unique_visitors" => $uniqueVisitors,
            "total_visits" => $totalVisits,
            "pageviews" => $pageviews,
            "pages_per_visit" => $pagesPerVisit,
            "bounce_rate" => $bounceRate,
            "avg_duration" => round($avgDuration, 1),
        ];
    }

    /**
     * Get lifetime stats
     *
     * @return array{
     *     unique_visitors: int,
     *     total_visits: int,
     *     pageviews: int,
     *     days_tracking: int,
     *     avg_visitors_per_day: float,
     *     avg_visits_per_day: float,
     *     avg_pageviews_per_day: float,
     *     first_visit: string,
     *     last_visit: string|null
     * }
     */
    public function getLifetimeStats(): array
    {
        // Basic counts for all time
        $queryString = "
            SELECT
                COUNT(DISTINCT visitor_id) as unique_visitors,
                COUNT(DISTINCT session_id) as total_visits,
                COUNT(*) as pageviews,
                MIN(visit_time) as first_visit,
                MAX(visit_time) as last_visit
            FROM {$this->table}
        ";
        $basic = $this->db()->query($queryString)->first();

        if (!$basic) {
            return [
                "unique_visitors" => 0,
                "total_visits" => 0,
                "pageviews" => 0,
                "days_tracking" => 0,
                "avg_visitors_per_day" => 0.0,
                "avg_visits_per_day" => 0.0,
                "avg_pageviews_per_day" => 0.0,
                "first_visit" => "",
                "last_visit" => null,
            ];
        }

        $uniqueVisitors = (int) $basic->unique_visitors;
        $totalVisits = (int) $basic->total_visits;
        $pageviews = (int) $basic->pageviews;

        // Calculate days since the first visit
        $firstVisit = Carbon::parse((string) $basic->first_visit);
        $now = Carbon::now();
        $daysSinceStart = (int) $firstVisit->diffInDays($now) + 1; // +1 to include today

        return [
            "unique_visitors" => $uniqueVisitors,
            "total_visits" => $totalVisits,
            "pageviews" => $pageviews,
            "days_tracking" => $daysSinceStart,
            "avg_visitors_per_day" => $daysSinceStart > 0 ? round($uniqueVisitors / $daysSinceStart, 1) : 0,
            "avg_visits_per_day" => $daysSinceStart > 0 ? round($totalVisits / $daysSinceStart, 1) : 0,
            "avg_pageviews_per_day" => $daysSinceStart > 0 ? round($pageviews / $daysSinceStart, 1) : 0,
            "first_visit" => $firstVisit->toDateTimeString(),
            "last_visit" => $basic->last_visit ? Carbon::parse((string) $basic->last_visit)->toDateTimeString() : null,
        ];
    }

    /**
     * Calculate change
     *
     * @param integer|float $old
     * @param integer|float $new
     * @return float
     */
    private function _calculateChange(int|float $old, int|float $new): float
    {
        // Handle a special case: no previous value
        if ($old == 0) {
            return $new > 0 ? 100.0 : 0.0;
        }

        // Calculate percentage change
        $difference = $new - $old;
        $percentChange = ($difference / $old) * 100;

        return round($percentChange, 1);
    }

    /**
     * Get overview stats
     *
     * @return array<string, mixed>|false
     */
    public function getOverviewStats(): array|bool
    {
        if (
            !$this->_currentPeriodStart ||
            !$this->_currentPeriodEnd ||
            !$this->_previousPeriodStart ||
            !$this->_previousPeriodEnd
        ) {
            return false;
        }

        $current = $this->_getPeriodStats($this->_currentPeriodStart, $this->_currentPeriodEnd);
        $previous = $this->_getPeriodStats($this->_previousPeriodStart, $this->_previousPeriodEnd);

        return [
            "current" => $current,
            "previous" => $previous,
            "changes" => [
                "unique_visitors" => $this->_calculateChange($previous["unique_visitors"], $current["unique_visitors"]),
                "total_visits" => $this->_calculateChange($previous["total_visits"], $current["total_visits"]),
                "pageviews" => $this->_calculateChange($previous["pageviews"], $current["pageviews"]),
                "bounce_rate" => $this->_calculateChange($previous["bounce_rate"], $current["bounce_rate"]),
                "avg_duration" => $this->_calculateChange($previous["avg_duration"], $current["avg_duration"]),
                "pages_per_visit" => $this->_calculateChange($previous["pages_per_visit"], $current["pages_per_visit"]),
            ],
            "start_date" => $this->_currentPeriodStart->toDateTimeString(),
            "end_date" => $this->_currentPeriodEnd->toDateTimeString(),
        ];
    }

    /**
     * Get top pages
     *
     * @param int $limit
     * @return array{data: array<int|string, mixed>, start_date: string|null, end_date: string|null}
     */
    public function getTopPages(int $limit = 10): array
    {
        $queryString = "
            SELECT
                page_url,
                COUNT(*) as pageviews,
                COUNT(DISTINCT visitor_id) as unique_visitors
            FROM {$this->table}
            {$this->_getVisitTimeCondition()}
            GROUP BY page_url
            ORDER BY pageviews DESC
            LIMIT $limit
        ";

        $data = $this->db()->query($queryString)->get();

        return [
            "data" => $data,
            "start_date" => $this->_currentPeriodStart?->toDateTimeString(),
            "end_date" => $this->_currentPeriodEnd?->toDateTimeString(),
        ];
    }

    /**
     * Get top sources
     *
     * @param int $limit
     * @return array{data: array<int|string, mixed>, start_date: string|null, end_date: string|null}
     */
    public function getTopSources(int $limit = 10): array
    {
        $queryString = "
            SELECT
                CASE
                    WHEN referrer = '' OR referrer IS NULL THEN 'Direct'
                    WHEN referrer LIKE '%google%' THEN 'Google'
                    WHEN referrer LIKE '%facebook%' THEN 'Facebook'
                    WHEN referrer LIKE '%twitter%' THEN 'Twitter'
                    ELSE SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '/', 3), '//', -1)
                END as source,
                COUNT(*) as visits,
                COUNT(DISTINCT visitor_id) as unique_visitors
            FROM {$this->table}
            {$this->_getVisitTimeCondition()}
            GROUP BY source
            ORDER BY visits DESC
            LIMIT $limit
        ";

        $data = $this->db()->query($queryString)->get();

        return [
            "data" => $data,
            "start_date" => $this->_currentPeriodStart?->toDateTimeString(),
            "end_date" => $this->_currentPeriodEnd?->toDateTimeString(),
        ];
    }

    /**
     * Get location stats
     *
     * @param int $limit
     * @return array{data: array<int|string, mixed>, start_date: string|null, end_date: string|null}
     */
    public function getLocationStats(int $limit = 10): array
    {
        $queryString = "
            SELECT
                country,
                COUNT(*) as pageviews,
                COUNT(DISTINCT visitor_id) as unique_visitors,
                COUNT(DISTINCT session_id) as visits
            FROM {$this->table}
            {$this->_getVisitTimeCondition()}
            GROUP BY country
            ORDER BY pageviews DESC
            LIMIT $limit
        ";

        $data = $this->db()->query($queryString)->get();

        return [
            "data" => $data,
            "start_date" => $this->_currentPeriodStart?->toDateTimeString(),
            "end_date" => $this->_currentPeriodEnd?->toDateTimeString(),
        ];
    }

    /**
     * Get device stats
     *
     * @param string $deviceType
     * @return array{data: array<int|string, mixed>, start_date: string|null, end_date: string|null}
     */
    public function getDeviceStats(string $deviceType = ""): array
    {
        $columnName = match ($deviceType) {
            "size" => "device",
            "os" => "os",
            default => "browser",
        };

        $queryString = "
            SELECT
                $columnName,
                COUNT(*) as pageviews,
                COUNT(DISTINCT visitor_id) as unique_visitors
            FROM {$this->table}
            {$this->_getVisitTimeCondition()}
            GROUP BY $columnName
            ORDER BY pageviews DESC
        ";

        $data = $this->db()->query($queryString)->get();

        return [
            "data" => $data,
            "start_date" => $this->_currentPeriodStart?->toDateTimeString(),
            "end_date" => $this->_currentPeriodEnd?->toDateTimeString(),
        ];
    }

    /**
     * Get daily trends
     *
     * @return array{data: array<int|string, mixed>, start_date: string|null, end_date: string|null}
     */
    public function getDailyTrends(): array
    {
        $queryString = "
            SELECT
                DATE(visit_time) as date,
                COUNT(*) as pageviews,
                COUNT(DISTINCT visitor_id) as unique_visitors,
                COUNT(DISTINCT session_id) as visits
            FROM {$this->table}
            {$this->_getVisitTimeCondition()}
            GROUP BY DATE(visit_time)
            ORDER BY date
        ";

        $data = $this->db()->query($queryString)->get();

        return [
            "data" => $data,
            "start_date" => $this->_currentPeriodStart?->toDateTimeString(),
            "end_date" => $this->_currentPeriodEnd?->toDateTimeString(),
        ];
    }

    /**
     * Get visit time condition query string
     *
     * @return string
     */
    private function _getVisitTimeCondition(): string
    {
        if (!$this->_currentPeriodStart || !$this->_currentPeriodEnd) {
            return "";
        }

        return " WHERE visit_time BETWEEN '{$this->_currentPeriodStart->toDateTimeString()}' AND '{$this->_currentPeriodEnd->toDateTimeString()}'";
    }

    /**
     * Get period name
     *
     * @return array{
     *     start: string|null,
     *     end: string|null,
     *     label: string|null,
     *     name: string
     * }
     */
    public function getPeriodName(): array
    {
        if (!$this->_currentPeriodStart || !$this->_currentPeriodEnd) {
            return [
                "start" => null,
                "end" => null,
                "label" => null,
                "name" => $this->_periodName,
            ];
        }

        return [
            "start" => $this->_currentPeriodStart->format("M j, Y"),
            "end" => $this->_currentPeriodEnd->format("M j, Y"),
            "label" => $this->_currentPeriodStart->format("M j") . " - " . $this->_currentPeriodEnd->format("M j, Y"),
            "name" => $this->_periodName,
        ];
    }

    /**
     * Get hourly stats for a day
     *
     * @param Carbon|null $date
     * @return array{data: array<int|string, mixed>, date: string}
     */
    // $analytics->getHourlyTrends(Carbon::yesterday());
    public function getHourlyTrends(?Carbon $date = null): array
    {
        $date ??= Carbon::today();

        $queryString = "
            SELECT
                HOUR(visit_time) as hour,
                COUNT(*) as pageviews,
                COUNT(DISTINCT visitor_id) as unique_visitors,
                COUNT(DISTINCT session_id) as visits
            FROM {$this->table}
            WHERE DATE(visit_time) = '{$date->toDateString()}'
            GROUP BY HOUR(visit_time)
            ORDER BY hour
        ";

        $data = $this->db()->query($queryString)->get();

        return [
            "data" => $data,
            "date" => $date->toDateTimeString(),
        ];
    }
}
