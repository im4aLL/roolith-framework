# SEO & AI Discovery

Roolith Framework serves `/robots.txt`, `/sitemap.xml`, and `/llms.txt` out of the box with zero configuration, including core-only applications without a database.

## Built-in endpoints

| Endpoint | Content-Type | Source |
| --- | --- | --- |
| `GET /robots.txt` | `text/plain; charset=UTF-8` | Environment-aware crawler directives and `Sitemap:` reference |
| `GET /sitemap.xml` | `application/xml; charset=UTF-8` | Public static `GET` routes, optional CMS content, and custom providers |
| `GET /llms.txt` | `text/markdown; charset=UTF-8` | llmstxt.org Markdown summary with pages, CMS sections, and optional links |

All three routes are excluded from CMS analytics tracking (`RequestTelemetry`) and generated OpenAPI specifications (`OpenApiGenerator`).

## Override precedence

Requests resolve in the following order (highest priority first):

1. Physical static file in `APP_ROOT` (served directly by Apache via `.htaccess` `!-f`).
2. Explicit `GET` route registered in `app/Http/routes.php` above `DiscoveryRouteRegistrar::register($router)`.
3. Default framework discovery route registered by `DiscoveryRouteRegistrar::register($router)`.
4. CMS catch-all `/{slug}` route in `app/Http/cms-routes.php`.

Because `DiscoveryRouteRegistrar::register($router)` is called immediately before `cms-routes.php`, default discovery endpoints are never swallowed by `/{slug}`, while user-defined routes above it always win.

## Environment and configuration

All options default automatically and can be configured via `.env` or `config/config.php` (see [Configuration](/configuration)):

| Key / Env | Default | Description |
| --- | --- | --- |
| `discoveryEnabled` / `DISCOVERY_ENABLED` | `true` | Global toggle for all three discovery routes |
| `robotsEnabled` / `ROBOTS_ENABLED` | `true` | Toggle `/robots.txt` |
| `sitemapEnabled` / `SITEMAP_ENABLED` | `true` | Toggle `/sitemap.xml` |
| `llmsEnabled` / `LLMS_ENABLED` | `true` | Toggle `/llms.txt` |
| `robotsAllowIndexing` / `ROBOTS_ALLOW_INDEXING` | `true` in `production`, `false` otherwise | Emits `Allow: /` vs `Disallow: /` |
| `robotsDisallow` / `ROBOTS_DISALLOW` | `['/admin/']` | Disallowed paths when indexing is allowed |
| `robotsExtraRules` / `ROBOTS_EXTRA_RULES` | `[]` | Extra directive lines for `/robots.txt` |
| `sitemapExcludePaths` / `SITEMAP_EXCLUDE_PATHS` | `[]` | Exact paths or `/*` wildcards excluded from `sitemap.xml` and `llms.txt` |
| `llmsSiteName` / `LLMS_SITE_NAME` | `APP_NAME` or `'Roolith Application'` | Top-level `#` heading in `/llms.txt` |
| `llmsDescription` / `LLMS_DESCRIPTION` | `''` | Optional `>` summary blockquote in `/llms.txt` |
| `llmsSections` | `[]` | Associative array of custom `## Section` entries in `config/config.php` |
| `discoveryCacheTtl` / `DISCOVERY_CACHE_TTL` | `3600` in prod, `0` in dev | HTTP `max-age` and file cache TTL in seconds |

## CMS integration

When `APP_ENABLE_CMS=1` and `database` is configured, `CmsContentProvider` automatically enriches `/sitemap.xml` and `/llms.txt` with published CMS pages (`/{slug}`), published blog posts (`/blog/{slug}`), categories (`/categories/{slug}`), and site metadata from `settings`. Draft pages are excluded, and database errors degrade gracefully to static routes.

## Programmatic customization (`DiscoveryRegistry`)

Register custom entries in `app/Http/routes.php` using `App\Core\Discovery\DiscoveryRegistry`:

```php
use App\Core\Discovery\DiscoveryRegistry;

DiscoveryRegistry::addSitemapProvider(static function (): array {
    return [
        ['loc' => '/pricing', 'changefreq' => 'weekly', 'priority' => '0.9'],
    ];
});

DiscoveryRegistry::addLlmsSection('Guides', [
    ['title' => 'Quickstart', 'url' => '/guides/quickstart', 'description' => 'Get started in 5 minutes'],
]);

DiscoveryRegistry::extendRobots(static function (array $lines): array {
    $lines[] = 'Disallow: /internal/';

    return $lines;
});
```

## Caching, ETag, and stateless sessions

- `System::bootstrap()` skips `Session::start()` for stateless `GET`/`HEAD` requests to enabled discovery routes so responses do not emit `Set-Cookie: PHPSESSID=...` or create session files.
- Responses emit `Cache-Control: public, max-age=<ttl>` (or `no-cache` when `ttl === 0`) and a SHA-256 `ETag`, returning `304 Not Modified` on RFC 9110 `If-None-Match` matches.
- When `ttl > 0` and CMS mode is active, `DiscoveryResponseCache` caches rendered `sitemap.xml` and `llms.txt` bodies in `storage/cache/` via `roolith/cache` (`CacheFactory::driver('file', ...)`), keyed by a hash of active discovery and OpenAPI settings.
