<?php
namespace App\Core\OpenApi;

use App\Core\Discovery\DiscoveryRouteRegistrar;
use App\Core\OpenApi\Attributes\ApiBody;
use App\Core\OpenApi\Attributes\ApiOperation;
use App\Core\OpenApi\Attributes\ApiParam;
use App\Core\OpenApi\Attributes\ApiResponse;
use App\Core\OpenApi\Attributes\ApiSecurity;
use App\Core\OpenApi\Attributes\ApiTag;
use stdClass;

/**
 * Generates an OpenAPI 3.1.0 specification from Roolith router route definitions and PHP attributes.
 */
final class OpenApiGenerator
{
    /**
     * HTTP methods recognized as OpenAPI Path Item operations.
     *
     * @var array<int, string>
     */
    private const SUPPORTED_METHODS = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head'];

    private OpenApiConfig $config;
    private RouteAttributeReader $attributeReader;
    private MiddlewareSecurityMapper $securityMapper;
    private OpenApiSchemaBuilder $schemaBuilder;

    /**
     * Create an OpenAPI generator with optional collaborators.
     *
     * @param OpenApiConfig|null $config Documentation configuration.
     * @param RouteAttributeReader|null $attributeReader Reflection attribute reader.
     * @param MiddlewareSecurityMapper|null $securityMapper Middleware to security scheme mapper.
     * @param OpenApiSchemaBuilder|null $schemaBuilder Schema, parameter, and response builder.
     */
    public function __construct(
        ?OpenApiConfig $config = null,
        ?RouteAttributeReader $attributeReader = null,
        ?MiddlewareSecurityMapper $securityMapper = null,
        ?OpenApiSchemaBuilder $schemaBuilder = null
    ) {
        $this->config = $config ?? OpenApiConfig::fromEnvironment();
        $this->attributeReader = $attributeReader ?? new RouteAttributeReader();
        $this->securityMapper = $securityMapper ?? new MiddlewareSecurityMapper();
        $this->schemaBuilder = $schemaBuilder ?? new OpenApiSchemaBuilder();
    }

    /**
     * Generate an OpenAPI 3.1.0 specification array from a router route list.
     *
     * @param array<int, array<string, mixed>> $routes Route list from Router::getRouteList().
     * @return array<string, mixed>
     */
    public function generate(array $routes): array
    {
        $paths = [];
        $tagMap = [];
        $usedSchemes = [];
        $usedOperationIds = [];

        foreach ($routes as $route) {
            if (!$this->isDocumentableRoute($route)) {
                continue;
            }

            $rawPath = (string) ($route['path'] ?? '/');
            $method = strtolower((string) ($route['method'] ?? 'get'));

            if (!in_array($method, self::SUPPORTED_METHODS, true)) {
                continue;
            }

            $normalizedPath = $this->normalizeOpenApiPath($rawPath);

            if ($this->isExcludedPath($normalizedPath)) {
                continue;
            }

            $meta = $this->attributeReader->read($route['execute'] ?? null);

            if ($meta['ignored']) {
                continue;
            }

            $tags = $this->resolveTags($meta['tags'], $meta['shortClass'], $normalizedPath, $tagMap);
            $operation = $this->buildOperation($route, $rawPath, $normalizedPath, $method, $meta, $tags, $usedOperationIds, $usedSchemes);

            $paths[$normalizedPath][$method] = $operation;
        }

        return $this->assembleDocument($paths, $tagMap, $usedSchemes);
    }

    /**
     * Generate a JSON-encoded OpenAPI 3.1.0 specification string.
     *
     * @param array<int, array<string, mixed>> $routes Route list from Router::getRouteList().
     * @param bool $pretty Pretty-print JSON output.
     * @return string
     */
    public function generateJson(array $routes, bool $pretty = true): string
    {
        $spec = $this->generate($routes);

        if ($spec['paths'] === []) {
            $spec['paths'] = new stdClass();
        }

        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $encoded = json_encode($spec, $flags);

        return is_string($encoded) ? $encoded : '{}';
    }

    /**
     * Determine whether a route entry is eligible for OpenAPI documentation.
     *
     * @param array<string, mixed> $route Single route entry.
     * @return bool
     */
    private function isDocumentableRoute(array $route): bool
    {
        if (isset($route['redirect'])) {
            return false;
        }

        return isset($route['path']) && is_string($route['path']) && isset($route['method']) && is_string($route['method']);
    }

    /**
     * Check whether a normalized route path should be excluded by docs paths or prefix filter.
     *
     * @param string $normalizedPath Normalized OpenAPI path.
     * @return bool
     */
    private function isExcludedPath(string $normalizedPath): bool
    {
        if ($normalizedPath === $this->config->docsPath() || $normalizedPath === $this->config->specPath()) {
            return true;
        }

        if (in_array(strtolower($normalizedPath), DiscoveryRouteRegistrar::DISCOVERY_PATHS, true)) {
            return true;
        }

        $prefix = $this->config->prefix();

        if ($prefix === '') {
            return false;
        }

        return $normalizedPath !== $prefix && !str_starts_with($normalizedPath, $prefix . '/');
    }

