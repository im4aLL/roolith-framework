<?php
namespace App\Controllers\Admin;

use App\Core\Request;
use App\Models\Admin\AdminLoginAttempt;

/**
 * Admin controller for inspecting login audit activity.
 */
class AdminSecurityController extends AdminBaseController
{
    private const ALLOWED_STATUSES = ['all', 'failed', 'locked', 'success'];

    /**
     * Display paginated admin login attempts with optional status filtering.
     *
     * @return bool|string
     */
    public function loginAttempts(): bool|string
    {
        $rawStatus = Request::input('status', 'all');
        $status = is_string($rawStatus) && in_array($rawStatus, self::ALLOWED_STATUSES, true)
            ? $rawStatus
            : 'all';

        $pageUrl = route('admin.security.loginAttempts');

        if ($status !== 'all') {
            $pageUrl .= '?status=' . urlencode($status);
        }

        $result = (new AdminLoginAttempt())->paginateByStatus(
            $status,
            APP_ADMIN_PAGINATION_PER_PAGE,
            $pageUrl
        );

        $pagination = $result['pagination'];

        return $this->view('admin/security/admin-login-attempts', [
            'title' => 'Login Activity',
            'attempts' => $pagination->getDetails(),
            'pageNumbers' => $pagination->pageNumbers(),
            'total' => $result['total'],
            'status' => $status,
        ]);
    }
}
