<?php
namespace App\Services\Admin;

use App\Core\Env;
use App\Core\Log;
use App\Models\Admin\AdminLoginAttempt;
use Psr\Log\LoggerInterface;

/**
 * IP and email brute-force guard with database and PSR-3 audit logging.
 */
class AdminLoginGuard
{
    public const DEFAULT_MAX_EMAIL_ATTEMPTS = 5;
    public const DEFAULT_MAX_IP_ATTEMPTS = 10;
    public const DEFAULT_WINDOW_SECONDS = 900;
    public const DEFAULT_LOCKOUT_SECONDS = 900;
    public const DEFAULT_RETENTION_DAYS = 30;

    private AdminLoginAttemptStoreInterface $_store;
    private ?LoggerInterface $_logger;
    private int $_maxEmailAttempts;
    private int $_maxIpAttempts;
    private int $_windowSeconds;
    private int $_lockoutSeconds;
    private int $_retentionDays;

    /**
     * Frozen clock for tests (null means use time()).
     *
     * @var int|null
     */
    private static ?int $_nowOverride = null;

    /**
     * Create a login guard with optional store, logger, and threshold overrides.
     *
     * @param AdminLoginAttemptStoreInterface|null $store Attempt persistence store.
     * @param LoggerInterface|null $logger Optional PSR-3 logger (falls back to App\Core\Log).
     * @param int|null $maxEmailAttempts Max failures per email within window.
     * @param int|null $maxIpAttempts Max failures per IP within window.
     * @param int|null $windowSeconds Rolling window length in seconds.
     * @param int|null $lockoutSeconds Lockout duration in seconds.
     * @param int|null $retentionDays Retention days before pruning old rows.
     */
    public function __construct(
        ?AdminLoginAttemptStoreInterface $store = null,
        ?LoggerInterface $logger = null,
        ?int $maxEmailAttempts = null,
        ?int $maxIpAttempts = null,
        ?int $windowSeconds = null,
        ?int $lockoutSeconds = null,
        ?int $retentionDays = null
    ) {
        $this->_store = $store ?? new AdminLoginAttempt();
        $this->_logger = $logger;
        $this->_maxEmailAttempts = $maxEmailAttempts ?? $this->_envPositiveInt('ADMIN_LOGIN_MAX_ATTEMPTS', self::DEFAULT_MAX_EMAIL_ATTEMPTS);
        $this->_maxIpAttempts = $maxIpAttempts ?? $this->_envPositiveInt('ADMIN_LOGIN_IP_MAX_ATTEMPTS', self::DEFAULT_MAX_IP_ATTEMPTS);
        $this->_windowSeconds = $windowSeconds ?? $this->_envPositiveInt('ADMIN_LOGIN_WINDOW_SECONDS', self::DEFAULT_WINDOW_SECONDS);
        $this->_lockoutSeconds = $lockoutSeconds ?? $this->_envPositiveInt('ADMIN_LOGIN_LOCKOUT_SECONDS', self::DEFAULT_LOCKOUT_SECONDS);
        $this->_retentionDays = $retentionDays ?? $this->_envPositiveInt('ADMIN_LOGIN_RETENTION_DAYS', self::DEFAULT_RETENTION_DAYS);
    }

    /**
     * Override the current Unix timestamp for deterministic tests.
     *
     * @param int|null $now Unix timestamp or null to restore system time.
     * @return void
     */
    public static function setNowForTests(?int $now): void
    {
        self::$_nowOverride = $now;
    }

    /**
     * Check whether the given IP or email is currently locked out.
     *
     * @param string $ipAddress Client IP address.
     * @param string $email Raw or normalized email address.
     * @return bool True when either IP or email bucket is locked.
     */
    public function isLocked(string $ipAddress, string $email): bool
    {
        return $this->retryAfterSeconds($ipAddress, $email) > 0;
    }

