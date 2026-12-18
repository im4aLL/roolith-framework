<?php

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Csrf;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Rules;
use App\Core\Session;
use App\Core\Storage;
use App\Core\Validator;
use App\Models\Admin\AdminUser;
use App\Services\Admin\AdminLoginGuard;

/**
 * Handles admin authentication, login throttling, logout, and password updates.
 */
class AdminAuthController extends AdminBaseController
{
    private AdminUser $user;
    private Validator $validator;
    private AdminLoginGuard $_loginGuard;

    /**
     * Callable resolving the currently authenticated admin user.
     *
     * @var callable(): (object|bool)
     */
    private $_currentUserResolver;

    /**
     * Callable persisting a new password hash for a user ID.
     *
     * @var callable(int|string, string): bool
     */
    private $_passwordUpdater;

    private string $_changePassErrorMessageKey = 'change_pass_error';
    private string $_changePassMsgKey = 'change_pass_msg';

    /**
     * Initialize admin auth controller with user model, validator, and optional test seams.
     *
     * @param AdminUser $adminUser
     * @param Validator $validator
     * @param AdminLoginGuard|null $loginGuard
     * @param callable|null $currentUserResolver
     * @param callable|null $passwordUpdater
     */
    public function __construct(
        AdminUser $adminUser,
        Validator $validator,
        ?AdminLoginGuard $loginGuard = null,
        ?callable $currentUserResolver = null,
        ?callable $passwordUpdater = null
    ) {
        parent::__construct();

        $this->user = $adminUser;
        $this->validator = $validator;
        $this->_loginGuard = $loginGuard ?? new AdminLoginGuard();
        $this->_currentUserResolver = $currentUserResolver ?? static fn(): object|bool => AdminUser::current();
        $this->_passwordUpdater = $passwordUpdater ?? static fn(int|string $id, string $hash): bool => AdminUser::orm()
            ->update(['password' => $hash], ['id' => $id])
            ->success();
    }

