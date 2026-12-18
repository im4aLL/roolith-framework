<?php
$theme = getUiStateByKey('theme');
$themeClass = in_array($theme, ['theme-light', 'theme-dark'], true) ? $theme : '';
$adminTheme = isset($activeTheme) && is_string($activeTheme) ? $activeTheme : getAdminTheme();
?>
<!doctype html>
<html lang="en" data-admin-theme="<?= escape($adminTheme) ?>"<?= $themeClass !== '' ? ' class="' . $themeClass . '"' : '' ?>>

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="<?= escape(csrf_token()) ?>">
    <title>
        <?= $this->escape('title') ?>
    </title>
    <?php $this->inject('admin/partials/admin-inject-editor') ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/iconoir-icons/iconoir@main/css/iconoir.css" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet" />
    <?= viteCss('source/scss/admin/admin.scss', 'assets/build/css/admin.css') ?>

    <script nonce="<?= cspNonce() ?>">
        if (typeof Quill === 'undefined') {
            var Quill = {
                import: () => null,
                register: () => null,
            };
        }

        window['ROOLITH_CONFIG'] = {
            uiStateAjaxUrl: '<?= route('admin.ui.states') ?>',
            csrfToken: '<?= escape(csrf_token()) ?>',
        };
    </script>
    <?= viteJs('source/js/admin/admin.js', 'assets/build/js/admin.js') ?>
</head>

<body>