    /**
     * Calculate remaining lockout seconds across IP and email buckets.
     *
     * @param string $ipAddress Client IP address.
     * @param string $email Raw or normalized email address.
     * @return int Seconds remaining until unlock (0 when not locked).
     */
    public function retryAfterSeconds(string $ipAddress, string $email): int
    {
        $now = self::_now();
        $lookbackSince = date('Y-m-d H:i:s', $now - $this->_windowSeconds - $this->_lockoutSeconds);
        $ip = $this->_sanitizeIp($ipAddress);
        $normalizedEmail = $this->_normalizeEmail($email);

        $ipRemaining = 0;

        if ($ip !== '') {
            $ipStats = $this->_store->getFailureWindowStatsByIp($ip, $lookbackSince, $this->_windowSeconds);

            if ($ipStats['count'] >= $this->_maxIpAttempts && $ipStats['latest_at'] !== null) {
                $ipRemaining = $this->_remainingLockoutSeconds($ipStats['latest_at'], $now);
            }
        }

        $emailRemaining = 0;

        if ($normalizedEmail !== '') {
            $emailStats = $this->_store->getFailureWindowStatsByEmail($normalizedEmail, $lookbackSince, $this->_windowSeconds);

            if ($emailStats['count'] >= $this->_maxEmailAttempts && $emailStats['latest_at'] !== null) {
                $emailRemaining = $this->_remainingLockoutSeconds($emailStats['latest_at'], $now);
            }
        }

        return max($ipRemaining, $emailRemaining);
    }

    /**
     * Record a failed login attempt and emit a warning audit log.
     *
     * @param string $ipAddress Client IP address.
     * @param string $email Raw or normalized email address.
     * @param string|null $userAgent Client user-agent header.
     * @param string $reason Failure reason code.
     * @return void
     */
    public function recordFailure(
        string $ipAddress,
        string $email,
        ?string $userAgent = null,
        string $reason = 'invalid_credentials'
    ): void {
        $now = self::_now();
        $ip = $this->_sanitizeIp($ipAddress);
        $normalizedEmail = $this->_normalizeEmail($email);
        $cleanAgent = $this->_sanitizeUserAgent($userAgent);
        $cleanReason = $this->_sanitizeReason($reason);

        $this->_store->record(
            $normalizedEmail,
            $ip,
            $cleanAgent,
            'failed',
            $cleanReason,
            date('Y-m-d H:i:s', $now)
        );

        $retryAfter = $this->retryAfterSeconds($ip, $normalizedEmail);

        $this->_logWarning('admin login failed', [
            'ip' => $ip,
            'email' => $normalizedEmail,
            'reason' => $cleanReason,
            'retry_after' => $retryAfter,
            'user_agent' => $cleanAgent,
        ]);
    }

    /**
     * Record a blocked attempt during an active lockout and emit a warning log.
     *
     * @param string $ipAddress Client IP address.
     * @param string $email Raw or normalized email address.
     * @param string|null $userAgent Client user-agent header.
     * @param int $retryAfter Remaining lockout seconds.
     * @return void
     */
    public function recordLocked(
        string $ipAddress,
        string $email,
        ?string $userAgent = null,
        int $retryAfter = 0
    ): void {
        $now = self::_now();
        $ip = $this->_sanitizeIp($ipAddress);
        $normalizedEmail = $this->_normalizeEmail($email);
        $cleanAgent = $this->_sanitizeUserAgent($userAgent);

        $this->_store->record(
            $normalizedEmail,
            $ip,
            $cleanAgent,
            'locked',
            'rate_limited',
            date('Y-m-d H:i:s', $now)
        );

        $this->_logWarning('admin login locked', [
            'ip' => $ip,
            'email' => $normalizedEmail,
            'reason' => 'rate_limited',
            'retry_after' => max(0, $retryAfter),
            'user_agent' => $cleanAgent,
        ]);
    }

    /**
     * Record a successful login, reset active failure window, and prune old rows.
     *
     * @param string $ipAddress Client IP address.
     * @param string $email Raw or normalized email address.
     * @param string|null $userAgent Client user-agent header.
     * @return void
     */
    public function recordSuccess(string $ipAddress, string $email, ?string $userAgent = null): void
    {
        $now = self::_now();
        $ip = $this->_sanitizeIp($ipAddress);
        $normalizedEmail = $this->_normalizeEmail($email);
        $cleanAgent = $this->_sanitizeUserAgent($userAgent);

        $this->_store->record(
            $normalizedEmail,
            $ip,
            $cleanAgent,
            'success',
            'authenticated',
            date('Y-m-d H:i:s', $now)
        );

        $this->_logInfo('admin login succeeded', [
            'ip' => $ip,
            'email' => $normalizedEmail,
            'user_agent' => $cleanAgent,
        ]);

        $this->pruneExpired();
    }

