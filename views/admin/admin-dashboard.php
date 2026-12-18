<?php $this->inject('admin/partials/admin-header') ?>

<!-- main -->
<main class="layout<?= getUiStateByKey('compact') == 'compact' ? ' layout-compact' : null ?>" id="js-layout">
    <?php $this->inject('admin/partials/admin-layout-header-n-primary') ?>

    <!-- right -->
    <div class="layout-secondary">

        <?php
        $failed24h = (int) ($loginSecuritySummary['failed_24h'] ?? 0);
        $failed7d = (int) ($loginSecuritySummary['failed_7d'] ?? 0);
        $latestFailed = $loginSecuritySummary['latest'] ?? null;
        ?>
        <?php if ($failed24h > 0 || $failed7d > 0) : ?>
            <div class="message message-warning">
                <strong>Security Alert:</strong>
                <?php if ($failed24h > 0) : ?>
                    <?= $failed24h ?> failed or blocked admin login attempt(s) detected in the last 24 hours
                    (<?= $failed7d ?> in the last 7 days).
                <?php else : ?>
                    <?= $failed7d ?> failed or blocked admin login attempt(s) detected in the last 7 days.
                <?php endif; ?>
                <?php if (is_object($latestFailed)) : ?>
                    Latest from <code><?= escape((string) ($latestFailed->ip_address ?? '')) ?></code>
                    for <code><?= escape((string) ($latestFailed->email ?? '')) ?></code>
                    (<?= escape((string) ($latestFailed->created_at ?? '')) ?>).
                <?php endif; ?>
                <a href="<?= route('admin.security.loginAttempts') ?>" class="button button-small">View Login Activity</a>
            </div>
            <div class="spacer-20"></div>
        <?php endif; ?>

        <?php
        $isWelcomeBannerHidden = (bool) ($isWelcomeBannerHidden ?? false);
        $isStepsBannerHidden = (bool) ($isStepsBannerHidden ?? false);
        $areAllBannersVisible = !$isWelcomeBannerHidden && !$isStepsBannerHidden;
        ?>

        <!-- block banner -->
        <div class="dashboard-banner dashboard-banner--welcome<?= $isWelcomeBannerHidden ? ' is-hidden' : '' ?>"
            data-dashboard-banner="welcome"<?= $isWelcomeBannerHidden ? ' hidden' : '' ?>>
            <div class="block-banner">
                <div class="box box-large">
                    <div class="box-body">
                        <div class="block-banner__header">
                            <h5 class="block-banner-title">Welcome to roolith CMS!</h5>
                            <button type="button"
                                class="button button-text button-small block-banner__dismiss js-dashboard-banner-dismiss"
                                data-banner-key="hide_welcome_banner"
                                aria-label="Hide welcome banner"
                                title="Hide welcome banner">
                                <i class="iconoir-xmark" aria-hidden="true"></i>
                                <span>Hide</span>
                            </button>
                        </div>
                        <p class="block-banner-text">
                            Start creating your first module, or manage your existing modules. Its easy! Then you can
                            start creating page content and upload media files.
                        </p>

                        <div class="button-bundle block-banner-buttons">
                            <a href="<?= route('admin.pages.create') ?>" class="button button-primary">Get Started</a>
                            <a href="<?= route('admin.analytics.index') ?>"
                                class="button button-text button-primary button-has-icon">
                                See metrics
                                <i class="iconoir-open-new-window"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- block banner -->

        <div class="dashboard-meta">
            <p class="dashboard-meta__login">You have last logged in at
                <?= diffForHumans($lastLoggedIn) ?>,
                <?= toDateTimeString($lastLoggedIn) ?>
            </p>

            <button type="button"
                class="button button-text button-small dashboard-meta__restore js-dashboard-banner-restore<?= $areAllBannersVisible ? ' is-hidden' : '' ?>"
                <?= $areAllBannersVisible ? 'hidden' : '' ?>>
                Show hidden banners
            </button>
        </div>

        <div class="spacer-20"></div>

        <!-- block box -->
        <div class="block-boxes">
            <a href="<?= route('admin.pages.index') ?>?filter[status]=published" class="box block-box">
                <span class="block-box-hl">
                    <?= $pageCount->published_count ?? 0 ?>
                </span>
                <i class="iconoir-multiple-pages block-box-icon"></i>
                <span class="block-box-title">Published Pages</span>
            </a>

            <a href="<?= route('admin.pages.index') ?>?filter[status]=draft" class="box block-box">
                <span class="block-box-hl">
                    <?= $pageCount->draft_count ?? 0 ?>
                </span>
                <i class="iconoir-page-minus block-box-icon"></i>
                <span class="block-box-title">Unpublished Pages</span>
            </a>

            <a href="<?= route('admin.modules.index') ?>?filter[status]=published" class="box block-box">
                <span class="block-box-hl">
                    <?= $moduleCount->published_count ?? 0 ?>
                </span>
                <i class="iconoir-xray-view block-box-icon"></i>
                <span class="block-box-title">Published Modules</span>
            </a>

            <a href="<?= route('admin.modules.index') ?>?filter[status]=draft" class="box block-box">
                <span class="block-box-hl">
                    <?= $moduleCount->draft_count ?? 0 ?>
                </span>
                <i class="iconoir-cube-dots block-box-icon"></i>
                <span class="block-box-title">Unpublished Modules</span>
            </a>

            <a href="<?= route('admin.module-settings.index') ?>" class="box block-box">
                <span class="block-box-hl">
                    <?= $moduleSettingsCount->total ?>
                </span>
                <i class="iconoir-rubik-cube block-box-icon"></i>
                <span class="block-box-title">Module Settings</span>
            </a>

            <a href="<?= route('admin.categories.index') ?>" class="box block-box">
                <span class="block-box-hl">
                    <?= $categoryCount->total ?>
                </span>
                <i class="iconoir-keyframes block-box-icon"></i>
                <span class="block-box-title">Categories</span>
            </a>

            <a href="<?= route('admin.messages.index') ?>" class="box block-box">
                <span class="block-box-hl">
                    <?= $unreadMessageCount->total ?>
                </span>
                <i class="iconoir-message block-box-icon"></i>
                <span class="block-box-title">Unread Messages</span>
            </a>
        </div>
        <!-- block box -->

        <!-- block step -->
        <div class="dashboard-banner dashboard-banner--steps<?= $isStepsBannerHidden ? ' is-hidden' : '' ?>"
            data-dashboard-banner="steps"<?= $isStepsBannerHidden ? ' hidden' : '' ?>>
            <div class="block-banner">
                <div class="box box-large">
                    <div class="box-body">
                        <div class="block-banner__header">
                            <h5 class="block-banner-title">Steps to create your page!</h5>
                            <button type="button"
                                class="button button-text button-small block-banner__dismiss js-dashboard-banner-dismiss"
                                data-banner-key="hide_steps_banner"
                                aria-label="Hide steps to create your page"
                                title="Hide steps to create your page">
                                <i class="iconoir-xmark" aria-hidden="true"></i>
                                <span>Hide</span>
                            </button>
                        </div>
                        <p class="block-banner-text">
                            Start creating your first module, or manage your existing modules. Its easy! Then you can
                            start creating page content and upload media files.
                        </p>

                        <!-- Steps -->
                        <div class="block-banner-steps">
                            <div class="block-banner-step">
                                <span class="badge badge-secondary">Step 1</span>
                                <h6 class="block-banner-step-title">Create a module settings</h6>
                                <p class="block-banner-step-text">Create a module settings for your module</p>

                                <a href="<?= route('admin.module-settings.index') ?>"
                                    class="button button-secondary block-banner-step-button">
                                    Add Module Settings
                                </a>
                            </div>

                            <div class="block-banner-step">
                                <span class="badge badge-success">Step 2</span>
                                <h6 class="block-banner-step-title">Create one or multiple module</h6>
                                <p class="block-banner-step-text">Create modules based on your module settings</p>

                                <a href="<?= route('admin.modules.index') ?>"
                                    class="button button-success block-banner-step-button">Add Module</a>
                            </div>

                            <div class="block-banner-step">
                                <span class="badge badge-primary">Step 3</span>
                                <h6 class="block-banner-step-title">Create a page</h6>
                                <p class="block-banner-step-text">
                                    Create a page based on your module and order your modules
                                </p>

                                <a href="<?= route('admin.pages.index') ?>"
                                    class="button button-primary block-banner-step-button">Create Page</a>
                            </div>
                        </div>
                        <!-- Steps -->
                    </div>
                </div>
            </div>
        </div>
        <!-- block step -->

    </div>
    <!-- right -->
</main>
<!-- main -->

<?php $this->inject('admin/partials/admin-footer') ?>
