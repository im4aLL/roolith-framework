<?php
namespace App\Core\OpenApi;

use App\Middlewares\Admin\AdminAuthMiddleware;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\CsrfMiddleware;

/**
 * Maps framework middlewares and security scheme names to OpenAPI security objects.
 */
final class MiddlewareSecurityMapper
{
    /**
     * Default middleware class to OpenAPI security scheme name map.
     *
     * @var array<string, string>
     */
    private const DEFAULT_MIDDLEWARE_MAP = [
        AuthMiddleware::class => 'sessionAuth',
        AdminAuthMiddleware::class => 'adminSessionAuth',
        CsrfMiddleware::class => 'csrfToken',
    ];

    /**
     * Built-in OpenAPI security scheme definitions.
     *
     * @var array<string, array<string, mixed>>
     */
    private const BUILTIN_SCHEMES = [
        'sessionAuth' => [
            'type' => 'apiKey',
            'in' => 'cookie',
            'name' => 'PHPSESSID',
            'description' => 'Authenticated user session cookie.',
        ],
        'adminSessionAuth' => [
            'type' => 'apiKey',
            'in' => 'cookie',
            'name' => 'PHPSESSID',
            'description' => 'Authenticated admin session cookie.',
        ],
        'csrfToken' => [
            'type' => 'apiKey',
            'in' => 'header',
            'name' => 'X-CSRF-Token',
            'description' => 'CSRF protection token header.',
        ],
        'bearerAuth' => [
            'type' => 'http',
            'scheme' => 'bearer',
            'bearerFormat' => 'JWT',
            'description' => 'Bearer token authentication.',
        ],
        'basicAuth' => [
            'type' => 'http',
            'scheme' => 'basic',
            'description' => 'HTTP Basic authentication.',
        ],
    ];

    /**
     * Custom middleware class to security scheme map.
     *
     * @var array<string, string>
     */
    private array $middlewareMap;

    /**
     * Security scheme definitions keyed by scheme name.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $schemeDefinitions;

    /**
     * Create a security mapper with optional custom middleware and scheme overrides.
     *
     * @param array<string, string> $middlewareMap Additional middleware class => scheme name entries.
     * @param array<string, array<string, mixed>> $schemeDefinitions Additional scheme definitions.
     */
    public function __construct(array $middlewareMap = [], array $schemeDefinitions = [])
    {
        $this->middlewareMap = array_merge(self::DEFAULT_MIDDLEWARE_MAP, $middlewareMap);
        $this->schemeDefinitions = array_merge(self::BUILTIN_SCHEMES, $schemeDefinitions);
    }

    /**
     * Resolve OpenAPI security requirements from a route's middleware configuration.
     *
     * @param mixed $middleware Route middleware value (string, object, or nested array).
     * @return array<int, array<string, array<int, string>>>
     */
    public function resolveFromMiddleware(mixed $middleware): array
    {
        $names = $this->extractMiddlewareClasses($middleware);
        $requirements = [];
        $seen = [];

        foreach ($names as $className) {
            if (!isset($this->middlewareMap[$className])) {
                continue;
            }

            $scheme = $this->middlewareMap[$className];

            if (isset($seen[$scheme])) {
                continue;
            }

            $seen[$scheme] = true;
            $requirements[] = [$scheme => []];
        }

        return $requirements;
    }

    /**
     * Return the OpenAPI securityScheme definition for a referenced scheme name.
     *
     * @param string $schemeName Security scheme name.
     * @return array<string, mixed>
     */
    public function schemeDefinition(string $schemeName): array
    {
        if (isset($this->schemeDefinitions[$schemeName])) {
            return $this->schemeDefinitions[$schemeName];
        }

        return [
            'type' => 'apiKey',
            'in' => 'header',
            'name' => 'Authorization',
            'description' => 'Custom security scheme: ' . $schemeName,
        ];
    }

    /**
     * Flatten route middleware entries into class name strings.
     *
     * @param mixed $middleware Raw middleware value.
     * @return array<int, string>
     */
    private function extractMiddlewareClasses(mixed $middleware): array
    {
        if ($middleware === null || $middleware === '') {
            return [];
        }

        if (is_string($middleware)) {
            return [ltrim(trim($middleware), '\\')];
        }

        if (is_object($middleware)) {
            return [get_class($middleware)];
        }

        if (!is_array($middleware)) {
            return [];
        }

        $classes = [];

        foreach ($middleware as $entry) {
            foreach ($this->extractMiddlewareClasses($entry) as $className) {
                $classes[] = $className;
            }
        }

        return $classes;
    }
}
