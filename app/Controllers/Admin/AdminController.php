<?php

namespace App\Controllers\Admin;

use App\Models\Admin\AdminCategory;
use App\Models\Admin\AdminLoginAttempt;
use App\Models\Admin\AdminMessage;
use App\Models\Admin\AdminModule;
use App\Models\Admin\AdminModuleSetting;
use App\Models\Admin\AdminPage;
use App\Models\Admin\AdminUser;
use Carbon\Carbon;

class AdminController extends AdminBaseController
{
    /**
     * Render admin dashboard view.
     *
     * @return bool|string
     */
    public function index(): bool|string
    {
        $currentUser = AdminUser::current();

        $pageQueryString = "SELECT
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_count,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count
            FROM " . AdminPage::tableName();
        $pageCount = AdminPage::raw()->query($pageQueryString)->first();

        $moduleQueryString = "SELECT
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_count,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count
            FROM " . AdminModule::tableName();
        $moduleCount = AdminModule::raw()->query($moduleQueryString)->first();

        $moduleSettingsCount = AdminModuleSetting::raw()->query("SELECT COUNT(id) as total from " . AdminModuleSetting::tableName())->first();
        $categoryCount = AdminCategory::raw()->query("SELECT COUNT(id) as total from " . AdminCategory::tableName())->first();
        $unreadMessageCount = AdminMessage::raw()->query("SELECT COUNT(id) as total from " . AdminMessage::tableName() . " WHERE is_seen = '0'")->first();

        $lastLoggedIn = is_object($currentUser)
            ? Carbon::parse($currentUser->last_logged_in)->toDayDateTimeString()
            : '';

        $loginSecuritySummary = (new AdminLoginAttempt())->getRecentSummary(
            date('Y-m-d H:i:s', time() - 86400),
            date('Y-m-d H:i:s', time() - (7 * 86400))
        );

        $isWelcomeBannerHidden = getUiStateByKey('hide_welcome_banner') === '1';
        $isStepsBannerHidden = getUiStateByKey('hide_steps_banner') === '1';

        $data = [
            'content' => 'Welcome to Roolith admin!',
            'title' => 'Roolith Admin',
            'lastLoggedIn' => $lastLoggedIn,
            'pageCount' => $pageCount,
            'moduleCount' => $moduleCount,
            'moduleSettingsCount' => $moduleSettingsCount,
            'categoryCount' => $categoryCount,
            'unreadMessageCount' => $unreadMessageCount,
            'loginSecuritySummary' => $loginSecuritySummary,
            'isWelcomeBannerHidden' => $isWelcomeBannerHidden,
            'isStepsBannerHidden' => $isStepsBannerHidden,
        ];

        return $this->view('admin/admin-dashboard', $data);
    }
}
