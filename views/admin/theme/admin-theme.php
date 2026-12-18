<?php
$this->inject('admin/partials/admin-header');

$updateUrl = (string) route('admin.themes.update');
?>

<!-- main -->
<main class="layout<?= getUiStateByKey('compact') == 'compact' ? ' layout-compact' : null ?>" id="js-layout">
    <?php $this->inject('admin/partials/admin-layout-header-n-primary') ?>

    <!-- right -->
    <div class="layout-secondary">
        <!-- block header -->
        <div class="block-header">
            <!-- breadcrumb -->
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= route('admin.home') ?>">Dashboard</a></li>
                <li class="breadcrumb-item active">Themes</li>
            </ol>
            <!-- breadcrumb -->

            <!-- block header container -->
            <div class="block-header-container">
                <div class="block-header-primary">
                    <h5 class="block-header-title">Themes</h5>
                    <p class="block-header-subtitle">Choose the default admin panel theme preset. Light and dark mode remain controlled from the top bar.</p>
                </div>
            </div>
            <!-- block header container -->
        </div>
        <!-- block header -->

        <?php if (!empty($error_message)) : ?>
            <div class="message message-danger"><?= escape((string) $error_message) ?></div>
            <div class="spacer-20"></div>
        <?php endif; ?>

        <?php if (!empty($success_message)) : ?>
            <div class="message message-success"><?= escape((string) $success_message) ?></div>
            <div class="spacer-20"></div>
        <?php endif; ?>

        <div
            class="message message-info theme-picker-preview-banner is-hidden"
            data-theme-preview-banner
            role="status"
            hidden
        >
            <p class="theme-picker-preview-banner__text">
                Previewing <strong data-theme-preview-name></strong>. Click "Set as Default" on a theme card to save your selection.
            </p>
            <button type="button" class="button button-small" data-reset-theme-preview>
                Reset Preview
            </button>
        </div>

        <div
            class="theme-picker-grid"
            data-theme-picker
            data-active-theme="<?= escape((string) $activeTheme) ?>"
        >
            <?php foreach ($themes as $themeKey => $theme) : ?>
                <?php $isActive = $themeKey === $activeTheme; ?>
                <article
                    class="box theme-picker-card<?= $isActive ? ' theme-picker-card--active' : '' ?>"
                    data-theme-card="<?= escape((string) $themeKey) ?>"
                >
                    <div class="box-header theme-picker-card__header">
                        <h6 class="theme-picker-card__title"><?= escape((string) $theme['name']) ?></h6>
                        <div class="theme-picker-card__badges">
                            <?php if ($isActive) : ?>
                                <span class="badge badge-primary">Active</span>
                            <?php endif; ?>
                            <span class="badge is-hidden" data-preview-badge hidden>Previewing</span>
                        </div>
                    </div>

                    <div class="box-body theme-picker-card__body">
                        <p class="theme-picker-card__description"><?= escape((string) $theme['description']) ?></p>

                        <div class="theme-picker-swatches">
                            <div class="theme-picker-swatch-group">
                                <span class="theme-picker-swatch-label">Light</span>
                                <div class="theme-picker-swatch-row">
                                    <?php foreach ($theme['swatches']['light'] as $index => $hex) : ?>
                                        <span
                                            class="theme-picker-swatch theme-picker-swatch--<?= escape((string) $themeKey) ?>-light-<?= (int) $index ?>"
                                            title="Light swatch <?= escape((string) $hex) ?>"
                                            aria-label="Light swatch <?= escape((string) $hex) ?>"
                                        ></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="theme-picker-swatch-group">
                                <span class="theme-picker-swatch-label">Dark</span>
                                <div class="theme-picker-swatch-row">
                                    <?php foreach ($theme['swatches']['dark'] as $index => $hex) : ?>
                                        <span
                                            class="theme-picker-swatch theme-picker-swatch--<?= escape((string) $themeKey) ?>-dark-<?= (int) $index ?>"
                                            title="Dark swatch <?= escape((string) $hex) ?>"
                                            aria-label="Dark swatch <?= escape((string) $hex) ?>"
                                        ></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="box-footer theme-picker-card__actions">
                        <button
                            type="button"
                            class="button button-small"
                            data-preview-theme="<?= escape((string) $themeKey) ?>"
                            data-preview-theme-name="<?= escape((string) $theme['name']) ?>"
                        >
                            Preview
                        </button>

                        <form method="post" action="<?= $updateUrl ?>" class="theme-picker-card__form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="theme" value="<?= escape((string) $themeKey) ?>">
                            <?php if ($isActive) : ?>
                                <button type="submit" class="button button-small" disabled>Current Default</button>
                            <?php else : ?>
                                <button type="submit" class="button button-primary button-small">Set as Default</button>
                            <?php endif; ?>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
    <!-- right -->
</main>
<!-- main -->

<?php $this->inject('admin/partials/admin-footer') ?>
