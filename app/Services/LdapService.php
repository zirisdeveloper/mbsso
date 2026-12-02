<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Service de supervision et d'authentification Active Directory via LdapClientInterface.
 */
class LdapService
{
    private ConfigService $config;
    private LoggerService $logger;
    private LdapClientInterface $client;

    public function __construct(ConfigService $config, LoggerService $logger, ?LdapClientInterface $client = null)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->client = $client ?? new NativeLdapClient();
    }

    /**
     * Teste l'état de disponibilité du contrôleur Active Directory.
     */
    public function checkAvailability(): array
    {
        try {
            $ldapConfig = $this->config->getLdapConfig();
        } catch (RuntimeException $ex) {
            $this->logger->error('ldap.config_error', $ex->getMessage());
            return [
                'available' => false,
                'latency_ms' => 0,
                'error_code' => -2,
                'message' => 'Configuration LDAP invalide ou inaccessible.',
            ];
        }

        if (isset($ldapConfig['tls_verify']) && $ldapConfig['tls_verify'] === false) {
            $this->logger->security('ldap.insecure_tls_config', 'tls_verify est désactivé dans ldap.conf : configuration interdite en production.');
        }

        $result = $this->client->checkAvailability($ldapConfig);
        if (!$result['available']) {
            $this->logger->warning('ldap.unavailable', $result['message'], [
                'host' => $ldapConfig['host'] ?? '',
                'port' => $ldapConfig['port'] ?? '',
                'error_code' => $result['error_code'] ?? -1,
            ]);
        }

        return $result;
    }

    /**
     * Authentifie un utilisateur auprès d'Active Directory sans jamais journaliser son mot de passe.
     */
    public function authenticate(string $username, string $password): array
    {
        try {
            $ldapConfig = $this->config->getLdapConfig();
        } catch (RuntimeException $ex) {
            $this->logger->error('ldap.config_error', $ex->getMessage());
            return [
                'status' => 'config_error',
                'username' => $username,
                'detail' => 'Erreur de configuration LDAP.',
            ];
        }

        if (isset($ldapConfig['tls_verify']) && $ldapConfig['tls_verify'] === false && $this->config->isHttpsRequired()) {
            $this->logger->security('ldap.tls_verify_disabled', 'Tentative d\'authentification LDAP avec tls_verify=false bloquée en mode sécurisé.');
            return [
                'status' => 'config_error',
                'username' => $username,
                'detail' => 'La vérification des certificats TLS LDAP doit être activée en production.',
            ];
        }

        $result = $this->client->authenticate($ldapConfig, $username, $password);

        if ($result['status'] === 'unavailable') {
            $this->logger->warning('ldap.unavailable', 'Active Directory injoignable lors de l\'authentification.', [
                'username' => $username,
                'host' => $ldapConfig['host'] ?? '',
                'error_code' => $result['error_code'] ?? -1,
            ]);
        }

        return $result;
    }
}

