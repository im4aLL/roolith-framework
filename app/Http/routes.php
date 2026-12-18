<?php

use App\Controllers\WelcomeController;
use App\Core\Discovery\DiscoveryRouteRegistrar;
use App\Core\RouterFactory;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use Roolith\Configuration\Config;

$router = RouterFactory::getInstance();

try {
    $router->setBaseUrl(Config::get("baseUrl"));
    $router->setViewDir(APP_VIEW_ROOT);
} catch (\Roolith\Configuration\Exception\InvalidArgumentException $e) {
    throw new \App\Core\Exceptions\Exception("Router bootstrap failed: " . $e->getMessage(), 0, $e);
}

$router->get("/", function () {
    return "Welcome to Roolith Framework!";
});

$router->get("/example", [WelcomeController::class, "index"]);
$router->get("/form", [WelcomeController::class, "form"])->name("welcome.form");
$router->post("/form", [WelcomeController::class, "formSubmit"])->middleware(CsrfMiddleware::class);

$router->get("/login", function (): string {
    return "Login page - POST credentials here.";
})->name("login");

$router->get("/dashboard", function (): string {
    return "Dashboard";
})->middleware(AuthMiddleware::class);

$router->post("/form-secure", function (): string {
    return "Secure form submitted.";
})->middleware(CsrfMiddleware::class);

// Register default /robots.txt, /sitemap.xml, and /llms.txt before cms-routes.php
// so they take precedence over the single-segment /{slug} catch-all route while
// still yielding to any explicit routes defined above.
DiscoveryRouteRegistrar::register($router);

$cmsRoutesPath = (defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__, 2)) . "/app/Http/cms-routes.php";

if (defined('APP_ENABLE_CMS') && APP_ENABLE_CMS && is_file($cmsRoutesPath) && is_readable($cmsRoutesPath)) {
    require_once $cmsRoutesPath;
}

return $router;
