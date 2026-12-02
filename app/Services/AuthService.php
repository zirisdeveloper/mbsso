<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Orchestrateur principal d'authentification (mode connecté AD et mode déconnecté via auth.env).
 */
class AuthService
{
    private ConfigService $config;
    private LdapService $ldap;
    private SessionService $session;
    private RateLimitService $rateLimit;
    private LoggerService $logger;
    private LangService $lang;

    public function __construct(
        ConfigService $config,
        LdapService $ldap,
        SessionService $session,
        RateLimitService $rateLimit,
        LoggerService $logger,
        LangService $lang
    ) {
        $this->config = $config;
        $this->ldap = $ldap;
        $this->session = $session;
        $this->rateLimit = $rateLimit;
        $this->logger = $logger;
        $this->lang = $lang;
    }

    /**
     * Traite une tentative de connexion depuis le formulaire LOGIN.
     *
     * @return array{outcome: string, message: string, auth_mode?: string}
     */
    public function attemptLogin(string $rawUsername, string $password, string $clientIp): array
    {
        $username = trim($rawUsername);
        if ($username === '' || $password === '') {
            return [
                'outcome' => 'error',
                'message' => $this->lang->get('auth.empty_fields'),
            ];
        }

        $remainingLock = $this->rateLimit->getRemainingLockoutSeconds($clientIp, $username);
        if ($remainingLock > 0) {
            $this->logger->security('auth.login.rate_limited', 'Tentative bloquée par limitation de débit.', [
                'username' => $username,
                'ip' => $clientIp,
                'remaining_seconds' => $remainingLock,
            ]);
            return [
                'outcome' => 'error',
                'message' => $this->lang->get('auth.rate_limited', ['seconds' => $remainingLock]),
            ];
        }

        $this->logger->info('auth.login.attempt', 'Tentative de connexion au portail.', [
            'username' => $username,
            'ip' => $clientIp,
        ]);

        $ldapResult = $this->ldap->authenticate($username, $password);
        $status = $ldapResult['status'] ?? 'unavailable';

        if ($status === 'success') {
            $this->rateLimit->clear($clientIp, $username);
            $this->session->establishOnlineSession($ldapResult);
            $this->logger->info('auth.login.online.success', 'Authentification Active Directory réussie.', [
                'username' => $ldapResult['username'] ?? $username,
                'ip' => $clientIp,
                'auth_mode' => 'online',
            ]);

            return [
                'outcome' => 'online',
                'auth_mode' => 'online',
                'message' => '',
            ];
        }

        // IMPORTANT : Un mauvais mot de passe ou compte désactivé ne doit JAMAIS déclencher le mode déconnecté
        if ($status === 'invalid_credentials') {
            $this->rateLimit->recordFailure($clientIp, $username);
            $this->logger->security('auth.login.failed', 'Échec d\'authentification AD (identifiants invalides).', [
                'username' => $username,
                'ip' => $clientIp,
            ]);

            return [
                'outcome' => 'error',
                'message' => $this->lang->get('auth.invalid_credentials'),
            ];
        }

        if ($status === 'account_disabled') {
            $this->rateLimit->recordFailure($clientIp, $username);
            $this->logger->security('auth.login.account_disabled', 'Tentative sur un compte AD désactivé.', [
                'username' => $username,
                'ip' => $clientIp,
            ]);

            return [
                'outcome' => 'error',
                'message' => $this->lang->get('auth.account_disabled'),
            ];
        }

        if ($status === 'config_error') {
            $this->logger->error('auth.login.ldap_config_error', 'Erreur de configuration LDAP empêchant la connexion.', [
                'username' => $username,
                'ip' => $clientIp,
            ]);

            return [
                'outcome' => 'error',
                'message' => 'Service d\'authentification temporairement indisponible. Contactez l\'administrateur.',
            ];
        }

        // Ici uniquement : AD réellement indisponible -> évaluation du mode déconnecté
        return $this->handleOfflineFallback($username, $clientIp);
    }

    /**
     * Vérifie la présence du username dans auth.env lorsque l'AD est injoignable.
     *
     * @return array{outcome: string, message: string, auth_mode?: string}
     */
    private function handleOfflineFallback(string $username, string $clientIp): array
    {
        try {
            $authConfig = $this->config->getAuthConfig(true);
        } catch (RuntimeException $ex) {
            $this->logger->error('auth.offline.config_error', $ex->getMessage(), [
                'username' => $username,
                'ip' => $clientIp,
            ]);
            return [
                'outcome' => 'error',
                'message' => 'Serveur Active Directory injoignable et mode déconnecté non disponible.',
            ];
        }

        $enabled = (bool) ($authConfig['local_auth']['enabled'] ?? false);
        if (!$enabled) {
            $this->logger->warning('auth.offline.disabled', 'Mode déconnecté désactivé dans auth.env.', [
                'username' => $username,
                'ip' => $clientIp,
            ]);
            return [
                'outcome' => 'error',
                'message' => 'Le serveur Active Directory est injoignable et le mode déconnecté est désactivé.',
            ];
        }

        $allowedUsers = $authConfig['local_auth']['users'] ?? [];
        $caseInsensitive = $this->config->isOfflineCaseInsensitive();

        $matchedUser = $this->findOfflineUser($username, $allowedUsers, $caseInsensitive);
        if ($matchedUser === null) {
            $this->rateLimit->recordFailure($clientIp, $username);
            $this->logger->security('auth.login.offline.unknown_user', 'Tentative en mode déconnecté avec un utilisateur absent de auth.env.', [
                'username' => $username,
                'ip' => $clientIp,
            ]);

            return [
                'outcome' => 'error',
                'message' => $this->lang->get('auth.offline_unknown_user'),
            ];
        }

        $this->rateLimit->clear($clientIp, $username);
        $this->session->establishOfflineSession($matchedUser);
        $this->logger->warning('auth.login.offline.success', 'Accès accordé au portail en mode déconnecté (AD indisponible).', [
            'username' => $matchedUser,
            'ip' => $clientIp,
            'auth_mode' => 'offline',
        ]);

        return [
            'outcome' => 'offline',
            'auth_mode' => 'offline',
            'message' => $this->lang->get('auth.offline_redirect_notice'),
        ];
    }

    /**
     * Recherche un utilisateur dans la liste auth.env après nettoyage des espaces superflus.
     */
    private function findOfflineUser(string $username, array $users, bool $caseInsensitive): ?string
    {
        $needle = trim($username);
        if ($needle === '') {
            return null;
        }

        foreach ($users as $candidate) {
            $cleanCandidate = trim((string) $candidate);
            if ($cleanCandidate === '') {
                continue;
            }
            if ($caseInsensitive) {
                if (strtolower($cleanCandidate) === strtolower($needle)) {
                    return $cleanCandidate;
                }
            } else {
                if ($cleanCandidate === $needle) {
                    return $cleanCandidate;
                }
            }
        }

        return null;
    }

    /**
     * Déconnecte proprement l'utilisateur courant et journalise l'événement.
     */
    public function logout(string $clientIp): void
    {
        $user = $this->session->getUser();
        if ($user !== null) {
            $this->logger->info('auth.logout', 'Déconnexion de l\'utilisateur.', [
                'username' => $user['username'],
                'auth_mode' => $user['auth_mode'],
                'ip' => $clientIp,
            ]);
        }
        $this->session->destroy();
    }
}

