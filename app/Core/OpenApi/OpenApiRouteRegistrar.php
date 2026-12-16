<?php
namespace App\Core\OpenApi;

use App\Core\Response;
use App\Core\SecurityHeaders;
use Roolith\Route\Interfaces\RouterInterface;

/**
 * Conditionally mounts the docs UI and OpenAPI JSON routes when opted in.
 */
final class OpenApiRouteRegistrar
{
    /**
     * Register OpenAPI docs routes on the router when enabled in configuration.
     *
     * @param RouterInterface $router Application router after app routes have been loaded.
     * @param OpenApiConfig|null $config Optional explicit config (defaults to OpenApiConfig::fromEnvironment()).
     * @return bool True when routes were mounted, false when disabled.
     */
    public static function register(RouterInterface $router, ?OpenApiConfig $config = null): bool
    {
        $resolvedConfig = $config ?? OpenApiConfig::fromEnvironment();

        if (!$resolvedConfig->isEnabled()) {
            return false;
        }

        $docsPath = $resolvedConfig->docsPath();
        $specPath = $resolvedConfig->specPath();

        $router->get($specPath, static function () use ($router, $resolvedConfig): Response {
            $routes = method_exists($router, 'getRouteList') ? $router->getRouteList() : [];
            /** @var array<int, array<string, mixed>> $routeList */
            $routeList = is_array($routes) ? $routes : [];
            $generator = new OpenApiGenerator($resolvedConfig);
            $json = $generator->generateJson($routeList, true);

            return new Response($json, 200, ['Content-Type' => 'application/json; charset=UTF-8']);
        });

        $router->get($docsPath, static function () use ($resolvedConfig, $specPath): Response {
            $isSwagger = $resolvedConfig->ui() === OpenApiConfig::UI_SWAGGER;
            $html = $isSwagger
                ? SwaggerUiRenderer::render($specPath, $resolvedConfig->title())
                : ScalarUiRenderer::render($specPath, $resolvedConfig->title());
            $headers = [];

            if (SecurityHeaders::isEnabled()) {
                $headers['Content-Security-Policy'] = $isSwagger
                    ? SwaggerUiRenderer::contentSecurityPolicy()
                    : ScalarUiRenderer::contentSecurityPolicy();
            }

            return Response::html($html, 200, $headers);
        });

        return true;
    }
}
