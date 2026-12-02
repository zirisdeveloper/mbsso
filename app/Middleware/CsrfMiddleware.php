<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\CsrfService;
use App\Services\LangService;
use App\Services\LoggerService;

/**
 * Valide le jeton anti-CSRF sur les requêtes POST Web.
 */
class CsrfMiddleware
{
    private Container $container;

    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!$request->isPost()) {
            return $next($request);
        }

        /** @var CsrfService $csrf */
        $csrf = $this->container->get(CsrfService::class);
        /** @var LoggerService $logger */
        $logger = $this->container->get(LoggerService::class);
        /** @var LangService $lang */
        $lang = $this->container->get(LangService::class);
        /** @var View $view */
        $view = $this->container->get(View::class);

        $token = $request->post('_csrf_token') ?? $request->getHeader('X-CSRF-Token');
        if (!$csrf->validate($token)) {
            $logger->security('security.csrf.invalid', 'Jeton CSRF invalide ou manquant.', [
                'ip' => $request->getClientIp(),
                'path' => $request->getUriPath(),
            ]);

            if ($request->expectsJson()) {
                return Response::json(['error' => 'csrf_invalid', 'message' => $lang->get('auth.csrf_invalid')], 403);
            }

            return Response::html($view->render('errors/403', [
                'title' => 'Jeton de sécurité invalide',
                'message' => $lang->get('auth.csrf_invalid'),
            ], 'auth'), 403);
        }

        return $next($request);
    }
}

