<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\SessionService;

/**
 * Vérifie que l'utilisateur dispose d'une session authentifiée (online ou offline).
 */
class AuthMiddleware
{
    private Container $container;

    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    public function handle(Request $request, callable $next): Response
    {
        /** @var SessionService $session */
        $session = $this->container->get(SessionService::class);
        /** @var Router $router */
        $router = $this->container->get(Router::class);

        if (!$session->isAuthenticated()) {
            if ($request->expectsJson()) {
                return Response::json(['error' => 'unauthenticated', 'message' => 'Session expirée ou non authentifiée.'], 401);
            }
            return Response::redirect($router->url('auth.login'));
        }

        return $next($request);
    }
}

