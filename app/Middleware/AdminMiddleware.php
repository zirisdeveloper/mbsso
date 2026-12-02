<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\LoggerService;
use App\Services\SessionService;

/**
 * Restreint l'accès à l'interface d'administration aux administrateurs authentifiés en mode connecté AD uniquement.
 */
class AdminMiddleware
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
        /** @var LoggerService $logger */
        $logger = $this->container->get(LoggerService::class);
        /** @var View $view */
        $view = $this->container->get(View::class);

        if (!$session->isAdmin()) {
            $user = $session->getUser();
            $logger->security('admin.access_denied', 'Tentative d\'accès non autorisée à l\'administration.', [
                'username' => $user['username'] ?? '-',
                'auth_mode' => $user['auth_mode'] ?? 'none',
                'ip' => $request->getClientIp(),
                'path' => $request->getUriPath(),
            ]);

            if ($request->expectsJson()) {
                return Response::json(['error' => 'forbidden', 'message' => 'Accès administrateur refusé.'], 403);
            }

            return Response::html($view->render('errors/403', ['title' => 'Accès refusé'], 'auth'), 403);
        }

        return $next($request);
    }
}

