<?php
namespace App\Models\Admin;

use App\Models\Model;
use App\Services\Admin\AdminLoginAttemptStoreInterface;
use Roolith\Store\Interfaces\PaginatorInterface;

/**
 * Model for querying and recording admin login attempts.
 */
class AdminLoginAttempt extends Model implements AdminLoginAttemptStoreInterface
{
    protected string $table = 'admin_login_attempts';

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
        $payload = [
            'email' => $email,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'status' => $status,
            'reason' => $reason,
        ];

        if ($createdAt !== null) {
            $payload['created_at'] = $createdAt;
        }

        $result = $this->getOrm()->insert($payload);

        return $result->success();
    }

    /**
     * @inheritDoc
     */
    public function getFailureWindowStatsByIp(string $ipAddress, string $lookbackSince, int $windowSeconds): array
    {
        return $this->_getFailureWindowStats('ip_address', $ipAddress, $lookbackSince, $windowSeconds);
    }

    /**
     * @inheritDoc
     */
    public function getFailureWindowStatsByEmail(string $email, string $lookbackSince, int $windowSeconds): array
    {
        return $this->_getFailureWindowStats('email', $email, $lookbackSince, $windowSeconds);
    }

    /**
     * @inheritDoc
     */
    public function pruneOlderThan(string $cutoffDateTime): int
    {
        $rows = $this->getOrm()
            ->where('created_at', '<', $cutoffDateTime)
            ->pluck(['id']);

        if ($rows === []) {
            return 0;
        }

        $ids = [];
        foreach ($rows as $row) {
            if (is_object($row) && isset($row->id)) {
                $ids[] = (int) $row->id;
            }
        }

        if ($ids === []) {
            return 0;
        }

        $deleted = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $deleted += $this->getOrm()->delete(['id' => $chunk])->affectedRow();
        }

        return $deleted;
    }

    /**
     * Get recent failed/locked attempt summary for the admin dashboard.
     *
     * @param string $since24h Cutoff timestamp for 24-hour count.
     * @param string $since7d Cutoff timestamp for 7-day count.
     * @return array{failed_24h: int, failed_7d: int, latest: object|null} Summary counts and latest record.
     */
    public function getRecentSummary(string $since24h, string $since7d): array
    {
        $failed24h = count(
            $this->getOrm()
                ->where('status', 'IN', ['failed', 'locked'])
                ->where('created_at', '>=', $since24h)
                ->pluck(['id'])
        );
        $failed7d = count(
            $this->getOrm()
                ->where('status', 'IN', ['failed', 'locked'])
                ->where('created_at', '>=', $since7d)
                ->pluck(['id'])
        );
        $latest = $this->getOrm()
            ->where('status', 'IN', ['failed', 'locked'])
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->select(['field' => ['email', 'ip_address', 'status', 'reason', 'created_at']])
            ->first();

        return [
            'failed_24h' => $failed24h,
            'failed_7d' => $failed7d,
            'latest' => is_object($latest) ? $latest : null,
        ];
    }

    /**
     * Paginate login attempt records with optional status filtering.
     *
     * @param string $status Filter status ('all', 'failed', 'locked', or 'success').
     * @param int $perPage Items per page.
     * @param string $pageUrl Base URL for pagination links.
     * @return array{pagination: PaginatorInterface, total: int} Paginator and total matching count.
     */
    public function paginateByStatus(string $status, int $perPage, string $pageUrl): array
    {
        $allowedStatuses = ['failed', 'locked', 'success'];
        $hasStatusFilter = in_array($status, $allowedStatuses, true);

        $countOrm = $this->getOrm();
        if ($hasStatusFilter) {
            $countOrm->where('status', $status);
        }
        $total = count($countOrm->pluck(['id']));

        $queryOrm = $this->getOrm();
        if ($hasStatusFilter) {
            $queryOrm->where('status', $status);
        }
        $pagination = $queryOrm
            ->orderBy('id', 'DESC')
            ->paginate([
                'perPage' => $perPage,
                'total' => $total,
                'pageUrl' => $pageUrl,
            ]);

        return [
            'pagination' => $pagination,
            'total' => $total,
        ];
    }

    /**
     * Compute failure count anchored to the latest failure timestamp after the last success.
     *
     * @param string $column Column name ('ip_address' or 'email').
     * @param string $value Column value.
     * @param string $lookbackSince Earliest timestamp to consider ('Y-m-d H:i:s').
     * @param int $windowSeconds Rolling window length in seconds.
     * @return array{count: int, latest_at: string|null} Failure count and latest timestamp.
     */
    private function _getFailureWindowStats(
        string $column,
        string $value,
        string $lookbackSince,
        int $windowSeconds
    ): array {
        $lastSuccessRow = $this->getOrm()
            ->where($column, $value)
            ->where('status', 'success')
            ->where('created_at', '>=', $lookbackSince)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->select(['field' => ['id']])
            ->first();
        $lastSuccessId = is_object($lastSuccessRow) && isset($lastSuccessRow->id)
            ? (int) $lastSuccessRow->id
            : 0;

        $latestRow = $this->getOrm()
            ->where($column, $value)
            ->where('status', 'failed')
            ->where('created_at', '>=', $lookbackSince)
            ->where('id', '>', $lastSuccessId)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->select(['field' => ['created_at']])
            ->first();
        $latestAt = is_object($latestRow) && isset($latestRow->created_at) && is_string($latestRow->created_at)
            ? $latestRow->created_at
            : null;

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
        $count = count(
            $this->getOrm()
                ->where($column, $value)
                ->where('status', 'failed')
                ->where('created_at', '>=', $windowStart)
                ->where('created_at', '<=', $latestAt)
                ->where('id', '>', $lastSuccessId)
                ->pluck(['id'])
        );

        return [
            'count' => $count,
            'latest_at' => $latestAt,
        ];
    }
}