    /**
     * Show the login form without running authenticated dashboard queries.
     *
     * @return string|Response
     */
    public function login(): string|Response
    {
        // if user already logged in
        if (Storage::hasSession(APP_ADMIN_SESSION_KEY)) {
            return redirectToRoute('admin.home');
        }

        $errors = Storage::getTemp('login_error');

        $data = [
            'title' => 'Roolith Admin',
        ];

        if ($errors) {
            $data['error_message'] = 'Nope. That’s not the dynamic duo we’re looking for.';
        }

        $html = Controller::view('admin/admin-login', $data);

        return Response::html($html, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Verify user credentials with IP and email brute-force protection.
     *
     * @return string|Response
     */
    public function verifyCredential(): string|Response
    {
        $rawEmail = Request::input('email', '');
        $rawPassword = Request::input('password', '');
        $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
        $password = is_string($rawPassword) ? $rawPassword : '';
        $ip = getIpAddress();
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT'])
            ? $_SERVER['HTTP_USER_AGENT']
            : null;

        if ($this->_loginGuard->isLocked($ip, $email)) {
            $retryAfter = $this->_loginGuard->retryAfterSeconds($ip, $email);
            $this->_loginGuard->recordLocked($ip, $email, $userAgent, $retryAfter);

            return $this->_tooManyRequestsResponse($retryAfter);
        }

        $this->validator->check([
            'email' => $email,
            'password' => $password,
        ], [
            'email' => Rules::set()->isEmail()->isRequired(),
            'password' => Rules::set()->isRequired(),
        ]);

        if ($this->validator->fails()) {
            $this->_loginGuard->recordFailure($ip, $email, $userAgent, 'validation_failed');
            Storage::temp('login_error', $this->validator->errors());

            return redirectToRoute('admin.auth.login');
        }

        if ($this->user->isValidUser($email, $password)) {
            $this->user->startSession($email);
            $this->_loginGuard->recordSuccess($ip, $email, $userAgent);

            return redirectToRoute('admin.home');
        }

        $this->_loginGuard->recordFailure($ip, $email, $userAgent, 'invalid_credentials');
        Storage::temp('login_error', 'invalid combination');

        return redirectToRoute('admin.auth.login');
    }

    /**
     * Build a 429 Too Many Requests response with Retry-After and no-store headers.
     *
     * @param int $retryAfter Remaining lockout duration in seconds.
     * @param string $view View template to render for browser requests.
     * @param string $title Page title for rendered HTML responses.
     * @return Response
     */
    private function _tooManyRequestsResponse(
        int $retryAfter,
        string $view = 'admin/admin-login',
        string $title = 'Roolith Admin'
    ): Response {
        $message = "Too many login attempts. Please try again in {$retryAfter} seconds.";
        $headers = [
            'Retry-After' => (string) max(1, $retryAfter),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ];

        if (Request::ajax()) {
            return Response::json([
                'success' => false,
                'message' => $message,
                'retry_after' => $retryAfter,
            ], 429, $headers);
        }

        $viewData = [
            'title' => $title,
            'error_message' => $message,
        ];

        $html = $view === 'admin/admin-login'
            ? Controller::view($view, $viewData)
            : (string) $this->view($view, $viewData);

        return Response::html($html, 429, $headers);
    }

    /**
     * Sign out and emit an audit log entry.
     *
     * @return Response
     */
    public function logout(): Response
    {
        $currentEmail = Storage::getSession(APP_ADMIN_SESSION_KEY);
        $this->user->destroySession();

        Log::info('admin logout', [
            'email' => is_string($currentEmail) ? strtolower(trim($currentEmail)) : '',
            'ip' => getIpAddress(),
        ]);

        return redirectToRoute('admin.auth.login');
    }

    /**
     * Change a password form
     *
     * @return bool|string
     */
    public function changePassword(): bool|string
    {
        $errorMessage = Storage::getTemp($this->_changePassErrorMessageKey);
        $successMessage = Storage::getTemp($this->_changePassMsgKey);

        $data = [
            'title' => 'Change password',
        ];

        if ($errorMessage) {
            $data['error_message'] = $errorMessage;
        }

        if ($successMessage) {
            $data['success_message'] = $successMessage;
        }

        return $this->view('admin/admin-change-password', $data);
    }

    /**
     * Update password for admin user with strict validation, rate limiting, and session rotation.
     *
     * @return Response
     */
    public function updatePassword(): Response
    {
        $changePasswordRouteName = 'admin.auth.changePassword';
        $rawCurrent = Request::input('current_password', '');
        $rawNew = Request::input('new_password', '');
        $rawConfirm = Request::input('re_new_password', '');

        if (!is_string($rawCurrent) || !is_string($rawNew) || !is_string($rawConfirm)) {
            Storage::temp($this->_changePassErrorMessageKey, 'Invalid password input.');

            return redirectToRoute($changePasswordRouteName);
        }

        if (strlen($rawNew) < 10) {
            Storage::temp($this->_changePassErrorMessageKey, 'Password must be at least 10 characters.');

            return redirectToRoute($changePasswordRouteName);
        }

        if ($rawNew !== $rawConfirm) {
            Storage::temp($this->_changePassErrorMessageKey, 'New password does not match.');

            return redirectToRoute($changePasswordRouteName);
        }

        $user = ($this->_currentUserResolver)();
        $ip = getIpAddress();
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT'])
            ? $_SERVER['HTTP_USER_AGENT']
            : null;

        if (!is_object($user) || !isset($user->email) || !isset($user->password) || !isset($user->id)) {
            Storage::temp($this->_changePassErrorMessageKey, 'Current password does not match.');

            return redirectToRoute($changePasswordRouteName);
        }

        $userEmail = strtolower(trim((string) $user->email));

        if ($this->_loginGuard->isLocked($ip, $userEmail)) {
            $retryAfter = $this->_loginGuard->retryAfterSeconds($ip, $userEmail);
            $this->_loginGuard->recordLocked($ip, $userEmail, $userAgent, $retryAfter);

            return $this->_tooManyRequestsResponse($retryAfter, 'admin/admin-change-password', 'Change password');
        }

        if (!password_verify($rawCurrent, (string) $user->password)) {
            $this->_loginGuard->recordFailure($ip, $userEmail, $userAgent, 'password_change_invalid_current');
            Storage::temp($this->_changePassErrorMessageKey, 'Current password does not match.');

            return redirectToRoute($changePasswordRouteName);
        }

        $newPasswordHash = password_hash($rawNew, PASSWORD_DEFAULT);
        $updated = ($this->_passwordUpdater)($user->id, $newPasswordHash);

        if ($updated) {
            Session::regenerate(true);
            Csrf::rotate();
            $this->_loginGuard->recordSuccess($ip, $userEmail, $userAgent);
            Log::info('admin password changed', [
                'email' => $userEmail,
                'ip' => $ip,
            ]);
            Storage::temp($this->_changePassMsgKey, 'Password has been changed.');

            return redirectToRoute($changePasswordRouteName);
        }

        Storage::temp($this->_changePassErrorMessageKey, 'Unable to update password.');

        return redirectToRoute($changePasswordRouteName);
    }
}
