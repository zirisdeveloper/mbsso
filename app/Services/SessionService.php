<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service de gestion sécurisée des sessions natives PHP (modes online et offline).
 */
class SessionService
{
    private ConfigService $config;
    private LoggerService $logger;
    private bool $started = false;

    public function __construct(ConfigService $config, LoggerService $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Démarre la session PHP avec les paramètres de sécurité configurés et vérifie son expiration.
     */
    public function start(): void
    {
        if ($this->started) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            $this->enforceTimeout();
            return;
        }

        if (PHP_SAPI === 'cli' && headers_sent()) {
            if (!isset($_SESSION)) {
                $_SESSION = [];
            }
            $this->started = true;
            $this->enforceTimeout();
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');

        $cookiePath = $this->config->getBasePath();
        $cookiePath = $cookiePath === '' ? '/' : $cookiePath;

        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

        $secureCookie = $this->config->isCookieSecure() && $isHttps;

        $sessionName = preg_replace('/[^a-zA-Z0-9]/', '', $this->config->getAppName()) ?: 'MBSSO';
        session_name($sessionName . '_SESSID');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $cookiePath,
            'domain' => '',
            'secure' => $secureCookie,
            'httponly' => $this->config->isCookieHttpOnly(),
            'samesite' => $this->config->getCookieSameSite(),
        ]);

        session_start();
        $this->started = true;
        $this->enforceTimeout();
    }

    /**
     * Initialise une session authentifiée en mode connecté (Active Directory).
     */
    public function establishOnlineSession(array $userInfo): void
    {
        $this->start();
        $this->regenerateId();

        $username = (string) ($userInfo['username'] ?? '');
        $adminUsers = $this->config->getAdminUsers();
        $isAdmin = in_array(strtolower($username), $adminUsers, true);

        $_SESSION = [
            'authenticated' => true,
            'auth_mode' => 'online',
            'username' => $username,
            'display_name' => (string) ($userInfo['display_name'] ?? $username),
            'email' => (string) ($userInfo['email'] ?? ''),
            'groups' => is_array($userInfo['groups'] ?? null) ? $userInfo['groups'] : [],
            'is_admin' => $isAdmin,
            'login_at' => time(),
            'last_activity' => time(),
            'user_agent_hash' => hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
        ];
    }

    /**
     * Initialise une session limitée en mode déconnecté (AD indisponible).
     * L'accès administrateur est systématiquement refusé dans ce mode.
     */
    public function establishOfflineSession(string $username): void
    {
        $this->start();
        $this->regenerateId();

        $_SESSION = [
            'authenticated' => true,
            'auth_mode' => 'offline',
            'username' => $username,
            'display_name' => $username,
            'email' => '',
            'groups' => [],
            'is_admin' => false,
            'login_at' => time(),
            'last_activity' => time(),
            'user_agent_hash' => hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
        ];
    }

    public function regenerateId(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public function isAuthenticated(): bool
    {
        $this->start();
        return !empty($_SESSION['authenticated']) && !empty($_SESSION['username']) && in_array($_SESSION['auth_mode'] ?? '', ['online', 'offline'], true);
    }

    public function isOnline(): bool
    {
        return $this->isAuthenticated() && ($_SESSION['auth_mode'] ?? '') === 'online';
    }

    public function isOffline(): bool
    {
        return $this->isAuthenticated() && ($_SESSION['auth_mode'] ?? '') === 'offline';
    }

    public function isAdmin(): bool
    {
        // En mode déconnecté, les privilèges administrateur sont strictement interdits
        return $this->isOnline() && !empty($_SESSION['is_admin']);
    }

    public function getAuthMode(): ?string
    {
        if (!$this->isAuthenticated()) {
            return null;
        }
        return (string) $_SESSION['auth_mode'];
    }

    public function getUser(): ?array
    {
        if (!$this->isAuthenticated()) {
            return null;
        }
        return [
            'username' => (string) ($_SESSION['username'] ?? ''),
            'display_name' => (string) ($_SESSION['display_name'] ?? $_SESSION['username'] ?? ''),
            'email' => (string) ($_SESSION['email'] ?? ''),
            'auth_mode' => (string) ($_SESSION['auth_mode'] ?? ''),
            'login_at' => (int) ($_SESSION['login_at'] ?? 0),
            'last_activity' => (int) ($_SESSION['last_activity'] ?? 0),
            'is_admin' => $this->isAdmin(),
        ];
    }

    public function setFlash(string $type, string $message): void
    {
        $this->start();
        $_SESSION['_flash'][$type] = $message;
    }

    public function consumeFlash(string $type): ?string
    {
        $this->start();
        if (!isset($_SESSION['_flash'][$type])) {
            return null;
        }
        $msg = (string) $_SESSION['_flash'][$type];
        unset($_SESSION['_flash'][$type]);
        return $msg;
    }

    public function destroy(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (!headers_sent() && ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    [
                        'expires' => time() - 42000,
                        'path' => $params['path'],
                        'domain' => $params['domain'],
                        'secure' => (bool) $params['secure'],
                        'httponly' => (bool) $params['httponly'],
                        'samesite' => $params['samesite'] ?? 'Lax',
                    ]
                );
            }
            session_destroy();
        } else {
            $_SESSION = [];
        }
        $this->started = false;
    }

    /**
     * Vérifie le délai d'inactivité et la durée maximale de session selon le mode (online vs offline).
     */
    private function enforceTimeout(): void
    {
        if (empty($_SESSION['authenticated'])) {
            return;
        }

        $now = time();
        $mode = (string) ($_SESSION['auth_mode'] ?? 'online');
        $timeout = $mode === 'offline'
            ? $this->config->getOfflineSessionTimeout()
            : $this->config->getSessionTimeout();

        $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
        $loginAt = (int) ($_SESSION['login_at'] ?? 0);

        $isExpired = ($lastActivity > 0 && ($now - $lastActivity) > $timeout)
            || ($mode === 'offline' && $loginAt > 0 && ($now - $loginAt) > $timeout);

        if ($isExpired) {
            $username = (string) ($_SESSION['username'] ?? '-');
            $this->logger->info('auth.session.expired', 'Session expirée automatiquement.', [
                'username' => $username,
                'auth_mode' => $mode,
            ]);
            $this->destroy();
            $this->start();
            $this->setFlash('expired', '1');
            return;
        }

        // Vérification cohérence User-Agent (protection supplémentaire contre le vol de session)
        $currentUaHash = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (!empty($_SESSION['user_agent_hash']) && !hash_equals((string) $_SESSION['user_agent_hash'], $currentUaHash)) {
            $this->logger->security('auth.session.ua_mismatch', 'Changement de User-Agent détecté, session invalidée.', [
                'username' => (string) ($_SESSION['username'] ?? '-'),
            ]);
            $this->destroy();
            $this->start();
            return;
        }

        $_SESSION['last_activity'] = $now;
    }
}

