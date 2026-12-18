<?php
namespace App\Middlewares;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response as AppResponse;
use Roolith\Route\Interfaces\NextMiddlewareInterface;
use Roolith\Route\Request as RouterRequest;
use Roolith\Route\Response as VendorResponse;

/**
 * CSRF middleware for state-changing routes (vendor native next-style).
 */
class CsrfMiddleware implements NextMiddlewareInterface
{
    /**
     * Methods requiring a CSRF token.
     *
     * @var array<int, string>
     */
    private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Check the token for state-changing methods, else delegate.
     *
     * @param RouterRequest $request Current router request.
     * @param callable $next Next handler receiving the request.
     * @return mixed Next result for safe methods or valid tokens, vendor 403 Response otherwise.
     */
    public function process(RouterRequest $request, callable $next): mixed
    {
        $method = strtoupper((string) $request->getRequestMethod());

        if (!in_array($method, self::PROTECTED_METHODS, true)) {
            return $next($request);
        }

        $candidate = Csrf::tokenFromRequest();

        if (!Csrf::validate($candidate)) {
            if (Request::ajax()) {
                return AppResponse::json([
                    'success' => false,
                    'message' => 'Invalid CSRF token.',
                ], 403);
            }

            $forbidden = new VendorResponse();
            $forbidden->setStatusCode(403);
            $forbidden->renderBody('Invalid CSRF token.');

            return $forbidden;
        }

        $result = $next($request);

        if ($result instanceof VendorResponse) {
            return $result->setHeader('X-CSRF-Validated', '1');
        }

        if ($result instanceof AppResponse) {
            return $result->withHeader('X-CSRF-Validated', '1');
        }

        return $result;
    }
}
