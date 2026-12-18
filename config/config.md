# Config

`config/config.php` is intentionally minimal: a return array using only `App\Core\Env`, no intermediate variables or parsing logic. Copy `.env.example` to `.env` for local overrides. See `.env.example` for the full env list; advanced keys below default automatically in code.

## Minimal keys (in `config.php`)

### baseUrl

- Env: `APP_URL`, default `http://localhost:8080/`
- Allowed: valid `http` or `https` URL, non-empty
- Example: `APP_URL=https://example.com/`

### viteDevServer

- Env: `VITE_DEV_SERVER`, default `''` (empty uses built assets)
- Allowed: empty string or dev server URL
- Example: `VITE_DEV_SERVER=http://localhost:5173`

### database

- Env: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
- Default: `null` when `DB_HOST` or `DB_NAME` is empty (runs without a database); otherwise `['host', 'name', 'user', 'pass']`
- Allowed: `null` or array with host/name/user/pass
- Example: `DB_HOST=127.0.0.1`, `DB_NAME=app`, `DB_USER=root`, `DB_PASS=secret`

### forceNonWww

- Env: `FORCE_NON_WWW`, default `1` (true)
- Allowed: boolean (`1`/`0`, `true`/`false` via `FILTER_VALIDATE_BOOLEAN`)
- Example: `FORCE_NON_WWW=0` forces `www`

### version

- Env: `APP_VERSION`, default `time()` in development else `1.0.0` in prod (set a fixed version in prod)
- Allowed: non-empty string or number
- Example: `APP_VERSION=1.2.3`

## Advanced keys (optional, default in code)

Omitted keys return `null` from `Config::get()` and fall back in code directly from `Env` - setting `.env` alone takes effect without re-adding the key. `ConfigValidator` skips `null` and validates present values only. Add the key back into `config/config.php` with an inline `Env::get()` call only for an explicit `config.php` override.

### logPath