    /**
     * Delete attempt records older than the configured retention period.
     *
     * @return int Number of pruned rows.
     */
    public function pruneExpired(): int
    {
        $cutoff = date('Y-m-d H:i:s', self::_now() - ($this->_retentionDays * 86400));

        return $this->_store->pruneOlderThan($cutoff);
    }

    /**
     * Compute remaining lockout seconds from a latest failure timestamp.
     *
     * @param string $latestAt Latest failure timestamp ('Y-m-d H:i:s').
     * @param int $now Current Unix timestamp.
     * @return int Remaining seconds (0 if expired).
     */
    private function _remainingLockoutSeconds(string $latestAt, int $now): int
    {
        $latestTs = strtotime($latestAt);

        if ($latestTs === false) {
            return 0;
        }

        return max(0, ($latestTs + $this->_lockoutSeconds) - $now);
    }

    /**
     * Read a positive integer from environment or fall back to default.
     *
     * @param string $key Environment variable name.
     * @param int $default Fallback positive integer.
     * @return int Resolved positive integer.
     */
    private function _envPositiveInt(string $key, int $default): int
    {
        $raw = Env::get($key);

        if ($raw === null || trim($raw) === '') {
            return $default;
        }

        $value = filter_var(trim($raw), FILTER_VALIDATE_INT);

        if ($value === false || $value <= 0) {
            return $default;
        }

        return $value;
    }

    /**
     * Normalize email to lowercase trimmed ASCII-safe form within 150 characters.
     *
     * @param string $email Raw email input.
     * @return string Sanitized normalized email.
     */
    private function _normalizeEmail(string $email): string
    {
        $clean = str_replace(["\r", "\n", "\0"], '', strtolower(trim($email)));

        return substr($clean, 0, 150);
    }

    /**
     * Sanitize IP address to single-line string within 45 characters.
     *
     * @param string $ipAddress Raw IP address.
     * @return string Sanitized IP address.
     */
    private function _sanitizeIp(string $ipAddress): string
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($ipAddress));

        return substr($clean, 0, 45);
    }

    /**
     * Sanitize user-agent string by stripping control characters and truncating to 500 chars.
     *
     * @param string|null $userAgent Raw user-agent header.
     * @return string|null Sanitized user-agent or null.
     */
    private function _sanitizeUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        $clean = str_replace(["\r", "\n", "\0"], ' ', trim($userAgent));

        return $clean === '' ? null : substr($clean, 0, 500);
    }

    /**
     * Sanitize reason code to single-line string within 100 characters.
     *
     * @param string $reason Raw reason string.
     * @return string Sanitized reason string.
     */
    private function _sanitizeReason(string $reason): string
    {
        $clean = str_replace(["\r", "\n", "\0"], '', trim($reason));

        return substr($clean, 0, 100);
    }

    /**
     * Emit a warning log entry via injected logger or shared Log facade.
     *
     * @param string $message Log message.
     * @param array<string, mixed> $context Structured log context.
     * @return void
     */
    private function _logWarning(string $message, array $context): void
    {
        if ($this->_logger !== null) {
            $this->_logger->warning($message, $context);
            return;
        }

        Log::warning($message, $context);
    }

    /**
     * Emit an info log entry via injected logger or shared Log facade.
     *
     * @param string $message Log message.
     * @param array<string, mixed> $context Structured log context.
     * @return void
     */
    private function _logInfo(string $message, array $context): void
    {
        if ($this->_logger !== null) {
            $this->_logger->info($message, $context);
            return;
        }

        Log::info($message, $context);
    }

    /**
     * Return current Unix timestamp or frozen test timestamp.
     *
     * @return int Unix timestamp.
     */
    private static function _now(): int
    {
        return self::$_nowOverride ?? time();
    }
}
