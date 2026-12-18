# Configuration

All application settings live in `config/config.php`, and every value comes from `.env`. Copy `.env.example` to `.env` and edit that file; you rarely need to touch `config.php` itself.

```bash
cp .env.example .env
```

## Settings you will actually change

| What | `.env` key | Default |
| --- | --- | --- |
| Site URL | `APP_URL` | `http://localhost:8080/` |
| Environment | `APP_ENV` | `production` (only exact `development` enables verbose errors) |
| Database host / name / user / pass / port | `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT` | empty (runs without a database; `DB_PORT` optional) |
| Force non-www (`1`) or www (`0`) | `FORCE_NON_WWW` | `1` |
| Asset version | `APP_VERSION` | `time()` in development, `1.0.0` otherwise |
| Vite dev server | `VITE_DEV_SERVER` | empty (uses built assets) |

Leave `DB_HOST` empty to run without a database. Set `APP_VERSION=1.2.3` in production so browsers cache assets; development uses `time()` automatically for no-cache reloads.

## Reading values

Use `Config::get()` with dot notation anywhere after boot. Missing keys return `null`.

```php
use Roolith\Configuration\Config;

Config::get('baseUrl'); // e.g. https://example.com/
Config::get('database.host'); // null when no database is configured
Config::get('database') !== null; // testing presence: compare to null, stored null also reads as null
```

## Environments

Set the environment in `.env` and optionally add an override file next to `config.php`. Values in the environment file win over `config.php`.

```text
config/config.php
config/development.config.php
config/production.config.php
```

```bash
# .env
APP_ENV=development
```

```php
<?php
// config/production.config.php
return [
    'database' => [
        'host' => 'localhost',
        'name' => 'roolith_cms',
        'user' => 'root',
        'pass' => '',
    ],
];
```

```php
Config::get('database'); // value from production.config.php when APP_ENV=production
Config::env(); // production
```

## Common tasks

Change the site URL by setting `APP_URL=https://example.com/` in `.env`. Disable the database by emptying `DB_HOST` or `DB_NAME`. Force `www` with `FORCE_NON_WWW=0`. Point the frontend at the dev server with `VITE_DEV_SERVER=http://localhost:5173` (see [Frontend Workflow](/frontend-workflow)).

## Advanced keys

These keys are optional. You do not need them in `config/config.php` - setting `.env` alone takes effect. An omitted key reads as `null` from `Config::get()` and the code falls back to `Env` directly. `ConfigValidator` skips `null` and validates present values only. Add a key back only for an explicit `config.php` override, kept inline with `Env::get()` and no extra parsing logic.

| Config key | `.env` key | Default |
| --- | --- | --- |
| `logPath` | `LOG_PATH` | `APP_ROOT/storage/logs/app.log` |
| `logEnabled` | `LOG_ENABLED` | `false` (`0`) |
| `cookiePath` | `COOKIE_PATH` | `/` |
| `cookieDomain` | `COOKIE_DOMAIN` | empty (host-only) |
| `cookieSecure` | `COOKIE_SECURE` | derived from `baseUrl` scheme |
| `cookieSameSite` | `COOKIE_SAMESITE` | `Lax` |
| `sessionLifetime` | `SESSION_LIFETIME` | `0` (until browser closes) |
| `trustedProxies` | `TRUSTED_PROXIES` | empty (trust none) |
| `securityHeaders` | `SECURITY_HEADERS` | `true` (on) |
| `csp` | none (`config/config.php` only) | `[]` (`default-src 'self'`) |
| `apiDocsEnabled` | `API_DOCS_ENABLED` | `false` (`0`) |
| `apiDocsUi` | `API_DOCS_UI` | `scalar` (`scalar` or `swagger`) |
| `apiDocsPath` | `API_DOCS_PATH` | `/api/docs` |
| `apiDocsPrefix` | `API_DOCS_PREFIX` | empty (all routes) |
| `apiDocsTitle` | `API_DOCS_TITLE` | `Roolith API` |
| `apiDocsVersion` | `API_DOCS_VERSION` | `version` / `APP_VERSION` / `1.0.0` |
| `apiDocsDescription` | `API_DOCS_DESCRIPTION` | empty |
| `discoveryEnabled` | `DISCOVERY_ENABLED` | `true` (`1`) |
| `robotsEnabled` | `ROBOTS_ENABLED` | `true` (`1`) |
| `sitemapEnabled` | `SITEMAP_ENABLED` | `true` (`1`) |
| `llmsEnabled` | `LLMS_ENABLED` | `true` (`1`) |
| `robotsAllowIndexing` | `ROBOTS_ALLOW_INDEXING` | `true` in `production`, `false` otherwise |
| `robotsDisallow` | `ROBOTS_DISALLOW` | `['/admin/']` |
| `robotsExtraRules` | `ROBOTS_EXTRA_RULES` | `[]` |
| `sitemapExcludePaths` | `SITEMAP_EXCLUDE_PATHS` | `[]` |
| `llmsSiteName` | `LLMS_SITE_NAME` | `APP_NAME` or `'Roolith Application'` |
| `llmsDescription` | `LLMS_DESCRIPTION` | empty |
| `llmsSections` | none (`config/config.php` only) | `[]` |
| `discoveryCacheTtl` | `DISCOVERY_CACHE_TTL` | `3600` in `production`, `0` in `development` |

