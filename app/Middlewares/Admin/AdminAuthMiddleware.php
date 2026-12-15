<?php
namespace App\Middlewares\Admin;

use App\Core\Storage;
use App\Support\Url;
use Roolith\Route\Interfaces\NextMiddlewareInterface;
use Roolith\Route\Request;
use Roolith\Route\Response;

class AdminAuthMiddleware implements NextMiddlewareInterface
{
    public function process(Request $request, Callable $next): mixed
    {
        if (!Storage::hasSession(APP_ADMIN_SESSION_KEY)) {
            $target = Url::route('admin.auth.login');
            $redirect = new Response();
            $redirect->setStatusCode(303);
            $redirect->redirect($target);

            return $redirect;
        }

        return $next($request);
    }
}