    /**
     * Normalize a router path into OpenAPI format (leading slash, `{param?}` -> `{param}`).
     *
     * @param string $path Raw route path.
     * @return string
     */
    private function normalizeOpenApiPath(string $path): string
    {
        $trimmed = trim($path);
        $normalized = '/' . ltrim($trimmed, '/');

        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        return (string) preg_replace('/\{([^}?]+)\?\}/', '{$1}', $normalized);
    }

    /**
     * Build a single OpenAPI Operation Object.
     *
     * @param array<string, mixed> $route Raw route entry.
     * @param string $rawPath Original route path (preserving `{param?}`).
     * @param string $normalizedPath OpenAPI-normalized path.
     * @param string $method Lowercased HTTP method.
     * @param array{
     *     class: string|null,
     *     shortClass: string|null,
     *     method: string|null,
     *     ignored: bool,
     *     tags: array<int, ApiTag>,
     *     operation: ApiOperation|null,
     *     params: array<int, ApiParam>,
     *     body: ApiBody|null,
     *     responses: array<int, ApiResponse>,
     *     security: array<int, ApiSecurity>
     * } $meta Extracted attribute metadata.
     * @param array<int, string> $tags Resolved tag names.
     * @param array<string, int> $usedOperationIds Tracker for unique operationId generation.
     * @param array<string, bool> $usedSchemes Tracker for referenced security schemes.
     * @return array<string, mixed>
     */
    private function buildOperation(
        array $route,
        string $rawPath,
        string $normalizedPath,
        string $method,
        array $meta,
        array $tags,
        array &$usedOperationIds,
        array &$usedSchemes
    ): array {
        $opAttr = $meta['operation'];
        $routeName = isset($route['name']) && is_string($route['name']) ? trim($route['name']) : '';

        $operation = [
            'tags' => $tags,
            'summary' => $this->resolveSummary($opAttr, $method, $normalizedPath),
            'operationId' => $this->resolveOperationId($opAttr, $routeName, $meta['shortClass'], $meta['method'], $method, $normalizedPath, $usedOperationIds),
        ];

        if ($opAttr !== null && trim($opAttr->description) !== '') {
            $operation['description'] = trim($opAttr->description);
        }

        if ($opAttr !== null && $opAttr->deprecated) {
            $operation['deprecated'] = true;
        }

        $parameters = $this->schemaBuilder->buildParameters($rawPath, $meta['params']);

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if ($meta['body'] !== null) {
            $operation['requestBody'] = $this->schemaBuilder->buildRequestBody($meta['body']);
        }

        $operation['responses'] = $this->schemaBuilder->buildResponses($meta['responses']);

        $security = $this->resolveSecurity($route['middleware'] ?? null, $meta['security'], $usedSchemes);

        if ($security !== []) {
            $operation['security'] = $security;
        }

        return $operation;
    }

    /**
     * Resolve operation summary from attribute or fallback to method + path.
     *
     * @param ApiOperation|null $opAttr Operation attribute.
     * @param string $method Lowercased HTTP method.
     * @param string $normalizedPath OpenAPI path.
     * @return string
     */
    private function resolveSummary(?ApiOperation $opAttr, string $method, string $normalizedPath): string
    {
        if ($opAttr !== null && trim($opAttr->summary) !== '') {
            return trim($opAttr->summary);
        }

        return strtoupper($method) . ' ' . $normalizedPath;
    }

    /**
     * Resolve a unique operationId from attribute, route name, controller/method, or method+path.
     *
     * @param ApiOperation|null $opAttr Operation attribute.
     * @param string $routeName Named route identifier.
     * @param string|null $shortClass Controller short name.
     * @param string|null $handlerMethod Controller method name.
     * @param string $httpMethod Lowercased HTTP method.
     * @param string $normalizedPath OpenAPI path.
     * @param array<string, int> $usedOperationIds Counter map for deduplication.
     * @return string
     */
    private function resolveOperationId(
        ?ApiOperation $opAttr,
        string $routeName,
        ?string $shortClass,
        ?string $handlerMethod,
        string $httpMethod,
        string $normalizedPath,
        array &$usedOperationIds
    ): string {
        if ($opAttr !== null && $opAttr->operationId !== null && trim($opAttr->operationId) !== '') {
            $base = trim($opAttr->operationId);
        } elseif ($routeName !== '') {
            $base = (string) preg_replace('/[^a-zA-Z0-9_]+/', '_', $routeName);
        } elseif ($shortClass !== null && $handlerMethod !== null) {
            $base = $shortClass . '_' . $handlerMethod;
        } else {
            $slug = trim((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $normalizedPath), '_');
            $base = $httpMethod . ($slug !== '' ? '_' . $slug : '_root');
        }

        $base = trim($base, '_');

        if ($base === '') {
            $base = $httpMethod . '_operation';
        }

        if (!isset($usedOperationIds[$base])) {
            $usedOperationIds[$base] = 1;

            return $base;
        }

        $usedOperationIds[$base]++;

        return $base . '_' . $usedOperationIds[$base];
    }

