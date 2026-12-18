<?php
namespace App\Models\Admin;

use App\Core\Csrf;
use App\Core\Session;
use App\Core\Storage;
use App\Models\Model;
use Carbon\Carbon;

class AdminUser extends Model
{
    public const LAST_ACTIVITY_SESSION_KEY = 'admin_last_activity';
    private const DUMMY_PASSWORD_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    protected string $table = 'users';
    private static string $sessionKey = APP_ADMIN_SESSION_KEY;

    /**
     * Check if email and password combination are valid.
     *
     * @param string $email
     * @param string $password
     * @return boolean
     */
    public function isValidUser(string $email, string $password): bool
    {
        $user = $this->orm()->where('email', $email, '=')->first();

        if (is_object($user) && isset($user->password)) {
            return password_verify($password, (string) $user->password);
        }

        password_verify($password, self::DUMMY_PASSWORD_HASH);

        return false;
    }

    /**
     * Start user session with session ID regeneration and CSRF rotation.
     *
     * @param string $email
     * @return boolean
     */
    public function startSession(string $email): bool
    {
        Session::start();
        Session::regenerate(true);
        Csrf::rotate();

        $this->_recordLastActivity($email);
        Storage::setSession(self::LAST_ACTIVITY_SESSION_KEY, time());

        return Storage::setSession(self::$sessionKey, $email);
    }

    /**
     * Destroy user session and rotate session ID and CSRF token.
     *
     * @return boolean
     */
    public function destroySession(): bool
    {
        $currentEmail = Storage::getSession(self::$sessionKey);

        if (is_string($currentEmail) && $currentEmail !== '') {
            $this->_recordLastActivity($currentEmail);
        }

        Storage::deleteSession(self::$sessionKey);
        Storage::deleteSession(self::LAST_ACTIVITY_SESSION_KEY);
        Session::regenerate(true);
        Csrf::rotate();

        return true;
    }

    /**
     * Get logged user ID
     *
     * @return bool|int
     */
    public static function getUserId(): bool|int
    {
        $user = self::current();

        if (is_object($user) && isset($user->id)) {
            return (int) $user->id;
        }

        return false;
    }

    /**
     * Get current user
     *
     * @return bool|false|object
     */
    public static function current(): object|bool
    {
        $loggedInEmail = Storage::getSession(self::$sessionKey);

        if (!is_string($loggedInEmail) || trim($loggedInEmail) === '') {
            return false;
        }

        return AdminUser::orm()->where('email', $loggedInEmail, '=')->first();
    }

    /**
     * Update the user's last_logged_in timestamp.
     *
     * @param string $email
     * @return void
     */
    private function _recordLastActivity(string $email): void
    {
        $this->orm()->update([
            'last_logged_in' => Carbon::now()->toDateTimeString(),
        ], [
            'email' => $email,
        ]);
    }
}
