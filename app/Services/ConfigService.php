<?php
declare(strict_types=1);

namespace App\Services;

use JsonException;
use RuntimeException;

/**
 * Service central de chargement, validation et accès aux fichiers de configuration JSON externes.
 */
class ConfigService
{
    public const DEFAULT_MAIN_CONFIG_PATH = '/etc/ziriapps/mbsso-config.env';
    public const DEFAULT_LDAP_CONFIG_PATH = '/etc/mbsso/ldap.conf';

    private string $mainConfigPath;
    private array $mainConfig = [];
    private ?array $ldapConfig = null;
    private ?array $authConfig = null;

    public function __construct(?string $mainConfigPath = null)
    {
        $envPath = $_SERVER['MBSSO_CONFIG_PATH'] ?? getenv('MBSSO_CONFIG_PATH');
        if ($mainConfigPath !== null && $mainConfigPath !== '') {
            $this->mainConfigPath = $mainConfigPath;
        } elseif (is_string($envPath) && trim($envPath) !== '') {
            $this->mainConfigPath = trim($envPath);
        } else {
            $this->mainConfigPath = self::DEFAULT_MAIN_CONFIG_PATH;
        }

        $this->loadMainConfig();
    }

    /**
     * Charge et valide le fichier principal de configuration JSON (.env).
     */
    private function loadMainConfig(): void
    {
        $data = $this->readJsonFile($this->mainConfigPath, 'configuration principale');

        $requiredPaths = [
            'application.name',
            'deployment.base_path',
            'deployment.base_url',
            'security.session_timeout',
            'security.offline_session_timeout',
            'sso.ticket_ttl',
            'sso.ticket_directory',
            'paths.auth_config',
            'paths.applications_config',
            'paths.log_directory',
        ];

        foreach ($requiredPaths as $dotKey) {
            if (!$this->hasNestedKey($data, $dotKey)) {
                throw new RuntimeException("Paramètre obligatoire manquant dans {$this->mainConfigPath} : {$dotKey}");
            }
        }

        if (!is_string($data['application']['name']) || trim($data['application']['name']) === '') {
            throw new RuntimeException("Paramètre invalide : application.name doit être une chaîne non vide.");
        }

        if ((int) $data['security']['session_timeout'] <= 0 || (int) $data['security']['offline_session_timeout'] <= 0) {
            throw new RuntimeException("Paramètres invalides : les timeouts de session doivent être strictement positifs.");
        }

        if ((int) $data['sso']['ticket_ttl'] <= 0) {
            throw new RuntimeException("Paramètre invalide : sso.ticket_ttl doit être strictement positif.");
        }

        $this->mainConfig = $data;
    }

