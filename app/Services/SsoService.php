<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Application;
use RuntimeException;

/**
 * Service gérant le déclenchement du SSO (mode online), la redirection locale (mode offline)
 * et la validation serveur-à-serveur des tickets.
 */
class SsoService
{
    private ConfigService $config;
    private SessionService $session;
    private TicketService $ticketService;
    private ApplicationService $appService;
    private UrlService $urlService;
    private LoggerService $logger;

    public function __construct(
        ConfigService $config,
        SessionService $session,
        TicketService $ticketService,
        ApplicationService $appService,
        UrlService $urlService,
        LoggerService $logger
    ) {
        $this->config = $config;
        $this->session = $session;
        $this->ticketService = $ticketService;
        $this->appService = $appService;
        $this->urlService = $urlService;
        $this->logger = $logger;
    }

    /**
     * Détermine l'URL de redirection finale lors du clic sur une application depuis HOME.
     * En mode offline : aucun ticket généré, redirection directe vers login_url locale.
     * En mode online : génération d'un ticket temporaire si SSO actif sur le portail et l'application.
     */
    public function buildLaunchRedirect(Application $app): string
    {
        if (!$app->isActive()) {
            throw new RuntimeException('Application désactivée.');
        }

        // HTTPS obligatoire pour le SSO ; HTTP interne autorisé uniquement pour les liens sans SSO (sso_enabled=false)
        $allowHttp = !$this->config->isHttpsRequired() || !$app->isSsoEnabled();
        $loginUrl = $app->getLoginUrl();

        if (!$this->urlService->isSafeApplicationRedirect($loginUrl, $app->getBaseUrl(), $allowHttp)) {
            $this->logger->security('sso.open_redirect_blocked', 'URL de redirection applicative refusée par contrôle de sécurité.', [
                'application_id' => $app->getApplicationId(),
            ]);
            throw new RuntimeException('URL de destination non autorisée.');
        }

        $user = $this->session->getUser();
        if ($user === null) {
            throw new RuntimeException('Session expirée ou absente.');
        }

        // Règle impérative : aucun SSO en mode déconnecté
        if ($this->session->isOffline()) {
            $this->logger->info('sso.offline_direct_redirect', 'Redirection directe sans SSO en mode déconnecté.', [
                'username' => $user['username'],
                'application_id' => $app->getApplicationId(),
            ]);
            return $loginUrl;
        }

        if (!$this->config->isSsoEnabled() || !$app->isSsoEnabled()) {
            $this->logger->info('sso.disabled_direct_redirect', 'Redirection directe vers l\'application (SSO désactivé).', [
                'username' => $user['username'],
                'application_id' => $app->getApplicationId(),
            ]);
            return $loginUrl;
        }

        $rawTicket = $this->ticketService->createTicket($user, $app);
        return $this->urlService->appendQueryParam($loginUrl, 'ticket', $rawTicket);
    }

    /**
     * Valide une requête serveur-à-serveur POST /api/sso/validate.
     *
     * @return array{http_status: int, payload: array<string, mixed>}
     */
    public function validateServerRequest(array $input, string $clientIp): array
    {
        if (!$this->config->isSsoEnabled()) {
            return [
                'http_status' => 503,
                'payload' => [
                    'valid' => false,
                    'error' => 'sso_disabled',
                    'message' => 'Le service SSO est actuellement désactivé.',
                ],
            ];
        }

        $ticket = trim((string) ($input['ticket'] ?? ''));
        $applicationId = trim((string) ($input['application_id'] ?? ''));
        $clientId = trim((string) ($input['client_id'] ?? ''));
        $clientSecret = (string) ($input['client_secret'] ?? '');

        if ($ticket === '' || $applicationId === '' || $clientId === '' || $clientSecret === '') {
            $this->logger->security('sso.api.invalid_request', 'Requête /api/sso/validate incomplète.', [
                'application_id' => $applicationId,
                'ip' => $clientIp,
            ]);
            return [
                'http_status' => 400,
                'payload' => [
                    'valid' => false,
                    'error' => 'missing_parameters',
                    'message' => 'Paramètres requis manquants (ticket, application_id, client_id, client_secret).',
                ],
            ];
        }

        $app = $this->appService->findById($applicationId);
        if ($app === null || !$app->isActive() || !$app->isSsoEnabled()) {
            $this->logger->security('sso.api.unauthorized_app', 'Application inconnue, inactive ou sans SSO lors de la validation.', [
                'application_id' => $applicationId,
                'ip' => $clientIp,
            ]);
            return [
                'http_status' => 403,
                'payload' => [
                    'valid' => false,
                    'error' => 'application_unauthorized',
                    'message' => 'Application non autorisée pour le SSO.',
                ],
            ];
        }

        // Authentifie l'application appelante avant de consommer le ticket
        if (!hash_equals($app->getClientId(), $clientId) || !$app->verifyClientSecret($clientSecret)) {
            $this->logger->security('sso.api.client_auth_failed', 'Échec d\'authentification du client applicatif sur /api/sso/validate.', [
                'application_id' => $applicationId,
                'client_id' => $clientId,
                'ip' => $clientIp,
            ]);
            return [
                'http_status' => 401,
                'payload' => [
                    'valid' => false,
                    'error' => 'invalid_client_credentials',
                    'message' => 'Identifiants client applicatif invalides.',
                ],
            ];
        }

        $result = $this->ticketService->consumeTicket($ticket, $applicationId);
        if (empty($result['valid'])) {
            $errorCode = (string) ($result['error'] ?? 'ticket_invalid');
            $httpCode = $errorCode === 'application_mismatch' ? 403 : 401;
            return [
                'http_status' => $httpCode,
                'payload' => [
                    'valid' => false,
                    'error' => $errorCode,
                    'message' => 'Ticket SSO invalide, expiré ou déjà utilisé.',
                ],
            ];
        }

        $ticketData = $result['data'];
        return [
            'http_status' => 200,
            'payload' => [
                'valid' => true,
                'user' => [
                    'username' => $ticketData['username'],
                    'display_name' => $ticketData['display_name'],
                    'email' => $ticketData['email'],
                ],
                'session_vars' => $app->resolveSessionVariables($ticketData),
                'application_id' => $ticketData['application_id'],
                'issued_at' => $ticketData['issued_at'],
                'validated_at' => $ticketData['validated_at'],
            ],
        ];
    }
}