- Env: `LOG_PATH`, default `APP_ROOT/storage/logs/app.log` via `App\Core\Logger::defaultLogPath()`
- Allowed: non-empty path, no null bytes, no `..` segments; `\` normalized to `/`; relative paths resolve against `APP_ROOT`; invalid override falls back to default in Logger
- Override: `'logPath' => Env::get('LOG_PATH', APP_ROOT . '/storage/logs/app.log'),`

### logEnabled

- Env: `LOG_ENABLED`, default `false` (`'0'`) via `App\Core\Logger::defaultLogEnabled()`
- Allowed: boolean; `false` drops debug/info/notice, warning and above always written
- Override: `'logEnabled' => filter_var(Env::get('LOG_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN),`

### cookiePath

- Env: `COOKIE_PATH`, default `'/'` via `App\Core\Session::cookieParams()` and `App\Core\Storage::cookieOptions()`
- Allowed: non-empty string
- Override: `'cookiePath' => Env::get('COOKIE_PATH', '/'),`

### cookieDomain

- Env: `COOKIE_DOMAIN`, default `''` (host-only) via `Session` and `Storage`
- Allowed: string (empty means host-only)
- Override: `'cookieDomain' => Env::get('COOKIE_DOMAIN', ''),`

### cookieSecure

- Env: `COOKIE_SECURE`, default derived from `baseUrl` scheme via `App\Core\Session::defaultSecure()` (true on `https`, false on plain `http` so local dev works, true when baseUrl missing)
- Allowed: boolean; explicit `1`/`0` always wins over derivation
- Override: `'cookieSecure' => Env::get('COOKIE_SECURE') !== null ? filter_var(Env::get('COOKIE_SECURE'), FILTER_VALIDATE_BOOLEAN) : \App\Core\Session::defaultSecure(),`
- Note: `.env` alone works without re-adding the key (code falls back to `Env` then `Session::defaultSecure()`); re-add the key only for an explicit `config.php` override, and always derive the default from `Session::defaultSecure()` instead of hardcoding `false` so `https` keeps Secure on by default

### cookieSameSite

- Env: `COOKIE_SAMESITE`, default `'Lax'` via `Session` and `Storage`
- Allowed: `Lax`, `Strict`, `None`; `None` requires `cookieSecure=true` (browsers reject `None` without `Secure`)
- Override: `'cookieSameSite' => Env::get('COOKIE_SAMESITE', 'Lax'),`

### sessionLifetime

- Env: `SESSION_LIFETIME`, default `0` via `Session::cookieParams()`
- Allowed: int `>= 0`; `0` means until the browser closes
- Override: `'sessionLifetime' => (int) Env::get('SESSION_LIFETIME', '0'),`

### trustedProxies

- Env: `TRUSTED_PROXIES`, default `[]` (trust none, fail-closed) via `trustedProxies()` in `app/Utils/functions.php` falling back to `Env::get('TRUSTED_PROXIES')`
- Allowed: array of non-empty IP strings; comma-separated env list, exact IP match only, CIDR not supported, invalid IPs filtered out
- Override: parse `Env::get('TRUSTED_PROXIES', '')` in code or add `'trustedProxies' => [],` manually; prefer the `trustedProxies()` fallback over parsing in `config.php`

### securityHeaders

- Env: `SECURITY_HEADERS`, default `true` via `App\Core\SecurityHeaders::send()` (`is_bool` check falls back to true)
- Allowed: boolean; `false` disables baseline CSP/nosniff/frame/referrer/HSTS headers
- Override: `'securityHeaders' => filter_var(Env::get('SECURITY_HEADERS', '1'), FILTER_VALIDATE_BOOLEAN),`

### csp

- Env: none; configured in `config/config.php`, default `[]` (`default-src 'self'` via `App\Core\SecurityHeaders::headers()`)
- Allowed: associative array mapping non-empty directive names (e.g. `style-src`, `font-src`, `img-src`) to non-empty arrays of source strings (`'self'` is prepended automatically)
- Override: `'csp' => ['style-src' => ['https://cdn.jsdelivr.net'], 'img-src' => ['data:']],`

### apiDocsEnabled / apiDocsUi / apiDocsPath / apiDocsPrefix / apiDocsTitle / apiDocsVersion / apiDocsDescription

- Env: `API_DOCS_ENABLED` (default `0`/`false`, fail-closed), `API_DOCS_UI` (default `scalar`, allowed: `scalar`, `swagger`), `API_DOCS_PATH` (default `/api/docs`), `API_DOCS_PREFIX` (default `''`, all routes; set e.g. `/api` to narrow), `API_DOCS_TITLE` (default `Roolith API`), `API_DOCS_VERSION` (default app `version` or `1.0.0`), `API_DOCS_DESCRIPTION` (default `''`)
- Allowed: `apiDocsEnabled` boolean; `apiDocsUi` string (`scalar` or `swagger`, case-insensitive); `apiDocsPath` non-empty string starting with `/`; `apiDocsPrefix` string; `apiDocsTitle` and `apiDocsVersion` non-empty strings; `apiDocsDescription` string
- Behavior: when enabled, `App\Core\RequestDispatcher` auto-mounts `GET {apiDocsPath}` (Scalar UI or Swagger UI based on `apiDocsUi`) and `GET {apiDocsPath}/openapi.json` without editing `app/Http/routes.php`. Docs routes are excluded from the generated spec.
- Override: `'apiDocsEnabled' => filter_var(Env::get('API_DOCS_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN), 'apiDocsUi' => Env::get('API_DOCS_UI', 'scalar'),`

### discoveryEnabled / robotsEnabled / sitemapEnabled / llmsEnabled / discoveryCacheTtl

- Env: `DISCOVERY_ENABLED` (default `1`/`true`), `ROBOTS_ENABLED` (default `1`/`true`), `SITEMAP_ENABLED` (default `1`/`true`), `LLMS_ENABLED` (default `1`/`true`), `ROBOTS_ALLOW_INDEXING` (default `1` in `production`, `0` in non-production), `ROBOTS_DISALLOW` (default `'/admin/'`), `ROBOTS_EXTRA_RULES` (default `''`), `SITEMAP_EXCLUDE_PATHS` (default `''`), `LLMS_SITE_NAME` (default `APP_NAME` or `'Roolith Application'`), `LLMS_DESCRIPTION` (default `''`), `DISCOVERY_CACHE_TTL` (default `3600` in production, `0` in development)
- Allowed: boolean flags for `*Enabled` and `robotsAllowIndexing`; integer `>= 0` for `discoveryCacheTtl`; array of non-empty strings in `config.php` (or comma/newline-separated env string) for `robotsDisallow`, `robotsExtraRules`, and `sitemapExcludePaths`; non-empty string for `llmsSiteName`; string for `llmsDescription`; associative array of `sectionTitle => [['title' => '...', 'url' => '...']]` for `llmsSections`
- Behavior: `App\Core\Discovery\DiscoveryRouteRegistrar::register($router)` mounts default `GET /robots.txt`, `GET /sitemap.xml`, and `GET /llms.txt` routes before `cms-routes.php` without overriding explicit user routes. When `APP_ENABLE_CMS=1` and a database is configured, `sitemap.xml` and `llms.txt` automatically include published CMS pages, blog posts, and categories.
- Override: `'discoveryEnabled' => filter_var(Env::get('DISCOVERY_ENABLED', '1'), FILTER_VALIDATE_BOOLEAN), 'discoveryCacheTtl' => 3600,`

## Example: adding an advanced key back

```php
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
    ] : null,
    "forceNonWww" => filter_var(Env::get('FORCE_NON_WWW', '1'), FILTER_VALIDATE_BOOLEAN),
    "version" => Env::get('APP_VERSION', Env::isDevelopment() ? (string) time() : '1.0.0'),
    // Advanced override example:
    "logPath" => Env::get('LOG_PATH', APP_ROOT . '/storage/logs/app.log'),
];
```

Keep overrides inline (`Env::get()` only); do not add intermediate variables or parsing logic to `config.php`.