    /**
     * Lit et décode un fichier JSON en levant une exception explicite pour les journaux.
     */
    public function readJsonFile(string $path, string $label = 'configuration'): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("Fichier de {$label} introuvable : {$path}");
        }
        if (!is_readable($path)) {
            throw new RuntimeException("Fichier de {$label} illisible (permissions insuffisantes) : {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("Échec de lecture du fichier de {$label} : {$path}");
        }

        // Supprime un éventuel BOM UTF-8
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $ex) {
            throw new RuntimeException("JSON invalide dans le fichier de {$label} ({$path}) : " . $ex->getMessage(), 0, $ex);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException("Le contenu JSON de {$path} doit être un objet.");
        }

        return $decoded;
    }

    /**
     * Écrit un tableau en JSON formaté de manière atomique et sécurisée.
     */
    public function writeJsonFile(string $path, array $data, int $mode = 0640): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException("Impossible de créer le répertoire cible : {$dir}");
        }

        try {
            $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $ex) {
            throw new RuntimeException("Erreur d'encodage JSON : " . $ex->getMessage(), 0, $ex);
        }

        $tmpFile = $dir . DIRECTORY_SEPARATOR . '.' . basename($path) . '.tmp.' . bin2hex(random_bytes(6));
        if (file_put_contents($tmpFile, $encoded . "\n", LOCK_EX) === false) {
            @unlink($tmpFile);
            throw new RuntimeException("Impossible d'écrire le fichier temporaire : {$tmpFile}");
        }

        @chmod($tmpFile, $mode);

        if (!@rename($tmpFile, $path)) {
            @unlink($tmpFile);
            throw new RuntimeException("Impossible de remplacer le fichier de configuration : {$path}");
        }
    }

    public function getMainConfigPath(): string
    {
        return $this->mainConfigPath;
    }

    public function get(string $dotKey, $default = null)
    {
        $segments = explode('.', $dotKey);
        $current = $this->mainConfig;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }
        return $current;
    }

    public function getAppName(): string
    {
        return trim((string) $this->get('application.name', 'MBSSO'));
    }

    public function getAppDescription(): string
    {
        return (string) $this->get('application.description', 'Portail centralisé d\'authentification');
    }

    public function getAppVersion(): string
    {
        return (string) $this->get('application.version', '1.0.0');
    }

    public function getFooterText(): string
    {
        $default = $this->getAppName() . ' — Portail d\'authentification centralisé';
        return (string) $this->get('application.footer_text', $default);
    }

    public function getDefaultLocale(): string
    {
        return (string) $this->get('application.default_locale', 'fr');
    }

    /**
     * Retourne la liste des comptes AD autorisés à accéder à l'interface d'administration.
     *
     * @return array<int, string>
     */
    public function getAdminUsers(): array
    {
        $admins = $this->get('application.admin_users', []);
        if (!is_array($admins)) {
            return [];
        }
        return array_values(array_filter(array_map(static function ($item): string {
            return strtolower(trim((string) $item));
        }, $admins), static fn(string $v): bool => $v !== ''));
    }

    public function getBasePath(): string
    {
        $basePath = trim((string) $this->get('deployment.base_path', ''));
        if ($basePath === '' || $basePath === '/') {
            return '';
        }
        return '/' . trim($basePath, '/');
    }

    public function getBaseUrl(): string
    {
        return rtrim((string) $this->get('deployment.base_url', 'https://localhost'), '/');
    }

    public function getSessionTimeout(): int
    {
        return (int) $this->get('security.session_timeout', 1800);
    }

    public function getOfflineSessionTimeout(): int
    {
        return (int) $this->get('security.offline_session_timeout', 900);
    }

    public function isCookieSecure(): bool
    {
        return (bool) $this->get('security.cookie_secure', true);
    }

    public function isCookieHttpOnly(): bool
    {
        return (bool) $this->get('security.cookie_httponly', true);
    }

    public function getCookieSameSite(): string
    {
        $val = (string) $this->get('security.cookie_samesite', 'Lax');
        return in_array($val, ['Strict', 'Lax', 'None'], true) ? $val : 'Lax';
    }

    public function isCsrfEnabled(): bool
    {
        return (bool) $this->get('security.csrf_enabled', true);
    }

    public function getMaxLoginAttempts(): int
    {
        return max(1, (int) $this->get('security.max_login_attempts', 5));
    }

    public function getLockoutDuration(): int
    {
        return max(30, (int) $this->get('security.lockout_duration', 300));
    }

    public function isHttpsRequired(): bool
    {
        return (bool) $this->get('security.require_https', true);
    }

    public function isSsoEnabled(): bool
    {
        return (bool) $this->get('sso.enabled', true);
    }

    public function getTicketTtl(): int
    {
        return max(5, (int) $this->get('sso.ticket_ttl', 30));
    }

    public function getTicketDirectory(): string
    {
        return rtrim((string) $this->get('sso.ticket_directory', '/run/mbsso/tickets'), '/\\');
    }

    public function getAuthConfigPath(): string
    {
        return (string) $this->get('paths.auth_config', '/etc/mbsso/auth.env');
    }

    public function getApplicationsConfigPath(): string
    {
        return (string) $this->get('paths.applications_config', '/etc/mbsso/applications.json');
    }

    public function getLdapConfigPath(): string
    {
        return (string) $this->get('paths.ldap_config', self::DEFAULT_LDAP_CONFIG_PATH);
    }

    public function getLogDirectory(): string
    {
        return rtrim((string) $this->get('paths.log_directory', '/var/log/mbsso'), '/\\');
    }

    public function getStorageDirectory(): string
    {
        $configured = (string) $this->get('paths.storage_directory', '');
        if ($configured !== '') {
            return rtrim($configured, '/\\');
        }
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage';
    }

    public function isOfflineCaseInsensitive(): bool
    {
        return (bool) $this->get('offline.case_insensitive', true);
    }

    /**
     * Charge et valide la configuration LDAP depuis /etc/mbsso/ldap.conf (ou le chemin configuré).
     */
    public function getLdapConfig(bool $reload = false): array
    {
        if ($this->ldapConfig !== null && !$reload) {
            return $this->ldapConfig;
        }

        $path = $this->getLdapConfigPath();
        $data = $this->readJsonFile($path, 'LDAP');

        foreach (['host', 'port', 'base_dn', 'domain', 'user_attribute'] as $required) {
            if (!isset($data[$required]) || (is_string($data[$required]) && trim($data[$required]) === '')) {
                throw new RuntimeException("Paramètre LDAP obligatoire manquant dans {$path} : {$required}");
            }
        }

        $this->ldapConfig = $data;
        return $this->ldapConfig;
    }

    /**
     * Charge et valide le fichier auth.env utilisé en mode déconnecté.
     */
    public function getAuthConfig(bool $reload = false): array
    {
        if ($this->authConfig !== null && !$reload) {
            return $this->authConfig;
        }

        $path = $this->getAuthConfigPath();
        $data = $this->readJsonFile($path, 'auth.env (mode déconnecté)');

        if (!isset($data['local_auth']) || !is_array($data['local_auth'])) {
            throw new RuntimeException("Section 'local_auth' manquante dans {$path}");
        }

        if (!isset($data['local_auth']['users']) || !is_array($data['local_auth']['users'])) {
            throw new RuntimeException("Liste 'local_auth.users' invalide ou manquante dans {$path}");
        }

        $this->authConfig = $data;
        return $this->authConfig;
    }

    /**
     * Retourne un résumé non sensible de la configuration pour l'interface d'administration.
     */
    public function getSafeAdminSummary(): array
    {
        $ldapSummary = [
            'config_readable' => false,
            'host' => 'Non configuré',
            'port' => null,
            'use_tls' => null,
            'base_dn' => null,
            'domain' => null,
            'user_attribute' => null,
            'tls_verify' => null,
            'timeout' => null,
        ];

        try {
            $ldap = $this->getLdapConfig();
            $ldapSummary = [
                'config_readable' => true,
                'host' => (string) ($ldap['host'] ?? ''),
                'port' => (int) ($ldap['port'] ?? 636),
                'use_tls' => (string) ($ldap['use_tls'] ?? 'ldaps'),
                'base_dn' => (string) ($ldap['base_dn'] ?? ''),
                'domain' => (string) ($ldap['domain'] ?? ''),
                'user_attribute' => (string) ($ldap['user_attribute'] ?? 'sAMAccountName'),
                'tls_verify' => (bool) ($ldap['tls_verify'] ?? true),
                'timeout' => (int) ($ldap['timeout'] ?? 5),
            ];
        } catch (RuntimeException $ex) {
            $ldapSummary['error'] = 'Configuration LDAP invalide ou illisible';
        }

        return [
            'application' => [
                'name' => $this->getAppName(),
                'description' => $this->getAppDescription(),
                'version' => $this->getAppVersion(),
                'default_locale' => $this->getDefaultLocale(),
            ],
            'deployment' => [
                'base_path' => $this->getBasePath() === '' ? '/' : $this->getBasePath(),
                'base_url' => $this->getBaseUrl(),
            ],
            'security' => [
                'session_timeout' => $this->getSessionTimeout(),
                'offline_session_timeout' => $this->getOfflineSessionTimeout(),
                'cookie_secure' => $this->isCookieSecure(),
                'cookie_httponly' => $this->isCookieHttpOnly(),
                'cookie_samesite' => $this->getCookieSameSite(),
                'csrf_enabled' => $this->isCsrfEnabled(),
                'max_login_attempts' => $this->getMaxLoginAttempts(),
                'lockout_duration' => $this->getLockoutDuration(),
            ],
            'sso' => [
                'enabled' => $this->isSsoEnabled(),
                'ticket_ttl' => $this->getTicketTtl(),
                'ticket_directory_writable' => is_dir($this->getTicketDirectory()) && is_writable($this->getTicketDirectory()),
            ],
            'paths_status' => [
                'main_config' => is_readable($this->mainConfigPath),
                'ldap_config' => is_readable($this->getLdapConfigPath()),
                'auth_config' => is_readable($this->getAuthConfigPath()),
                'applications_config' => is_readable($this->getApplicationsConfigPath()) && is_writable($this->getApplicationsConfigPath()),
                'log_directory' => is_dir($this->getLogDirectory()) && is_writable($this->getLogDirectory()),
            ],
            'ldap' => $ldapSummary,
            'runtime' => [
                'php_version' => PHP_VERSION,
                'extensions' => [
                    'ldap' => extension_loaded('ldap'),
                    'openssl' => extension_loaded('openssl'),
                    'json' => extension_loaded('json'),
                    'mbstring' => extension_loaded('mbstring'),
                ],
            ],
        ];
    }

    private function hasNestedKey(array $data, string $dotKey): bool
    {
        $segments = explode('.', $dotKey);
        $current = $data;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return false;
            }
            $current = $current[$segment];
        }
        return true;
    }
}

