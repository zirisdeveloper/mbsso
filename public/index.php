<?php
declare(strict_types=1);

/**
 * Point d'entrée HTTP unique de l'application MBSSO.
 */

use App\Core\Bootstrap;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\View;
use App\Services\LoggerService;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$request = Request::fromGlobals();

try {
    $container = Bootstrap::createContainer();
    /** @var Router $router */
    $router = $container->get(Router::class);
    $response = $router->dispatch($request);
    $response->send($request->isHttps());
} catch (Throwable $ex) {
    // Journalise l'erreur complète côté serveur sans jamais divulguer d'informations sensibles au navigateur
    error_log('[MBSSO CRITICAL] ' . $ex->getMessage());

    if (isset($container) && $container->has(LoggerService::class)) {
        try {
            /** @var LoggerService $logger */
            $logger = $container->get(LoggerService::class);
            $logger->error('app.unhandled_exception', $ex->getMessage(), [
                'file' => basename($ex->getFile()),
                'line' => $ex->getLine(),
            ]);
        } catch (Throwable $ignored) {
        }
    }

    if ($request->expectsJson() || str_contains($request->getUriPath(), '/api/')) {
        Response::json([
            'valid' => false,
            'error' => 'internal_server_error',
            'message' => 'Erreur interne du serveur d\'authentification.',
        ], 500)->send($request->isHttps());
        exit;
    }

    $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Service temporairement indisponible</title>'
        . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f4f6f9;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:1rem}'
        . '.box{background:#fff;border:1px solid #e2e8f0;border-radius:12px;max-width:480px;padding:2rem;box-shadow:0 10px 25px rgba(0,0,0,.06);text-align:center}'
        . 'h1{font-size:1.25rem;margin:0 0 .75rem;color:#b91c1c}p{font-size:.95rem;color:#475569;margin:0;line-height:1.5}</style>'
        . '</head><body><div class="box"><h1>Service temporairement indisponible</h1>'
        . '<p>Une erreur de configuration ou d\'exécution empêche le chargement du portail. Veuillez contacter votre administrateur système.</p>'
        . '</div></body></html>';

    Response::html($html, 500)->send($request->isHttps());
}