    /**
     * Resolve operation tags and register tag descriptions in the document tag map.
     *
     * @param array<int, ApiTag> $tagAttributes Declared ApiTag attributes.
     * @param string|null $shortClass Controller short name.
     * @param string $normalizedPath OpenAPI path.
     * @param array<string, string> $tagMap Document-wide tag name => description map.
     * @return array<int, string>
     */
    private function resolveTags(array $tagAttributes, ?string $shortClass, string $normalizedPath, array &$tagMap): array
    {
        $names = [];

        foreach ($tagAttributes as $tag) {
            $name = trim($tag->name);

            if ($name === '') {
                continue;
            }

            if (!in_array($name, $names, true)) {
                $names[] = $name;
            }

            if (!isset($tagMap[$name]) || ($tagMap[$name] === '' && trim($tag->description) !== '')) {
                $tagMap[$name] = trim($tag->description);
            }
        }

        if ($names !== []) {
            return $names;
        }

        $defaultTag = $this->inferDefaultTag($shortClass, $normalizedPath);

        if (!isset($tagMap[$defaultTag])) {
            $tagMap[$defaultTag] = '';
        }

        return [$defaultTag];
    }

    /**
     * Infer a default tag from controller short name or first static path segment.
     *
     * @param string|null $shortClass Controller short name.
     * @param string $normalizedPath OpenAPI path.
     * @return string
     */
    private function inferDefaultTag(?string $shortClass, string $normalizedPath): string
    {
        if ($shortClass !== null && $shortClass !== '') {
            $stripped = (string) preg_replace('/Controller$/', '', $shortClass);

            return $stripped !== '' ? $stripped : $shortClass;
        }

        foreach (explode('/', trim($normalizedPath, '/')) as $segment) {
            if ($segment === '' || str_starts_with($segment, '{')) {
                continue;
            }

            return ucfirst($segment);
        }

        return 'Default';
    }

    /**
     * Resolve security requirements from route middleware and ApiSecurity attributes.
     *
     * @param mixed $middleware Route middleware entry.
     * @param array<int, ApiSecurity> $securityAttributes Declared ApiSecurity attributes.
     * @param array<string, bool> $usedSchemes Tracker for referenced security schemes.
     * @return array<int, array<string, array<int, string>>>
     */
    private function resolveSecurity(mixed $middleware, array $securityAttributes, array &$usedSchemes): array
    {
        foreach ($securityAttributes as $attr) {
            $scheme = trim($attr->scheme);

            if ($scheme === '' || strtolower($scheme) === 'none') {
                return [];
            }
        }

        $requirements = $this->securityMapper->resolveFromMiddleware($middleware);
        $seen = [];

        foreach ($requirements as $req) {
            foreach (array_keys($req) as $schemeName) {
                $seen[$schemeName] = true;
            }
        }

        foreach ($securityAttributes as $attr) {
            $scheme = trim($attr->scheme);

            if (isset($seen[$scheme])) {
                continue;
            }

            $seen[$scheme] = true;
            $requirements[] = [$scheme => array_values($attr->scopes)];
        }

        foreach (array_keys($seen) as $schemeName) {
            $usedSchemes[$schemeName] = true;
        }

        return $requirements;
    }

    /**
     * Assemble the top-level OpenAPI 3.1.0 document array.
     *
     * @param array<string, array<string, array<string, mixed>>> $paths Collected Path Items.
     * @param array<string, string> $tagMap Collected tag names and descriptions.
     * @param array<string, bool> $usedSchemes Collected referenced security scheme names.
     * @return array<string, mixed>
     */
    private function assembleDocument(array $paths, array $tagMap, array $usedSchemes): array
    {
        $info = [
            'title' => $this->config->title(),
            'version' => $this->config->version(),
        ];

        if ($this->config->description() !== '') {
            $info['description'] = $this->config->description();
        }

        $doc = [
            'openapi' => '3.1.0',
            'info' => $info,
        ];

        if ($this->config->serverUrl() !== '') {
            $doc['servers'] = [
                ['url' => $this->config->serverUrl()],
            ];
        }

        if ($tagMap !== []) {
            $tags = [];

            foreach ($tagMap as $name => $description) {
                $tagEntry = ['name' => $name];

                if ($description !== '') {
                    $tagEntry['description'] = $description;
                }

                $tags[] = $tagEntry;
            }

            $doc['tags'] = $tags;
        }

        $doc['paths'] = $paths;

        if ($usedSchemes !== []) {
            $schemes = [];

            foreach (array_keys($usedSchemes) as $schemeName) {
                $schemes[$schemeName] = $this->securityMapper->schemeDefinition($schemeName);
            }

            $doc['components'] = [
                'securitySchemes' => $schemes,
            ];
        }

        return $doc;
    }
}