### logPath

- Env: `LOG_PATH`, default `APP_ROOT/storage/logs/app.log` via `App\Core\Logger::defaultLogPath()`
- Allowed: non-empty path, no null bytes, no `..` segments; `\` normalized to `/`; relative paths resolve against `APP_ROOT`
- Override:

```php
'logPath' => Env::get('LOG_PATH', APP_ROOT . '/storage/logs/app.log'),
```

### logEnabled

- Env: `LOG_ENABLED`, default `false` (`'0'`) via `App\Core\Logger::defaultLogEnabled()`
- Allowed: boolean (`1`/`0`, `true`/`false`); `false` drops debug/info/notice, warning and above are always written
- Override:

```php
'logEnabled' => filter_var(Env::get('LOG_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN),
```

### cookiePath

- Env: `COOKIE_PATH`, default `'/'` via `App\Core\Session::cookieParams()` and `App\Core\Storage::cookieOptions()`
- Allowed: non-empty string
- Override:

```php
'cookiePath' => Env::get('COOKIE_PATH', '/'),
```

### cookieDomain

- Env: `COOKIE_DOMAIN`, default `''` (host-only) via `Session` and `Storage`
- Allowed: string (empty means host-only)
- Override:

```php
'cookieDomain' => Env::get('COOKIE_DOMAIN', ''),
```

### cookieSecure

- Env: `COOKIE_SECURE`, default derived from `baseUrl` scheme via `App\Core\Session::defaultSecure()` (true on `https`, false on plain `http` so local dev works, true when `baseUrl` is missing)
- Allowed: boolean; explicit `1`/`0` always wins over derivation
- Override:

```php
'cookieSecure' => Env::get('COOKIE_SECURE') !== null ? filter_var(Env::get('COOKIE_SECURE'), FILTER_VALIDATE_BOOLEAN) : \App\Core\Session::defaultSecure(),
```

Set `COOKIE_SECURE` in `.env` alone without re-adding the key; re-add the key only for an explicit `config.php` override, and always derive the default from `Session::defaultSecure()` instead of hardcoding `false` so `https` keeps Secure on by default.

### cookieSameSite

- Env: `COOKIE_SAMESITE`, default `'Lax'` via `Session` and `Storage`
- Allowed: `Lax`, `Strict`, `None`; `None` requires `cookieSecure=true` (browsers reject `None` without `Secure`)
- Override:

```php
'cookieSameSite' => Env::get('COOKIE_SAMESITE', 'Lax'),
```

### sessionLifetime

- Env: `SESSION_LIFETIME`, default `0` via `Session::cookieParams()`
- Allowed: int `>= 0`; `0` means until the browser closes
- Override:

```php
'sessionLifetime' => (int) Env::get('SESSION_LIFETIME', '0'),
```

### trustedProxies

- Env: `TRUSTED_PROXIES`, default `[]` (trust none, fail-closed) via `trustedProxies()` in `app/Utils/functions.php` falling back to `Env::get('TRUSTED_PROXIES')`
- Allowed: array of non-empty IP strings; comma-separated env list, exact IP match only, CIDR not supported, invalid IPs filtered out
- Override: prefer the `trustedProxies()` fallback over parsing in `config.php`; only add the key manually for an explicit override:

```php
'trustedProxies' => [],
```

```bash
# .env
TRUSTED_PROXIES=10.0.0.1,10.0.0.2
```

### securityHeaders

- Env: `SECURITY_HEADERS`, default `true` via `App\Core\System::sendSecurityHeaders()` (`is_bool` check falls back to true)
- Allowed: boolean; `false` disables baseline CSP/nosniff/frame/referrer/HSTS headers
- Override:

```php
'securityHeaders' => filter_var(Env::get('SECURITY_HEADERS', '1'), FILTER_VALIDATE_BOOLEAN),
```

### csp

- Env: none; configured in `config/config.php`, default `[]` (`default-src 'self'` via `App\Core\System::securityHeaders()`)
- Allowed: associative array mapping non-empty directive names (e.g. `style-src`, `font-src`, `img-src`, `script-src`) to non-empty arrays of source strings (`'self'` is prepended automatically unless `'none'` is present; `script-src` also receives a per-request `'nonce-...'` token unless `'none'` or `'unsafe-inline'` is set)
- Override:

```php
'csp' => [
    'style-src' => ['https://cdn.jsdelivr.net'],
    'img-src' => ['data:'],
],
```

See [Security](/security) for per-request nonces via `cspNonce()`.

### apiDocsEnabled / apiDocsUi / apiDocsPath / apiDocsPrefix / apiDocsTitle / apiDocsVersion / apiDocsDescription

- Env: `API_DOCS_ENABLED` (default `0`, fail-closed), `API_DOCS_UI` (default `scalar`, allowed: `scalar`, `swagger`), `API_DOCS_PATH` (default `/api/docs`), `API_DOCS_PREFIX` (default `''`), `API_DOCS_TITLE` (default `Roolith API`), `API_DOCS_VERSION` (default app `version` or `1.0.0`), `API_DOCS_DESCRIPTION` (default `''`)
- Allowed: `apiDocsEnabled` boolean; `apiDocsUi` string (`scalar` or `swagger`, case-insensitive); `apiDocsPath` non-empty string starting with `/`; `apiDocsPrefix` and `apiDocsDescription` strings; `apiDocsTitle` and `apiDocsVersion` non-empty strings
- Override:

```php
'apiDocsEnabled' => filter_var(Env::get('API_DOCS_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN),
'apiDocsUi' => Env::get('API_DOCS_UI', 'scalar'),
```

See [OpenAPI Docs](/openapi) for the full configuration reference, attributes, and Scalar/Swagger UI setup.

### discoveryEnabled / robotsEnabled / sitemapEnabled / llmsEnabled / discoveryCacheTtl

- Env: `DISCOVERY_ENABLED` (default `1`), `ROBOTS_ENABLED` (default `1`), `SITEMAP_ENABLED` (default `1`), `LLMS_ENABLED` (default `1`), `ROBOTS_ALLOW_INDEXING` (default `1` in `production`, `0` in non-production), `ROBOTS_DISALLOW` (default `'/admin/'`), `ROBOTS_EXTRA_RULES` (default `''`), `SITEMAP_EXCLUDE_PATHS` (default `''`), `LLMS_SITE_NAME` (default `APP_NAME` or `'Roolith Application'`), `LLMS_DESCRIPTION` (default `''`), `DISCOVERY_CACHE_TTL` (default `3600` in production, `0` in development)
- Allowed: boolean flags for `*Enabled` and `robotsAllowIndexing`; non-negative integer for `discoveryCacheTtl`; array of non-empty strings in `config/config.php` (or comma/newline-separated env string) for `robotsDisallow`, `robotsExtraRules`, and `sitemapExcludePaths`; non-empty string for `llmsSiteName`; string for `llmsDescription`; associative array of `sectionTitle => [['title' => '...', 'url' => '...']]` for `llmsSections`
- Override:

```php
'discoveryEnabled' => filter_var(Env::get('DISCOVERY_ENABLED', '1'), FILTER_VALIDATE_BOOLEAN),
'discoveryCacheTtl' => 3600,
```

See [SEO & AI Discovery](/discovery) for route precedence, CMS enrichment, `DiscoveryRegistry` hooks, and caching behavior.

## Admin security environment variables

When using the CMS admin panel, `ConfigValidator` validates six optional positive-integer environment variables when set (unset or empty values fall back to defaults):

| `.env` key | Default | Description |
| --- | --- | --- |
| `ADMIN_LOGIN_MAX_ATTEMPTS` | `5` | Max failed login attempts per email within the rolling window |
| `ADMIN_LOGIN_IP_MAX_ATTEMPTS` | `10` | Max failed login attempts per client IP within the rolling window |
| `ADMIN_LOGIN_WINDOW_SECONDS` | `900` | Rolling failure counting window in seconds |
| `ADMIN_LOGIN_LOCKOUT_SECONDS` | `900` | Lockout duration in seconds (`429 Too Many Requests` with `Retry-After`) |
| `ADMIN_SESSION_IDLE_TIMEOUT` | `1800` | Idle session timeout in seconds enforced by `AdminAuthMiddleware` |
| `ADMIN_LOGIN_RETENTION_DAYS` | `30` | Days before old `admin_login_attempts` rows are pruned |

See [Security](/security#admin-panel-authentication-brute-force-protection) for details on brute-force protection, session rotation, and audit logging.

## Going further

`config/config.md` is the source mirror for key names and shapes. For `.env` file format and loading rules, see [Using Dot Env](/using-dot-env).
