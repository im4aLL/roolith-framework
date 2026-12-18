# OpenAPI Docs

Roolith includes a built-in OpenAPI 3.1.0 generator with selectable [Scalar](https://scalar.com/) API Reference UI (default) and [Swagger UI](https://swagger.io/tools/swagger-ui/). It discovers routes directly from your router, reads optional PHP 8.2+ attributes on controllers, maps route middleware to OpenAPI security schemes, and can export a static `openapi.json` file from the CLI.

## Overview and opt-in behavior

API documentation is **fail-closed (disabled by default)**. When `API_DOCS_ENABLED` is unset or `0`:

- `App\Core\OpenApi\OpenApiRouteRegistrar::register()` returns `false` without registering any routes.
- Neither the docs UI nor `openapi.json` is reachable.
- Zero OpenAPI reflection or spec generation runs on HTTP requests.

When you opt in (`API_DOCS_ENABLED=1`), `App\Core\RequestDispatcher::dispatch()` automatically mounts two routes after loading `app/Http/routes.php` - no manual changes to `routes.php` are needed:

| Route (default) | Content-Type | Purpose |
| --- | --- | --- |
| `GET /api/docs` | `text/html; charset=UTF-8` | Interactive Scalar UI (default) or Swagger UI (`API_DOCS_UI=swagger`) |
| `GET /api/docs/openapi.json` | `application/json; charset=UTF-8` | Generated OpenAPI 3.1.0 specification |

Both auto-mounted documentation routes are automatically excluded from the generated OpenAPI specification.

## Quick start

Enable API documentation in `.env`:

```ini
API_DOCS_ENABLED=1
API_DOCS_UI=scalar # or swagger
API_DOCS_PREFIX=/api
API_DOCS_TITLE="My App API"
```

Start your local server and open:

- Interactive UI: `http://localhost:8080/api/docs`
- Raw OpenAPI 3.1.0 JSON: `http://localhost:8080/api/docs/openapi.json`

Every route registered in `app/Http/routes.php` that matches `API_DOCS_PREFIX` appears immediately, even before you add any attributes.

## Configuration reference

All settings can be configured via `.env` without editing `config/config.php`. If you need an explicit PHP override, add the corresponding `apiDocs*` key to `config/config.php` - `Config` values take precedence over `.env`, which take precedence over built-in defaults.

| `.env` variable | `config/config.php` key | Default | Validation rule (`ConfigValidator`) |
| --- | --- | --- | --- |
| `API_DOCS_ENABLED` | `apiDocsEnabled` | `false` (`0`) | Must be a boolean when present in `config.php`. Env accepts `1`/`0`, `true`/`false` via `FILTER_VALIDATE_BOOLEAN`. |
| `API_DOCS_UI` | `apiDocsUi` | `scalar` | Must be `scalar` or `swagger` (case-insensitive) when present in `config.php`. Unknown env values fall back to `scalar`. |
| `API_DOCS_PATH` | `apiDocsPath` | `/api/docs` | Non-empty string starting with `/`. Trailing slash is stripped; `/` falls back to `/api/docs`. Spec is mounted at `{apiDocsPath}/openapi.json`. |
| `API_DOCS_PREFIX` | `apiDocsPrefix` | `''` (all routes) | String. When non-empty, normalized with a leading `/` and no trailing `/`. Only routes matching the prefix are documented. |
| `API_DOCS_TITLE` | `apiDocsTitle` | `Roolith API` | Non-empty string. Used for `info.title` and the docs UI `<title>`. |
| `API_DOCS_VERSION` | `apiDocsVersion` | `version` config, then `APP_VERSION`, then `1.0.0` | Non-empty string. Used for `info.version`. |
| `API_DOCS_DESCRIPTION` | `apiDocsDescription` | `''` | String. Omitted from `info` when empty. |

The `servers` array in the generated specification is populated automatically from `baseUrl` in `config/config.php` (or `APP_URL` in `.env`, with trailing slashes stripped) and omitted when empty.

Example explicit override in `config/config.php`:

```php
'apiDocsEnabled' => filter_var(Env::get('API_DOCS_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN),
'apiDocsUi' => Env::get('API_DOCS_UI', 'scalar'),
'apiDocsPath' => Env::get('API_DOCS_PATH', '/api/docs'),
'apiDocsPrefix' => Env::get('API_DOCS_PREFIX', '/api'),
'apiDocsTitle' => Env::get('API_DOCS_TITLE', 'Roolith API'),
'apiDocsVersion' => Env::get('API_DOCS_VERSION', '1.0.0'),
'apiDocsDescription' => Env::get('API_DOCS_DESCRIPTION', ''),
```

Keep `API_DOCS_ENABLED=0` (or unset) in production unless you intentionally protect the documentation routes at the network or reverse-proxy layer.

## Automatic route discovery

`App\Core\OpenApi\OpenApiGenerator` scans `$router->getRouteList()` and builds an OpenAPI 3.1.0 document automatically.

### HTTP methods and skipped routes

- Supported methods: `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, and `HEAD`. Any other method is skipped.
- Redirect routes (`$router->redirect(...)`) are skipped automatically.
- The mounted docs UI path (`docsPath`) and spec path (`specPath`) are always excluded.
- Default discovery routes (`/robots.txt`, `/sitemap.xml`, `/llms.txt`) are automatically excluded; see [SEO & AI Discovery](/discovery).
- Routes with `#[ApiIgnore]` on the controller class or handler method are excluded.

### Prefix filtering

When `API_DOCS_PREFIX` is empty, all non-ignored routes are included. When set (for example `API_DOCS_PREFIX=/api`), the generator matches on segment boundaries: `/api` and `/api/users` are included, while `/web/home` and `/api-other/health` are excluded.

### Path normalization and path parameters

Paths are normalized with a leading `/` and no trailing `/` (except root `/`). Optional router segments like `{tab?}` are converted to OpenAPI `{tab}` syntax while preserving optionality:

| Router path | OpenAPI path | Auto-discovered parameter |
| --- | --- | --- |
| `/api/items/{id}` | `/api/items/{id}` | `id` (`in: path`, `required: true`, `type: string`) |
| `/api/items/{id}/{tab?}` | `/api/items/{id}/{tab}` | `id` (`required: true`), `tab` (`required: false`) |

Add `#[ApiParam(name: 'id', in: 'path', type: 'integer', ...)]` on the controller method to refine the type, format, description, or example of an auto-discovered path parameter.

### `operationId` resolution and deduplication

Each operation receives a unique `operationId` resolved in this priority order:

1. Explicit `#[ApiOperation(operationId: '...')]` attribute.
2. Route name from `->name('items.show')` (non-alphanumeric characters normalized to `_`, e.g. `items_show`).
3. Controller short class name and method (`UserController_show`).
4. Lowercased HTTP method plus slugified path (`get_api_items_id`, or `get_root` for `/`).

If two operations resolve to the same `operationId`, the generator appends `_2`, `_3`, and so on to keep every `operationId` unique.

### Tag resolution priority

Operation tags are resolved in this order:

1. `#[ApiTag]` attributes on the controller class and method (merged in class-then-method order, deduplicated).
2. Controller short class name with a trailing `Controller` suffix removed (e.g. `UserController` -> `User`).
3. First static (non-parameter) path segment, capitalized (e.g. `/api/users` -> `Api`).
4. Fallback: `Default`.

### Handler types

`App\Core\OpenApi\RouteAttributeReader` extracts PHP attributes from all controller handler styles supported by Roolith:

- `[UserController::class, 'index']` (recommended callable array form)
- `[$controllerInstance, 'index']` (object instance callable array)
- `'App\\Controllers\\UserController@index'` (legacy string syntax)

Closure routes (`function () { ... }`) are still discovered and documented with their HTTP method, path, path parameters, route name, inferred tag, and middleware security, though attributes are only reflected on controller classes and methods.

## PHP 8.2+ attributes reference

All attributes live in the `App\Core\OpenApi\Attributes` namespace.

```php
use App\Core\OpenApi\Attributes\ApiBody;
use App\Core\OpenApi\Attributes\ApiIgnore;
use App\Core\OpenApi\Attributes\ApiOperation;
use App\Core\OpenApi\Attributes\ApiParam;
use App\Core\OpenApi\Attributes\ApiResponse;
use App\Core\OpenApi\Attributes\ApiSecurity;
use App\Core\OpenApi\Attributes\ApiTag;
```

### `#[ApiTag]`

Assigns one or more OpenAPI tags to a controller or method. Repeatable; targets `Attribute::TARGET_CLASS | Attribute::TARGET_METHOD`.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `name` | `string` | required | Tag name shown in the sidebar and on operations. |
| `description` | `string` | `''` | Optional tag description added to top-level `tags`. |

```php
#[ApiTag(name: 'Products', description: 'Catalog product management')]
final class ProductController extends Controller
{
    #[ApiTag(name: 'Public Catalog')]
    public function index() { /* ... */ }
}
```

### `#[ApiOperation]`

Sets operation metadata for a route handler method. Single; targets `Attribute::TARGET_METHOD`.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `summary` | `string` | `''` | Short summary (defaults to `"{METHOD} {path}"` when omitted). |
| `description` | `string` | `''` | Detailed Markdown-friendly operation description. |
| `operationId` | `?string` | `null` | Explicit `operationId` override. |
| `deprecated` | `bool` | `false` | Marks the operation as deprecated in OpenAPI and Scalar UI. |

```php
#[ApiOperation(
    summary: 'List products',
    description: 'Returns a paginated list of catalog products.',
    operationId: 'listProducts',
    deprecated: false
)]
public function index() { /* ... */ }
```

### `#[ApiParam]`

Declares a `path`, `query`, `header`, or `cookie` parameter. Repeatable; targets `Attribute::TARGET_METHOD`.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `name` | `string` | required | Parameter name. |
| `in` | `string` | `'query'` | Location: `path`, `query`, `header`, or `cookie`. |
| `type` | `string` | `'string'` | JSON Schema primitive type (`string`, `integer`, `number`, `boolean`, `array`, `object`). |
| `required` | `?bool` | `null` | Defaults to the auto-discovered value for existing path params, `true` for new path params, and `false` for `query`/`header`/`cookie`. |
| `description` | `string` | `''` | Optional parameter description. |
| `example` | `mixed` | `null` | Optional example value. |
| `enum` | `?array` | `null` | Optional list of allowed scalar values. |
| `format` | `?string` | `null` | Optional JSON Schema format (e.g. `uuid`, `date-time`, `email`, `int64`). |

```php
#[ApiParam(name: 'id', in: 'path', type: 'integer', description: 'Product ID', example: 42)]
#[ApiParam(name: 'status', in: 'query', type: 'string', enum: ['draft', 'published'])]
#[ApiParam(name: 'X-Request-Id', in: 'header', type: 'string', format: 'uuid')]
#[ApiParam(name: 'currency', in: 'cookie', type: 'string', example: 'USD')]
public function show($id) { /* ... */ }
```

### `#[ApiBody]`

Declares the OpenAPI `requestBody` for a handler method. Single; targets `Attribute::TARGET_METHOD`.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `schema` | `array` | `[]` | JSON Schema array or shorthand property map. |
| `description` | `string` | `''` | Optional request body description. |
| `required` | `bool` | `true` | Whether the request body is required. |
| `contentType` | `string` | `'application/json'` | Media type key under `requestBody.content`. |
| `example` | `mixed` | `null` | Optional example payload. |

`OpenApiSchemaBuilder::normalizeSchema()` accepts both styles for `schema`:

- **Shorthand property map** (no top-level JSON Schema keyword): automatically wrapped in `['type' => 'object', 'properties' => $schema]`.
- **Full JSON Schema** (contains `type`, `$ref`, `oneOf`, `anyOf`, `allOf`, `properties`, or `items`): passed through as-is (adding `'type' => 'object'` if `properties` is present without `type`).

```php
// Shorthand property map
#[ApiBody(
    schema: [
        'name' => ['type' => 'string'],
        'price' => ['type' => 'number', 'format' => 'float'],
        'sku' => ['type' => 'string'],
    ],
    description: 'Product payload',
    required: true,
    example: ['name' => 'Desk Lamp', 'price' => 49.99, 'sku' => 'LAMP-01']
)]
public function store() { /* ... */ }

// Full JSON Schema with required fields
#[ApiBody(
    schema: [
        'type' => 'object',
        'required' => ['name', 'price'],
        'properties' => [
            'name' => ['type' => 'string', 'minLength' => 1],
            'price' => ['type' => 'number', 'minimum' => 0],
        ],
    ]
)]
public function update($id) { /* ... */ }
```

### `#[ApiResponse]`

Declares an HTTP response for a handler method. Repeatable; targets `Attribute::TARGET_METHOD`. If no `#[ApiResponse]` attributes are present on a route, the generator emits a default `200` (`Success`) response.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `status` | `int` | `200` | HTTP status code. |
| `description` | `string` | `'Success'` | Response description (falls back to `Response {status}` if empty). |
| `schema` | `array` | `[]` | Payload JSON Schema or shorthand property map. |
| `envelope` | `bool` | `false` | Wraps `schema` in the `App\Core\ApiResponseTransformer` `{status, payload, message}` envelope. |
| `contentType` | `string` | `'application/json'` | Media type key under `responses.{status}.content`. |
| `example` | `mixed` | `null` | Optional example response body. |

When `envelope: true` is set, the response schema matches `$this->json(...)` and `ApiResponseTransformer::json()` (see [Response](/response)):

- `status` is `{"type": "string", "enum": ["success"]}` for status codes `< 400`, and `{"type": "string", "enum": ["error"]}` for status codes `>= 400`.
- `payload` uses your normalized `schema`, or `{"type": ["object", "null"]}` when `schema` is empty.
- `message` is `{"type": "string"}`.

When `envelope` is `false`, `schema` is empty, and `example` is `null`, the response entry omits `content` (ideal for `204 No Content`).

```php
#[ApiResponse(
    status: 200,
    description: 'Product details',
    schema: [
        'id' => ['type' => 'integer'],
        'name' => ['type' => 'string'],
        'price' => ['type' => 'number'],
    ],
    envelope: true
)]
#[ApiResponse(status: 404, description: 'Product not found', envelope: true)]
public function show($id) { /* ... */ }
```

### `#[ApiSecurity]`

Declares an OpenAPI security requirement on a controller class or handler method. Repeatable; targets `Attribute::TARGET_CLASS | Attribute::TARGET_METHOD`.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `scheme` | `string` | required | Security scheme name (use `'none'` to clear all security requirements). |
| `scopes` | `array` | `[]` | Optional list of OAuth2 or OIDC scopes. |

```php
#[ApiSecurity(scheme: 'bearerAuth')]
public function show($id) { /* ... */ }

#[ApiSecurity(scheme: 'oauth2', scopes: ['products:write'])]
public function store() { /* ... */ }

#[ApiSecurity(scheme: 'none')]
public function publicHealth() { /* ... */ }
```

### `#[ApiIgnore]`

Excludes an entire controller class or an individual handler method from the generated OpenAPI specification. Single; targets `Attribute::TARGET_CLASS | Attribute::TARGET_METHOD`. Takes no parameters.

```php
#[ApiIgnore]
final class InternalDiagnosticsController extends Controller
{
    public function metrics() { /* ... */ }
}
```

## Middleware-to-security mapping

`App\Core\OpenApi\MiddlewareSecurityMapper` inspects each route's middleware (single class string, middleware instance, or nested arrays from route groups) and maps built-in framework middleware automatically:

| Middleware class | Security scheme name | Generated `components.securitySchemes` definition |
| --- | --- | --- |
| `App\Middlewares\AuthMiddleware` | `sessionAuth` | `type: apiKey`, `in: cookie`, `name: PHPSESSID` |
| `App\Middlewares\Admin\AdminAuthMiddleware` | `adminSessionAuth` | `type: apiKey`, `in: cookie`, `name: PHPSESSID` |
| `App\Middlewares\CsrfMiddleware` | `csrfToken` | `type: apiKey`, `in: header`, `name: X-CSRF-Token` |

Two additional schemes are built in for use with `#[ApiSecurity]`:

| Scheme name | Generated `components.securitySchemes` definition |
| --- | --- |
| `bearerAuth` | `type: http`, `scheme: bearer`, `bearerFormat: JWT` |
| `basicAuth` | `type: http`, `scheme: basic` |

Any other scheme name referenced via `#[ApiSecurity('customKey')]` automatically gets a fallback `apiKey` (`in: header`, `name: Authorization`) definition unless you supply custom definitions programmatically.

`components.securitySchemes` only emits schemes that are referenced by at least one documented operation.

### Combining, overriding, and opting out

- Security requirements from route middleware, class-level `#[ApiSecurity]`, and method-level `#[ApiSecurity]` are merged and deduplicated by scheme name.
- Adding `#[ApiSecurity('none')]` (or an empty scheme name) on a method or class clears **all** security requirements for that operation, including middleware-derived security.

## End-to-end controller example

Register the routes in `app/Http/routes.php`:

```php
use App\Controllers\ProductController;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\CsrfMiddleware;

$router->group(['urlPrefix' => '/api/products'], function () use ($router) {
    $router->get('', [ProductController::class, 'index'])->name('products.index');
    $router->get('{id}', [ProductController::class, 'show'])->name('products.show');
    $router->post('', [ProductController::class, 'store'])
        ->middleware([AuthMiddleware::class, CsrfMiddleware::class])
        ->name('products.store');
    $router->delete('{id}', [ProductController::class, 'destroy'])
        ->middleware(AuthMiddleware::class)
        ->name('products.destroy');
    $router->get('health', [ProductController::class, 'health'])
        ->middleware(AuthMiddleware::class);
    $router->get('internal-sync', [ProductController::class, 'internalSync']);
});
```

Annotate the controller in `app/Controllers/ProductController.php`:

```php
<?php
namespace App\Controllers;

use App\Core\OpenApi\Attributes\ApiBody;
use App\Core\OpenApi\Attributes\ApiIgnore;
use App\Core\OpenApi\Attributes\ApiOperation;
use App\Core\OpenApi\Attributes\ApiParam;
use App\Core\OpenApi\Attributes\ApiResponse;
use App\Core\OpenApi\Attributes\ApiSecurity;
use App\Core\OpenApi\Attributes\ApiTag;
use App\Core\Request;
use App\Core\Response;

#[ApiTag(name: 'Products', description: 'Catalog product endpoints')]
final class ProductController extends Controller
{
    #[ApiOperation(
        summary: 'List products',
        description: 'Returns a paginated list of catalog products.',
        operationId: 'listProducts'
    )]
    #[ApiParam(name: 'page', in: 'query', type: 'integer', description: 'Page number', example: 1)]
    #[ApiParam(name: 'status', in: 'query', type: 'string', enum: ['draft', 'published'])]
    #[ApiResponse(
        status: 200,
        description: 'Paginated products',
        schema: [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'price' => ['type' => 'number'],
                ],
            ],
        ],
        envelope: true
    )]
    public function index(): Response
    {
        return $this->json([]);
    }

    #[ApiOperation(summary: 'Get a product by ID')]
    #[ApiParam(name: 'id', in: 'path', type: 'integer', description: 'Product ID', example: 42)]
    #[ApiResponse(
        status: 200,
        description: 'Product found',
        schema: [
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'price' => ['type' => 'number'],
        ],
        envelope: true
    )]
    #[ApiResponse(status: 404, description: 'Product not found', envelope: true)]
    public function show(string $id): Response
    {
        return $this->json(['id' => (int) $id, 'name' => 'Desk Lamp', 'price' => 49.99]);
    }

    #[ApiOperation(summary: 'Create a product')]
    #[ApiSecurity(scheme: 'bearerAuth')]
    #[ApiBody(
        schema: [
            'type' => 'object',
            'required' => ['name', 'price'],
            'properties' => [
                'name' => ['type' => 'string'],
                'price' => ['type' => 'number', 'minimum' => 0],
            ],
        ],
        description: 'New product payload',
        example: ['name' => 'Desk Lamp', 'price' => 49.99]
    )]
    #[ApiResponse(
        status: 201,
        description: 'Product created',
        schema: ['id' => ['type' => 'integer']],
        envelope: true
    )]
    #[ApiResponse(status: 422, description: 'Validation failed', envelope: true)]
    public function store(): Response
    {
        $name = Request::input('name');

        if (!is_string($name) || trim($name) === '') {
            return $this->json(null, 'error', 422, 'Name is required.');
        }

        return $this->json(['id' => 101], 'success', 201, 'Created');
    }

    #[ApiOperation(summary: 'Delete a product')]
    #[ApiParam(name: 'id', in: 'path', type: 'integer', example: 42)]
    #[ApiResponse(status: 204, description: 'Product deleted')]
    public function destroy(string $id): Response
    {
        return new Response('', 204);
    }

    #[ApiOperation(summary: 'Public health check')]
    #[ApiSecurity(scheme: 'none')]
    #[ApiResponse(status: 200, description: 'Healthy', schema: ['ok' => ['type' => 'boolean']])]
    public function health(): Response
    {
        return Response::json(['ok' => true]);
    }

    #[ApiIgnore]
    public function internalSync(): Response
    {
        return Response::json(['synced' => true]);
    }
}
```

## Programmatic usage

You can compose the OpenAPI classes directly in custom scripts, tests, or custom route registrations:

```php
use App\Core\OpenApi\MiddlewareSecurityMapper;
use App\Core\OpenApi\OpenApiConfig;
use App\Core\OpenApi\OpenApiGenerator;
use App\Core\OpenApi\OpenApiRouteRegistrar;
use App\Core\OpenApi\ScalarUiRenderer;
use App\Core\OpenApi\SwaggerUiRenderer;
use App\Middlewares\ApiKeyMiddleware;

// 1. Build an explicit config (or read from Config/Env with OpenApiConfig::fromEnvironment())
$config = new OpenApiConfig(
    enabled: true,
    docsPath: '/api/docs',
    prefix: '/api',
    title: 'Orders API',
    version: '2.0.0',
    description: 'Internal orders service',
    serverUrl: 'https://api.example.com',
    ui: OpenApiConfig::UI_SWAGGER
);

// 2. Optional: register custom middleware-to-scheme mappings and scheme definitions
$securityMapper = new MiddlewareSecurityMapper(
    middlewareMap: [ApiKeyMiddleware::class => 'apiKeyAuth'],
    schemeDefinitions: [
        'apiKeyAuth' => [
            'type' => 'apiKey',
            'in' => 'header',
            'name' => 'X-API-Key',
            'description' => 'Service API key header.',
        ],
    ]
);

// 3. Generate the OpenAPI array or formatted JSON string
$generator = new OpenApiGenerator(config: $config, securityMapper: $securityMapper);
$specArray = $generator->generate($router->getRouteList());
$specJson = $generator->generateJson($router->getRouteList(), pretty: true);

// 4. Mount docs routes manually on a custom router instance
OpenApiRouteRegistrar::register($router, $config);

// 5. Render the Scalar UI or Swagger UI HTML directly (uses SecurityHeaders::cspNonce() when nonce is null)
$scalarHtml = ScalarUiRenderer::render('/api/docs/openapi.json', $config->title());
$swaggerHtml = SwaggerUiRenderer::render('/api/docs/openapi.json', $config->title());
```

`generateJson()` encodes an empty `paths` list as `{}` (an empty JSON object) to stay valid against the OpenAPI 3.1.0 schema.

## CLI export

Export a static OpenAPI 3.1.0 JSON file from the command line using `docs:generate`:

```bash
php roolith docs:generate
php roolith docs:generate public/openapi.json
php roolith docs:generate /tmp/openapi.json
```

- **Default output path:** `storage/openapi.json` (resolved relative to `APP_ROOT`).
- **Custom path:** relative paths resolve against `APP_ROOT`; absolute paths are written as-is. Missing parent directories are created automatically.
- **Works when `API_DOCS_ENABLED=0`:** `docs:generate` does not require live docs routes to be enabled, so you can keep runtime docs disabled in production while still generating `openapi.json` in CI/CD pipelines, importing into Postman or Insomnia, or running OpenAPI client/SDK code generators.
- **Exit codes:** returns `0` on success and `1` on invalid arguments, invalid paths, or bootstrap failures.

See [CLI](/cli) for the full list of console commands.

## Security and CSP notes

`App\Core\OpenApi\ScalarUiRenderer` renders a self-contained HTML5 document that loads Scalar from `https://cdn.jsdelivr.net/npm/@scalar/api-reference` and attaches the per-request CSP nonce (`App\Core\SecurityHeaders::cspNonce()`) to both `<script>` tags.

`App\Core\OpenApi\SwaggerUiRenderer` renders a self-contained HTML5 document that loads `swagger-ui-dist@5` CSS and JS from `https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/`, mounts into `<div id="swagger-ui"></div>`, safely JSON-encodes `specUrl` in the inline initialization script, and attaches the per-request CSP nonce to both `<script>` tags.

### Working with `SecurityHeaders` and CSP

When `SecurityHeaders::isEnabled()` is true, `OpenApiRouteRegistrar` automatically attaches a route-scoped `Content-Security-Policy` header built by `ScalarUiRenderer::contentSecurityPolicy()` (when `API_DOCS_UI=scalar`) or `SwaggerUiRenderer::contentSecurityPolicy()` (when `API_DOCS_UI=swagger`) on the docs UI response (`GET {API_DOCS_PATH}`). This allows the selected UI's CDN assets, inline styles, and per-request `'nonce-...'` script token **without loosening the global `csp` policy** in `config/config.php` for the rest of your application.

### Production recommendations

- Leave `API_DOCS_ENABLED=0` (or unset) in production so your API surface is not exposed publicly.
- Use `php roolith docs:generate` in CI to publish versioned OpenAPI specs to an internal portal or artifact store.
- If you enable live docs in staging or internal environments, gate `API_DOCS_PATH` and `{API_DOCS_PATH}/openapi.json` behind your reverse proxy, VPN, or IP allowlist.
