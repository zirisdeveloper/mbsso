<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ApplicationService;
use App\Services\SsoService;
use RuntimeException;

/**
 * Contrôleur gérant le lancement des applications (SSO online / redirection locale offline)
 * et l'endpoint API serveur-à-serveur POST /api/sso/validate.
 */
class SsoController extends BaseController
{
    public function launch(Request $request, array $params = []): Response
    {
        $appId = trim((string) ($params['id'] ?? ''));

        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);
        /** @var SsoService $ssoService */
        $ssoService = $this->container->get(SsoService::class);

        $app = $appService->findById($appId);
        if ($app === null || !$app->isActive()) {
            $this->logger()->warning('sso.launch.unknown_app', 'Tentative d\'accès à une application inexistante ou désactivée.', [
                'application_id' => $appId,
                'ip' => $request->getClientIp(),
            ]);
            $this->session()->setFlash('error', 'L\'application demandée est indisponible ou désactivée.');
            return Response::redirect($this->router()->url('home.index'));
        }

        $user = $this->session()->getUser();
        $username = (string) ($user['username'] ?? '');
        if ($user === null || !$app->isAllowedForUser($username)) {
            $this->logger()->security('sso.launch.forbidden_user', 'Tentative d\'accès à une application non autorisée par users_filter.', [
                'application_id' => $appId,
                'username' => $username !== '' ? $username : '-',
                'ip' => $request->getClientIp(),
            ]);
            $this->session()->setFlash('error', 'Vous n\'êtes pas autorisé à accéder à cette application.');
            return Response::redirect($this->router()->url('home.index'));
        }

        try {
            $targetUrl = $ssoService->buildLaunchRedirect($app);
        } catch (RuntimeException $ex) {
            $this->logger()->error('sso.launch.failed', $ex->getMessage(), [
                'application_id' => $appId,
            ]);
            $this->session()->setFlash('error', 'Impossible de lancer cette application (configuration de redirection invalide).');
            return Response::redirect($this->router()->url('home.index'));
        }

        // Referrer-Policy: no-referrer évite toute fuite éventuelle via l'en-tête Referer
        return Response::redirect($targetUrl, 302)
            ->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function validate(Request $request, array $params = []): Response
    {
        if ($this->config()->isHttpsRequired() && PHP_SAPI !== 'cli' && !$request->isHttps()) {
            $this->logger()->security('sso.api.insecure_transport', 'Requête /api/sso/validate rejetée : HTTPS obligatoire.', [
                'ip' => $request->getClientIp(),
            ]);
            return Response::json([
                'valid' => false,
                'error' => 'https_required',
                'message' => 'La validation SSO requiert exclusivement le protocole HTTPS.',
            ], 403);
        }

        $input = $request->getJsonOrPost();

        // Support optionnel de HTTP Basic Auth pour client_id / client_secret
        $authHeader = $request->getHeader('Authorization');
        if ($authHeader !== null && stripos($authHeader, 'Basic ') === 0) {
            $decoded = base64_decode(substr($authHeader, 6), true);
            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$basicId, $basicSecret] = explode(':', $decoded, 2);
                $input['client_id'] = $input['client_id'] ?? $basicId;
                $input['client_secret'] = $input['client_secret'] ?? $basicSecret;
            }
        }

        /** @var SsoService $ssoService */
        $ssoService = $this->container->get(SsoService::class);
        $result = $ssoService->validateServerRequest($input, $request->getClientIp());

        return Response::json($result['payload'], $result['http_status']);
    }
}

