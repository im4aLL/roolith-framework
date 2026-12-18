<?php

use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminCategoryController;
use App\Controllers\Admin\AdminController;
use App\Controllers\Admin\AdminLogController;
use App\Controllers\Admin\AdminMessageController;
use App\Controllers\Admin\AdminMiscController;
use App\Controllers\Admin\AdminModuleController;
use App\Controllers\Admin\AdminModuleSettingController;
use App\Controllers\Admin\AdminPageController;
use App\Controllers\Admin\AdminSecurityController;
use App\Controllers\Admin\AdminSettingController;
use App\Controllers\Admin\AdminThemeController;
use App\Controllers\Content\BlogController;
use App\Controllers\Content\CategoryController;
use App\Controllers\Content\PageController;
use App\Core\RouterFactory;
use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Controllers\Admin\AdminAnalyticsController;
use App\Controllers\Admin\AdminCustomFieldController;

$router = RouterFactory::getInstance();

/**
 * Admin routes
 */
$router->get("/admin/login", AdminAuthController::class . "@login")->name("admin.auth.login");
$router
    ->post("/admin/login", AdminAuthController::class . "@verifyCredential")
    ->middleware(CsrfMiddleware::class)
    ->name("admin.auth.verifyCredential");
$router->post("/message", AdminMessageController::class . "@sendMessage")->name("admin.messages.sendMessage");

$router->group(
    ["middleware" => [AdminAuthMiddleware::class, CsrfMiddleware::class], "urlPrefix" => "/admin", "namePrefix" => "admin."],
    function () use ($router) {
        /**
         * Dashboard
         */
        $router->get("/", AdminController::class . "@index")->name("home");

        /**
         * Page
         */
        $router->crud("/pages", AdminPageController::class);
        $router->post("/pages/file/upload", AdminPageController::class . "@fileUpload")->name("pages.fileUpload");

        /**
         * Category
         */
        $router->crud("/categories", AdminCategoryController::class);

        /**
         * Module
         */
        $router->crud("/modules", AdminModuleController::class);
        $router->delete("/module/file", AdminModuleController::class . "@deleteFile")->name("module.file.delete");

        /**
         * Custom field
         */
        $router->crud("/custom-fields", AdminCustomFieldController::class);

        /**
         * Module settings
         */
        $router->crud("/module-settings", AdminModuleSettingController::class);

        /**
         * File manager
         */
        $router->match(["GET", "POST"], "/file-manager", AdminMiscController::class . "@fileManager", "file.manager");

        /**
         * Auth
         */
        $router->post("/logout", AdminAuthController::class . "@logout")->name("auth.logout");
        $router->get("/change-password", AdminAuthController::class . "@changePassword")->name("auth.changePassword");
        $router->post("/change-password", AdminAuthController::class . "@updatePassword")->name("auth.updatePassword");

        /**
         * Setting
         */
        $router->get("/site-settings", AdminSettingController::class . "@index")->name("siteSettings");
        $router->post("/site-settings", AdminSettingController::class . "@store")->name("siteSettings.store");
        $router
            ->post("/site-settings/feature", AdminSettingController::class . "@toggleFeature")
            ->name("siteSettings.toggle");
        $router->put("/site-settings/{param}", AdminSettingController::class . "@update")->name("siteSettings.update");
        $router
            ->delete("/site-settings/{param}", AdminSettingController::class . "@destroy")
            ->name("siteSettings.destroy");

        /**
         * Themes
         */
        $router->get("/themes", AdminThemeController::class . "@index")->name("themes.index");
        $router->post("/themes", AdminThemeController::class . "@update")->name("themes.update");

        /**
         * Message
         */
        $router->crud("/messages", AdminMessageController::class);

        /**
         * UI states
         */
        $router->post("/ui-states", AdminMiscController::class . "@storeUiStates")->name("ui.states");

        /**
         * Analytics
         */
        $router->get("/analytics", AdminAnalyticsController::class . "@index")->name("analytics.index");
        $router->get("/analytics/overview", AdminAnalyticsController::class . "@overview")->name("analytics.overview");
        $router
            ->get("/analytics/overview/lifetime", AdminAnalyticsController::class . "@lifetimeOverview")
            ->name("analytics.overview.lifetime");
        $router->get("/analytics/top-pages", AdminAnalyticsController::class . "@topPages")->name("analytics.topPages");
        $router
            ->get("/analytics/top-sources", AdminAnalyticsController::class . "@topSources")
            ->name("analytics.topSources");
        $router
            ->get("/analytics/location-stats", AdminAnalyticsController::class . "@locationStats")
            ->name("analytics.locationStats");
        $router
            ->get("/analytics/device-stats", AdminAnalyticsController::class . "@deviceStats")
            ->name("analytics.deviceStats");
        $router
            ->get("/analytics/daily-trends", AdminAnalyticsController::class . "@dailyTrends")
            ->name("analytics.dailyTrends");
        $router
            ->get("/analytics/hourly-trends", AdminAnalyticsController::class . "@hourlyTrends")
            ->name("analytics.hourlyTrends");
        $router
            ->get("/analytics/period", AdminAnalyticsController::class . "@periodName")
            ->name("analytics.periodName");
        $router
            ->get("/analytics/set-period", AdminAnalyticsController::class . "@setPeriod")
            ->name("analytics.setPeriod");

        /**
         * Global search
         */
        $router->get("/search", AdminMiscController::class . "@globalSearch")->name("global.search");

        /**
         * Security
         */
        $router
            ->get("/security/login-attempts", AdminSecurityController::class . "@loginAttempts")
            ->name("security.loginAttempts");

        /**
         * Logs
         */
        $router->get("/logs", AdminLogController::class . "@index")->name("logs.index");
        $router->get("/logs/download", AdminLogController::class . "@download")->name("logs.download");
        $router->post("/logs/clear", AdminLogController::class . "@clear")->name("logs.clear");
    },
);

/**
 * CMS routes
 */
$router->get("/categories", CategoryController::class . "@index")->name("categories.index");
$router->get("/categories/{slug}", CategoryController::class . "@show")->name("categories.show");
$router->get("/blog", BlogController::class . "@index")->name("blog.index");
$router->get("/blog/{slug}", BlogController::class . "@show")->name("blog.show");
$router->get("/{slug}", PageController::class . "@show")->name("page.show");
