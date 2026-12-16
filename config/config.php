<?php
use App\Core\Env;

return [
    "baseUrl" => Env::get('APP_URL', 'http://localhost:8080/'),
    "viteDevServer" => Env::get('VITE_DEV_SERVER', ''),
    "database" => Env::get('DB_HOST') !== null && Env::get('DB_NAME') !== null ? [
        "host" => (string) Env::get('DB_HOST'),
        "name" => (string) Env::get('DB_NAME'),
        "user" => Env::get('DB_USER', ''),
        "pass" => Env::get('DB_PASS', ''),
        "port" => Env::get('DB_PORT', ''),
    ] : null,
    "forceNonWww" => filter_var(Env::get('FORCE_NON_WWW', '1'), FILTER_VALIDATE_BOOLEAN),
    "version" => Env::get('APP_VERSION', Env::isDevelopment() ? (string) time() : '1.0.0'),
    "csp" => [
        "style-src" => ["'unsafe-inline'", "https://cdn.jsdelivr.net", "https://fonts.googleapis.com", "https://cdnjs.cloudflare.com"],
        "font-src" => ["https://cdn.jsdelivr.net", "https://fonts.gstatic.com"],
        "img-src" => ["data:", "https://www.gravatar.com", "https://static.cdnlogo.com", "https://api.iconify.design"],
        "script-src" => ["https://cdnjs.cloudflare.com", "https://cdn.jsdelivr.net"],
        "connect-src" => ["https://cdn.jsdelivr.net"],
        "frame-src" => ["https://youtube.com", "https://www.youtube.com", "https://www.youtube-nocookie.com"],
    ],
];
