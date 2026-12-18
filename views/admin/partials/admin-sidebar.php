<?php
$activeRoute = getActiveRoute();
$activeRouteNameArray = explode('.', (string) ($activeRoute['name'] ?? ''));
$activeRouteName = null;

if (is_array($activeRouteNameArray) && isset($activeRouteNameArray[1])) {
    $activeRouteName = $activeRouteNameArray[1];
}
?>

<!-- sidebar nav -->
<nav class="sidebar-nav<?= getUiStateByKey('compact') == 'compact' ? ' sidebar-nav-compact' : null ?>"
    id="js-sidebar-nav-list">
    <!-- group -->
    <div class="sidebar-nav-group">
        <div class="sidebar-nav-header">General</div>

        <ul class="sidebar-nav-list">
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'home' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.home') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-home"></i>
                    <span class="sidebar-nav-list-label">Dashboard</span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'pages' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.pages.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-multiple-pages"></i>
                    <span class="sidebar-nav-list-label">Pages</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['page_count'] ?>
                    </span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'categories' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.categories.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-keyframes"></i>
                    <span class="sidebar-nav-list-label">Categories</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['category_count'] ?>
                    </span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'modules' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.modules.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-xray-view"></i>
                    <span class="sidebar-nav-list-label">Modules</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['module_count'] ?>
                    </span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'file' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.file.manager') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-folder"></i>
                    <span class="sidebar-nav-list-label">File Manager</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['media_size'] ?>
                    </span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'messages' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.messages.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-message"></i>
                    <span class="sidebar-nav-list-label">Messages</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['unread_message_count'] ?>
                    </span>
                </a>
            </li>
            <?php if ($global['isAnalyticsEnabled']) : ?>
                <li class="sidebar-nav-list-item<?= $activeRouteName === 'analytics' ? ' is-active' : '' ?>">
                    <a href="<?= route('admin.analytics.index') ?>" class="sidebar-nav-list-link">
                        <i class="iconoir-graph-up"></i>
                        <span class="sidebar-nav-list-label">Analytics</span>
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </div>
    <!-- group -->

    <!-- group -->
    <div class="sidebar-nav-group">
        <div class="sidebar-nav-header">Settings</div>

        <ul class="sidebar-nav-list">
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'module-settings' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.module-settings.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-rubik-cube"></i>
                    <span class="sidebar-nav-list-label">Module Settings</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['module_settings_count'] ?>
                    </span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'custom-fields' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.custom-fields.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-input-field"></i>
                    <span class="sidebar-nav-list-label">Custom Fields</span>
                    <span class="sidebar-nav-list-badge badge">
                        <?= $global['custom_field_count'] ?>
                    </span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'siteSettings' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.siteSettings') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-settings"></i>
                    <span class="sidebar-nav-list-label">Site Settings</span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'themes' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.themes.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-palette"></i>
                    <span class="sidebar-nav-list-label">Themes</span>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'logs' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.logs.index') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-list"></i>
                    <span class="sidebar-nav-list-label">Logs</span>
                </a>
            </li>
        </ul>
    </div>
    <!-- group -->

    <!-- group -->
    <div class="sidebar-nav-group">
        <div class="sidebar-nav-header">Account</div>

        <ul class="sidebar-nav-list">
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'security' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.security.loginAttempts') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-shield-alert"></i>
                    <span class="sidebar-nav-list-label">Login Activity</span>
                    <?php if (($global['recent_failed_login_count'] ?? 0) > 0) : ?>
                        <span class="sidebar-nav-list-badge badge">
                            <?= (int) $global['recent_failed_login_count'] ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="sidebar-nav-list-item<?= $activeRouteName === 'auth' ? ' is-active' : '' ?>">
                <a href="<?= route('admin.auth.changePassword') ?>" class="sidebar-nav-list-link">
                    <i class="iconoir-password-cursor"></i>
                    <span class="sidebar-nav-list-label">Change Password</span>
                </a>
            </li>
            <li class="sidebar-nav-list-item">
                <form method="post" action="<?= route('admin.auth.logout') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="sidebar-nav-list-link">
                        <i class="iconoir-log-out"></i>
                        <span class="sidebar-nav-list-label">Sign Out</span>
                    </button>
                </form>
            </li>
        </ul>
    </div>
    <!-- group -->
</nav>
<!-- sidebar nav -->
