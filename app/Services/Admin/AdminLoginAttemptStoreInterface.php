<?php
namespace App\Services\Admin;

/**
 * Persistence contract for recording and querying admin login attempts.
 */
interface AdminLoginAttemptStoreInterface
{
    /**
     * Record a login attempt event.
     *
     * @param string $email Normalized email address.
     * @param string $ipAddress Client IP address.
     * @param string|null $userAgent Client user-agent string.
     * @param string $status Attempt status ('failed', 'locked', or 'success').
     * @param string|null $reason Optional reason code.
     * @param string|null $createdAt Optional timestamp ('Y-m-d H:i:s').
     * @return bool True when persisted.
     */
    public function record(
        string $email,
        string $ipAddress,
        ?string $userAgent,
        string $status,
        ?string $reason = null,
        ?string $createdAt = null
    ): bool;

    /**
     * Get failure count in [latest_at - windowSeconds, latest_at] and latest timestamp after last success.
     *
     * @param string $ipAddress Client IP address.
     * @param string $lookbackSince Earliest timestamp to consider ('Y-m-d H:i:s').
     * @param int $windowSeconds Rolling window length in seconds anchored to latest failure.
     * @return array{count: int, latest_at: string|null} Failure count and latest timestamp.
     */
    public function getFailureWindowStatsByIp(string $ipAddress, string $lookbackSince, int $windowSeconds): array;

    /**
     * Get failure count in [latest_at - windowSeconds, latest_at] and latest timestamp after last success.
     *
     * @param string $email Normalized email address.
     * @param string $lookbackSince Earliest timestamp to consider ('Y-m-d H:i:s').
     * @param int $windowSeconds Rolling window length in seconds anchored to latest failure.
     * @return array{count: int, latest_at: string|null} Failure count and latest timestamp.
     */
    public function getFailureWindowStatsByEmail(string $email, string $lookbackSince, int $windowSeconds): array;

    /**
     * Delete attempt records older than the cutoff timestamp.
     *
     * @param string $cutoffDateTime Cutoff timestamp ('Y-m-d H:i:s').
     * @return int Number of deleted rows.
     */
    public function pruneOlderThan(string $cutoffDateTime): int;
}
