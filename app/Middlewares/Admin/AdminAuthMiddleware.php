<?php
namespace App\Middlewares\Admin;

use App\Core\ApiResponseTransformer;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Log;
use App\Core\Request as AppRequest;
use App\Core\Response as AppResponse;
use App\Core\Session;
use App\Core\Storage;
use App\Models\Admin\AdminUser;
use App\Support\Url;
use Roolith\Route\Interfaces\NextMiddlewareInterface;
use Roolith\Route\Request;
use Roolith\Route\Response as VendorResponse;

/**
 * Hardened admin authentication, idle-timeout, and cache-control middleware.
 */
class AdminAuthMiddleware implements NextMiddlewareInterface
{
    public const DEFAULT_IDLE_TIMEOUT_SECONDS = 1800;

    /**
     * Callable resolving the current admin user.
     *
     * @var callable(): (object|bool)
     */
    private $_userResolver;

    private int $_idleTimeoutSeconds;

    /**
     * Frozen clock for tests (null means use time()).
     *
     * @var int|null
     */
    private static ?int $_nowOverride = null;

    /**
     * Create admin auth middleware with optional test seams.
     *
     * @param callable|null $userResolver Resolver returning current user object or false.
     * @param int|null $idleTimeoutSeconds Idle session timeout in seconds.
     */
    public function __construct(?callable $userResolver = null, ?int $idleTimeoutSeconds = null)
    {
        $this->_userResolver = $userResolver ?? static fn(): object|bool => AdminUser::current();
        $this->_idleTimeoutSeconds = $idleTimeoutSeconds ?? $this->_resolveIdleTimeout();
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
     * Validate admin session, user existence, idle timeout, and attach no-store headers.
     *
     * @param Request $request Current router request.
     * @param callable $next Next middleware or route handler.
     * @return mixed Response or controller result.
     */
    public function process(Request $request, callable $next): mixed
    {
        Session::start();

        $sessionEmail = Storage::getSession(APP_ADMIN_SESSION_KEY);

        if (!is_string($sessionEmail) || trim($sessionEmail) === '') {
            $this->_clearAdminSession(false);

            return $this->_unauthenticatedResponse();
        }

        $now = self::_now();
        $lastActivity = Storage::getSession(AdminUser::LAST_ACTIVITY_SESSION_KEY);

        if (is_numeric($lastActivity) && ($now - (int) $lastActivity) > $this->_idleTimeoutSeconds) {
            $this->_clearAdminSession(true);
            Log::info('admin session expired', [
                'email' => strtolower(trim($sessionEmail)),
                'ip' => getIpAddress(),
            ]);

            return $this->_unauthenticatedResponse();
        }

        $user = ($this->_userResolver)();

        if (!is_object($user)) {
            $this->_clearAdminSession(true);

            return $this->_unauthenticatedResponse();
        }

        Storage::setSession(AdminUser::LAST_ACTIVITY_SESSION_KEY, $now);

        $result = $next($request);

        return $this->_applyNoStoreHeaders($result);
    }

    /**
     * Return 401 JSON for AJAX requests or 303 redirect to login for browser requests.
     *
     * @return AppResponse|VendorResponse
     */
    private function _unauthenticatedResponse(): AppResponse|VendorResponse
    {
        if (AppRequest::ajax()) {
            $response = ApiResponseTransformer::errorResponse(null, 'Unauthenticated', 401);

            return $response->withHeaders($this->_noStoreHeaders());
        }

        $this->_emitNoStoreHeaders();

        $target = Url::route('admin.auth.login');
        $redirect = new VendorResponse();
        $redirect->setStatusCode(303);
        $redirect->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $redirect->setHeader('Pragma', 'no-cache');
        $redirect->redirect($target);

        return $redirect;
    }

    /**
     * Clear admin session keys and optionally regenerate session and CSRF token.
     *
     * @param bool $regenerate Whether to regenerate session ID and rotate CSRF token.
     * @return void
     */
    private function _clearAdminSession(bool $regenerate): void
    {
        Storage::deleteSession(APP_ADMIN_SESSION_KEY);
        Storage::deleteSession(AdminUser::LAST_ACTIVITY_SESSION_KEY);

        if ($regenerate) {
            Session::regenerate(true);
            Csrf::rotate();
        }
    }

    /**
     * Attach no-store cache headers to response objects and emit HTTP headers when possible.
     *
     * @param mixed $result Controller or middleware return value.
     * @return mixed Original or header-enriched result.
     */
    private function _applyNoStoreHeaders(mixed $result): mixed
    {
        $this->_emitNoStoreHeaders();

        if ($result instanceof AppResponse) {
            return $result->withHeaders($this->_noStoreHeaders());
        }

        if ($result instanceof VendorResponse) {
            foreach ($this->_noStoreHeaders() as $name => $value) {
                $result->setHeader($name, $value);
            }

            return $result;
        }

        return $result;
    }

    /**
     * Emit no-store headers via PHP header() when headers have not yet been sent.
     *
     * @return void
     */
    private function _emitNoStoreHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        foreach ($this->_noStoreHeaders() as $name => $value) {
            header("{$name}: {$value}");
        }
    }

    /**
     * Return standard non-cacheable admin response headers.
     *
     * @return array<string, string>
     */
    private function _noStoreHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ];
    }

    /**
     * Resolve configured idle timeout or fall back to 1800 seconds.
     *
     * @return int Positive timeout in seconds.
     */
    private function _resolveIdleTimeout(): int
    {
        $raw = Env::get('ADMIN_SESSION_IDLE_TIMEOUT');

        if ($raw === null || trim($raw) === '') {
            return self::DEFAULT_IDLE_TIMEOUT_SECONDS;
        }

        $value = filter_var(trim($raw), FILTER_VALIDATE_INT);

        if ($value === false || $value <= 0) {
            return self::DEFAULT_IDLE_TIMEOUT_SECONDS;
        }

        return $value;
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
