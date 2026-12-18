# Changelog

All notable changes to this project are documented here. Format follows Keep a Changelog (Added, Changed, Fixed).

## [5.4.0] - 2026-12-18

### Added

- Discovery: default framework routes for `robots.txt`, `sitemap.xml`, and `llms.txt` (`App\Core\Discovery\*`) with configurable rules, response caching, route filtering, `DiscoveryRegistry` providers, and optional CMS content enrichment.
- Response: `Response::streamFile()`, `RouterResponse::streamFile()`, and `Response::xml()` helpers.
- CMS: admin panel log viewer (`AdminLogController`, `LogViewer`), admin themes (`AdminThemeController`, `AdminThemeManager`, theme picker with Indigo, Emerald, Amber, and Rose presets), admin login brute-force protection and login attempt audit log (`AdminLoginGuard`, `AdminSecurityController`, `AdminLoginAttempt`, `admin_login_attempts` table, dashboard security alert banner), dismissible and restorable dashboard welcome and onboarding banners, inline code (`<code>`) formatting and JSON code block language in the rich text editor, and repacked `installer.zip`.
- Docs: added SEO & AI Discovery guide (`documentation/docs/discovery.md`) and updated configuration, response, security, and CMS installer documentation.

### Changed

- Security: hardened admin panel authentication (`POST /admin/logout`, session ID and CSRF token rotation on login/logout, session user existence check, idle timeout, AJAX 401 and `no-store` cache headers, CSRF coverage across admin forms and AJAX), updated `CsrfMiddleware` to return JSON 403 responses for AJAX requests, and added admin security validation in `ConfigValidator` and `.env.example`.
- Core: stripped conflicting `Pragma` and `Expires` headers for public cacheable responses in `RouterResponse`, and excluded discovery routes from `OpenApiGenerator` and `RequestTelemetry`.
- Admin UI: responsive tables with secondary layout overflow fix and non-wrapping table column headers.

### Fixed

- CMS: fixed admin analytics showing stale or empty data on initial load until re-selecting a period, and fixed error when viewing admin message details.

## [5.3.0] - 2026-12-15

### Added

- OpenAPI: automatic OpenAPI specification generation from routes and PHP attributes (`ApiOperation`, `ApiParam`, `ApiBody`, `ApiResponse`, `ApiSecurity`, `ApiTag`, `ApiIgnore`), middleware security mapping, CLI support, and built-in Scalar and Swagger UI renderers.
- Validation: `isEnum()` rule on `Rules` / `Validator` and `errorsToString()` helper.
- CMS: custom fields, automatic request analytics tracking for non-admin routes, YouTube embed and code block language support, inline SVG device icons, and repacked `installer.zip` / `install-cms.php`.
- Dependencies: updated `nesbot/carbon` to `^3.15`, `roolith/database` to `^2.0.1`, and `roolith/generator` to `^2.1`.

### Changed

- Core: extracted `RequestDispatcher`, `RequestTelemetry`, and `SecurityHeaders` from `System`, and removed `phpstan-baseline.neon`.
- Frontend & Docker: updated Vite configuration, `Dockerfile`, `.htaccess`, and `docker-compose.prod.yml`.
- Docs: slimmed `README.md` to point to `https://roolith-php.habibhadi.com/` and added OpenAPI, validation, configuration, and CMS installer documentation.

### Fixed

- Session: preserved `Storage::temp()` flash data across redirects after the `Response` refactor.
- Utils: fixed `TypeError` in `Util::dot()` when `Util::pluck()` receives `stdClass` items and fixed `Util::get()` edge cases.

## [5.2.0] - 2026-12-07

### Added

- Security: configurable `csp` directives in `config/config.php` (validated by `ConfigValidator`) and per-request script nonces via `System::cspNonce()` and `cspNonce()`.
- Config: `DB_PORT` environment variable support in `config/config.php` and `.env.example`.
- CMS: interactive CLI installer `install-cms.php` for extracting `installer.zip`, resolving file conflicts, enabling `APP_ENABLE_CMS`, installing frontend dependencies, and cleaning up.
- Dependencies: updated `roolith/router` to `^2.2` (adds `Roolith\Route\NextMiddleware` abstract base class with response helpers).
- Docs: updated VitePress documentation for `install-cms.php`, `DB_PORT`, configurable CSP and `cspNonce()`, and `NextMiddleware`.

### Changed

- Utils: renamed `App\Utils\Arr` to `App\Utils\Util`.
- CLI: unified framework bootstrap order in `Cli::bootFramework()`.

## Unreleased

### Added

- Hardening: `App\Support` helpers (`Debug`, `Url`, `Translator`, `Redirect`, `Html`, `IdGenerator`), `trans()` plus `escape()` globals, CLI-aware `p()`.
- Route safety: `App\Core\RouteValidator`, `php roolith route:list`, callable `[Class, method]` preference.
- Data: `DatabaseFactory::transaction()`, model `$fillable` plus `$casts` plus `validate()`.
- Data: replaced the internal migrator/seeder with `roolith/migration ^2.0` via `App\Database\MigrationFactory` (shared `migrations` status table, `database/migrations/*.migration.php`, `database/seeders/*.seeder.php`); `App\Database\MigrationInterface` plus `SeederInterface` are now BC aliases of the vendor contracts; `migrate:rollback` requires a name (batch rollback removed); native `migration:*` plus `seeder:status` commands also work through `php roolith`.
- Observability: shared `App\Core\Log`, router plus 404 plus controller PSR-3 coverage, `phpstan.neon` level 6, `composer lint` plus `composer analyse`, full CI with `npm build` plus `composer audit`.
- Docs: corrected validator plus request plus middleware plus i18n recipes, frontend workflow, canonical architecture note.

### Removed

- Data: deleted `App\Database\Migrator` plus `App\Database\Seeder` (replaced by `roolith/migration ^2.0` via `App\Database\MigrationFactory`; `MigrationInterface` plus `SeederInterface` stay as BC aliases). `migrate:rollback` now requires a name (batch rollback removed), and only `database/migrations/*.migration.php` plus `database/seeders/*.seeder.php` run (old bare `*.php` files are orphaned).

## Previous

- See git history for earlier work: env epic, request plus validation correctness, response pipeline, ops plus frontend safety.
