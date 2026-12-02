<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Modèle métier représentant une application d'entreprise enregistrée dans le portail.
 */
class Application
{
    private string $applicationId;
    private string $applicationName;
    private string $description;
    private string $baseUrl;
    private string $loginUrl;
    private bool $ssoEnabled;
    private string $ssoValidateUrl;
    private string $clientId;
    private string $clientSecretHash;
    private string $legacyClientSecret;
    private string $logo;
    private string $category;
    private string $status;
    private string $usersFilter;
    /** @var array<string, mixed> */
    private array $sessionMapping;

    public function __construct(array $data)
    {
        $this->applicationId = trim((string) ($data['application_id'] ?? ''));
        $this->applicationName = trim((string) ($data['application_name'] ?? ''));
        $this->description = trim((string) ($data['description'] ?? ''));
        $this->baseUrl = rtrim(trim((string) ($data['base_url'] ?? '')), '/');
        $this->loginUrl = trim((string) ($data['login_url'] ?? ''));
        $this->ssoEnabled = (bool) ($data['sso_enabled'] ?? true);
        $this->ssoValidateUrl = trim((string) ($data['sso_validate_url'] ?? ''));
        $this->clientId = trim((string) ($data['client_id'] ?? ''));
        $this->clientSecretHash = (string) ($data['client_secret_hash'] ?? '');
        $this->legacyClientSecret = (string) ($data['client_secret'] ?? '');
        $this->logo = trim((string) ($data['logo'] ?? ''));
        $this->category = trim((string) ($data['category'] ?? 'AUTRES APPLICATIONS'));
        $status = strtolower(trim((string) ($data['status'] ?? 'active')));
        $this->status = in_array($status, ['active', 'inactive'], true) ? $status : 'inactive';
        $this->usersFilter = self::normalizeUsersFilter($data['users_filter'] ?? '');
        $this->sessionMapping = self::normalizeSessionMapping($data['session_mapping'] ?? []);
    }

    /**
     * Normalise et valide le mapping des variables de session applicatives.
     *
     * @return array<string, mixed>
     */
    public static function normalizeSessionMapping($raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $key => $value) {
            $k = trim((string) $key);
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/', $k) !== 1) {
                continue;
            }
            if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
                $clean[$k] = $value;
            }
        }
        return $clean;
    }

    /**
     * Normalise la liste users_filter (chaîne séparée par des virgules ou tableau).
     */
    public static function normalizeUsersFilter($raw): string
    {
        $items = is_array($raw) ? $raw : explode(',', (string) $raw);
        $clean = [];
        foreach ($items as $item) {
            $u = trim((string) $item);
            if ($u !== '' && !in_array(strtolower($u), array_map('strtolower', $clean), true)) {
                $clean[] = $u;
            }
        }
        return implode(',', $clean);
    }

    public function getApplicationId(): string
    {
        return $this->applicationId;
    }

    public function getApplicationName(): string
    {
        return $this->applicationName;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getLoginUrl(): string
    {
        return $this->loginUrl;
    }

    public function isSsoEnabled(): bool
    {
        return $this->ssoEnabled;
    }

    public function getSsoValidateUrl(): string
    {
        return $this->ssoValidateUrl;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getLogo(): string
    {
        return $this->logo;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function getUsersFilter(): string
    {
        return $this->usersFilter;
    }

    /**
     * Retourne la liste des utilisateurs autorisés en minuscules (tableau vide = tous).
     *
     * @return array<int, string>
     */
    public function getAllowedUsers(): array
    {
        if ($this->usersFilter === '') {
            return [];
        }
        return array_values(array_filter(array_map(
            static fn(string $u): string => strtolower(trim($u)),
            explode(',', $this->usersFilter)
        ), static fn(string $u): bool => $u !== ''));
    }

    /**
     * Indique si l'application est visible et accessible pour un utilisateur donné.
     * Si users_filter est vide, tous les utilisateurs sont autorisés.
     */
    public function isAllowedForUser(?string $username): bool
    {
        $allowed = $this->getAllowedUsers();
        if ($allowed === []) {
            return true;
        }
        if ($username === null || trim($username) === '') {
            return false;
        }
        return in_array(strtolower(trim($username)), $allowed, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSessionMapping(): array
    {
        return $this->sessionMapping;
    }

    /**
     * Résout les variables de session configurées en remplaçant les placeholders utilisateur.
     *
     * @return array<string, mixed>
     */
    public function resolveSessionVariables(array $userContext): array
    {
        $replacements = [
            '{username}' => (string) ($userContext['username'] ?? ''),
            '{display_name}' => (string) ($userContext['display_name'] ?? $userContext['username'] ?? ''),
            '{email}' => (string) ($userContext['email'] ?? ''),
            '{application_id}' => $this->applicationId,
        ];

        $resolved = [];
        foreach ($this->sessionMapping as $key => $value) {
            if (is_string($value)) {
                $resolved[$key] = strtr($value, $replacements);
            } else {
                $resolved[$key] = $value;
            }
        }
        return $resolved;
    }

    /**
     * Vérifie le secret applicatif transmis par l'application cliente.
     */
    public function verifyClientSecret(string $providedSecret): bool
    {
        if ($providedSecret === '') {
            return false;
        }

        if ($this->clientSecretHash !== '') {
            return password_verify($providedSecret, $this->clientSecretHash);
        }

        if ($this->legacyClientSecret !== '') {
            return hash_equals($this->legacyClientSecret, $providedSecret);
        }

        return false;
    }

    /**
     * Sérialise l'application pour la persistance JSON (avec secret haché uniquement).
     */
    public function toStorageArray(): array
    {
        $hash = $this->clientSecretHash;
        if ($hash === '' && $this->legacyClientSecret !== '') {
            $hash = password_hash($this->legacyClientSecret, PASSWORD_DEFAULT);
        }

        return [
            'application_id' => $this->applicationId,
            'application_name' => $this->applicationName,
            'description' => $this->description,
            'base_url' => $this->baseUrl,
            'login_url' => $this->loginUrl,
            'sso_enabled' => $this->ssoEnabled,
            'sso_validate_url' => $this->ssoValidateUrl,
            'client_id' => $this->clientId,
            'client_secret_hash' => $hash,
            'logo' => $this->logo,
            'category' => $this->category,
            'status' => $this->status,
            'users_filter' => $this->usersFilter,
            'session_mapping' => $this->sessionMapping,
        ];
    }

    /**
     * Retourne une représentation sans secret pour les vues et l'administration.
     */
    public function toSafeArray(): array
    {
        return [
            'application_id' => $this->applicationId,
            'application_name' => $this->applicationName,
            'description' => $this->description,
            'base_url' => $this->baseUrl,
            'login_url' => $this->loginUrl,
            'sso_enabled' => $this->ssoEnabled,
            'sso_validate_url' => $this->ssoValidateUrl,
            'client_id' => $this->clientId,
            'has_secret' => $this->clientSecretHash !== '' || $this->legacyClientSecret !== '',
            'logo' => $this->logo,
            'category' => $this->category,
            'status' => $this->status,
            'users_filter' => $this->usersFilter,
            'session_mapping' => $this->sessionMapping,
        ];
    }
}

