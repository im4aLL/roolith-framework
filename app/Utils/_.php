<?php
namespace App\Utils;

if (!class_exists(Util::class)) {
    require_once __DIR__ . '/Util.php';
}

$alias = __NAMESPACE__ . '\_';

if (!class_exists($alias, false) && !interface_exists($alias, false) && !trait_exists($alias, false)) {
    class_alias(Util::class, $alias);
}
