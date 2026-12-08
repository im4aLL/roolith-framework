<?php

if (!defined('ROOLITH_ENV')) {
    define('ROOLITH_ENV', \App\Core\Env::appEnv());
}

if (!defined('ROOLITH_CONFIG_ROOT')) {
    define('ROOLITH_CONFIG_ROOT', APP_ROOT . '/config');
}

if (!defined('APP_VIEW_ROOT')) {
    define('APP_VIEW_ROOT', APP_ROOT . '/views');
}

if (!defined('APP_ENABLE_CMS')) {
    $cmsFlag = \App\Core\Env::get('APP_ENABLE_CMS', '0');

    define('APP_ENABLE_CMS', filter_var($cmsFlag, FILTER_VALIDATE_BOOLEAN));
}
