<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\UrlService;

/**
 * Routeur HTTP minimaliste prenant en charge le base_path dynamique, les paramètres nommés et les middlewares.
 */
class Router
{
    /** @var array<int, array<string, mixed>> */
    private array $routes = [];

    /** @var array<string, string> */
    private array $namedRoutes = [];

    private Container $container;
    private UrlService $urlService;

    public function __construct(Container $container, UrlService $urlService)
    {
        $this->container = $container;
        $this->urlService = $urlService;
    }

    public function get(string $path, array $handler, array $middlewares = [], ?string $name = null): void
    {
        $this->addRoute('GET', $path, $handler, $middlewares, $name);
    }

    public function post(string $path, array $handler, array $middlewares = [], ?string $name = null): void
    {
        $this->addRoute('POST', $path, $handler, $middlewares, $name);
    }

    private function addRoute(string $method, string $path, array $handler, array $middlewares, ?string $name): void
    {
        $normalized = '/' . trim($path, '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        $pattern = preg_replace('#\{([a-zA-Z0-9_]+)\}#', '(?P<$1>[a-zA-Z0-9_\-\.]+)', $normalized);
        $regex = '#^' . $pattern . '$#';

        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $normalized,
            'regex' => $regex,
            'handler' => $handler,
            'middlewares' => $middlewares,
            'name' => $name,
        ];

        if ($name !== null) {
            $this->namedRoutes[$name] = $normalized;
        }
    }

    /**
     * Génère l'URL relative (incluant base_path) d'une route nommée.
     */
    public function url(string $name, array $params = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new \InvalidArgumentException("Route nommée inconnue : {$name}");
        }

        $path = $this->namedRoutes[$name];
        foreach ($params as $key => $value) {
            $path = str_replace('{' . $key . '}', rawurlencode((string) $value), $path);
        }

        return $this->urlService->path($path);
    }

    /**
     * Extrait le chemin logique relatif au base_path configuré.
     */
    public function resolveRelativePath(string $requestUriPath): string
    {
        $basePath = $this->urlService->getBasePath();
        $path = '/' . ltrim($requestUriPath, '/');

        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
            if ($path === '' || $path === false) {
                $path = '/';
            }
        }

        // Support si le serveur web expose encore /public dans l'URL
        if ($path === '/public' || str_starts_with($path, '/public/')) {
            $path = substr($path, 7);
            if ($path === '' || $path === false) {
                $path = '/';
            }
        }

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /**
     * Dispatch la requête vers le contrôleur et les middlewares correspondants.
     */
    public function dispatch(Request $request): Response
    {
        $method = $request->getMethod();
        $relativePath = $this->resolveRelativePath($request->getUriPath());

        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $relativePath, $matches)) {
                continue;
            }
            $pathMatched = true;

            if ($route['method'] !== $method) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            $coreAction = function (Request $req) use ($route, $params): Response {
                [$controllerClass, $action] = $route['handler'];
                $controller = new $controllerClass($this->container);
                return $controller->$action($req, $params);
            };

            $pipeline = array_reduce(
                array_reverse($route['middlewares']),
                function (callable $next, string $middlewareClass): callable {
                    return function (Request $req) use ($middlewareClass, $next): Response {
                        $middleware = new $middlewareClass($this->container);
                        return $middleware->handle($req, $next);
                    };
                },
                $coreAction
            );

            return $pipeline($request);
        }

        if ($pathMatched) {
            if ($request->expectsJson() || str_starts_with($relativePath, '/api/')) {
                return Response::json(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Méthode HTTP non autorisée.'], 405);
            }
            return Response::html('<h1>405 - Méthode non autorisée</h1>', 405);
        }

        if ($request->expectsJson() || str_starts_with($relativePath, '/api/')) {
            return Response::json(['success' => false, 'error' => 'not_found', 'message' => 'Point de terminaison introuvable.'], 404);
        }

        /** @var View $view */
        $view = $this->container->get(View::class);
        return Response::html($view->render('errors/404', ['title' => 'Page introuvable'], 'auth'), 404);
    }
}

