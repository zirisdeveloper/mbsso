<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Implémentation native ext-ldap pour Active Directory (LDAPS / LDAP+StartTLS).
 * Distingue rigoureusement l'indisponibilité réseau/serveur AD des identifiants invalides.
 */
class NativeLdapClient implements LdapClientInterface
{
    private const UNAVAILABLE_ERRNOS = [-1, -5, -11, 51, 52, 81];

    public function checkAvailability(array $ldapConfig): array
    {
        $start = microtime(true);
        if (!extension_loaded('ldap')) {
            return [
                'available' => false,
                'latency_ms' => 0,
                'error_code' => -99,
                'message' => 'Extension PHP ext-ldap non chargée.',
            ];
        }

        $host = (string) ($ldapConfig['host'] ?? '');
        $port = (int) ($ldapConfig['port'] ?? 636);
        $timeout = max(1, (int) ($ldapConfig['timeout'] ?? 5));

        if (!$this->isTcpReachable($host, $port, $timeout, $tcpError)) {
            return [
                'available' => false,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error_code' => -1,
                'message' => 'Serveur Active Directory injoignable (' . $tcpError . ').',
            ];
        }

        $conn = $this->connectAndConfigure($ldapConfig, $errMsg);
        if ($conn === null) {
            return [
                'available' => false,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error_code' => -1,
                'message' => $errMsg,
            ];
        }

        try {
            $bindDn = trim((string) ($ldapConfig['bind_dn'] ?? ''));
            $bindPass = (string) ($ldapConfig['bind_password'] ?? '');

            if ($bindDn !== '' && $bindPass !== '') {
                $bound = @ldap_bind($conn, $bindDn, $bindPass);
                if (!$bound) {
                    $errno = ldap_errno($conn);
                    if (in_array($errno, self::UNAVAILABLE_ERRNOS, true)) {
                        return [
                            'available' => false,
                            'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                            'error_code' => $errno,
                            'message' => 'Échec de connexion au contrôleur AD (' . ldap_error($conn) . ').',
                        ];
                    }
                    return [
                        'available' => true,
                        'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                        'error_code' => $errno,
                        'message' => 'Contrôleur AD joignable (erreur compte technique : code ' . $errno . ').',
                    ];
                }
            } else {
                $probe = @ldap_read($conn, '', '(objectClass=*)', ['defaultNamingContext'], 0, 1, $timeout);
                $errno = ldap_errno($conn);
                if ($probe === false && in_array($errno, self::UNAVAILABLE_ERRNOS, true)) {
                    return [
                        'available' => false,
                        'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                        'error_code' => $errno,
                        'message' => 'Contrôleur AD non réactif (' . ldap_error($conn) . ').',
                    ];
                }
            }

            return [
                'available' => true,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error_code' => 0,
                'message' => 'Contrôleur Active Directory disponible et opérationnel.',
            ];
        } finally {
            @ldap_unbind($conn);
        }
    }

    public function authenticate(array $ldapConfig, string $username, string $password): array
    {
        if (trim($username) === '' || $password === '') {
            return [
                'status' => 'invalid_credentials',
                'username' => $username,
                'detail' => 'Identifiant ou mot de passe vide.',
            ];
        }

        if (!extension_loaded('ldap')) {
            return [
                'status' => 'unavailable',
                'username' => $username,
                'error_code' => -99,
                'detail' => 'Extension PHP ext-ldap manquante.',
            ];
        }

        $host = (string) ($ldapConfig['host'] ?? '');
        $port = (int) ($ldapConfig['port'] ?? 636);
        $timeout = max(1, (int) ($ldapConfig['timeout'] ?? 5));

        if (!$this->isTcpReachable($host, $port, $timeout, $tcpError)) {
            return [
                'status' => 'unavailable',
                'username' => $username,
                'error_code' => -1,
                'detail' => 'Contrôleur AD injoignable : ' . $tcpError,
            ];
        }

        $conn = $this->connectAndConfigure($ldapConfig, $errMsg);
        if ($conn === null) {
            return [
                'status' => 'unavailable',
                'username' => $username,
                'error_code' => -1,
                'detail' => $errMsg,
            ];
        }

        try {
            $bindDn = trim((string) ($ldapConfig['bind_dn'] ?? ''));
            $bindPass = (string) ($ldapConfig['bind_password'] ?? '');
            $baseDn = (string) ($ldapConfig['base_dn'] ?? '');
            $domain = (string) ($ldapConfig['domain'] ?? '');
            $userAttr = (string) ($ldapConfig['user_attribute'] ?? 'sAMAccountName');

            $userDn = null;
            $userMeta = [
                'username' => $username,
                'display_name' => $username,
                'email' => '',
                'groups' => [],
            ];

            if ($bindDn !== '' && $bindPass !== '') {
                if (!@ldap_bind($conn, $bindDn, $bindPass)) {
                    $errno = ldap_errno($conn);
                    if (in_array($errno, self::UNAVAILABLE_ERRNOS, true)) {
                        return [
                            'status' => 'unavailable',
                            'username' => $username,
                            'error_code' => $errno,
                            'detail' => 'Serveur AD indisponible lors du bind technique.',
                        ];
                    }
                    return [
                        'status' => 'config_error',
                        'username' => $username,
                        'error_code' => $errno,
                        'detail' => 'Échec du bind du compte technique LDAP (code ' . $errno . ').',
                    ];
                }

                $found = $this->searchUser($conn, $baseDn, $userAttr, $username, $ldapConfig);
                if ($found === null) {
                    return [
                        'status' => 'invalid_credentials',
                        'username' => $username,
                        'error_code' => 49,
                        'detail' => 'Utilisateur introuvable dans l\'annuaire AD.',
                    ];
                }

                if ($found['disabled']) {
                    return [
                        'status' => 'account_disabled',
                        'username' => $username,
                        'detail' => 'Compte AD désactivé.',
                    ];
                }

                $userDn = $found['dn'];
                $userMeta = $found['meta'];
            } else {
                // Vérifie d'abord la disponibilité réelle du service LDAP via RootDSE
                $probe = @ldap_read($conn, '', '(objectClass=*)', ['defaultNamingContext'], 0, 1, $timeout);
                $probeErrno = ldap_errno($conn);
                if ($probe === false && in_array($probeErrno, self::UNAVAILABLE_ERRNOS, true)) {
                    return [
                        'status' => 'unavailable',
                        'username' => $username,
                        'error_code' => $probeErrno,
                        'detail' => 'Serveur AD indisponible lors de la sonde RootDSE.',
                    ];
                }

                $userDn = str_contains($username, '@') || str_contains($username, '\\')
                    ? $username
                    : $username . '@' . $domain;
            }

            if (!@ldap_bind($conn, $userDn, $password)) {
                $errno = ldap_errno($conn);
                if (in_array($errno, self::UNAVAILABLE_ERRNOS, true)) {
                    return [
                        'status' => 'unavailable',
                        'username' => $username,
                        'error_code' => $errno,
                        'detail' => 'Serveur AD devenu indisponible pendant l\'authentification.',
                    ];
                }

                return [
                    'status' => 'invalid_credentials',
                    'username' => $username,
                    'error_code' => $errno,
                    'detail' => 'Identifiants Active Directory invalides (code ' . $errno . ').',
                ];
            }

            // Si aucun compte technique n'a été utilisé, tente de lire les attributs avec le bind utilisateur
            if ($bindDn === '' && $baseDn !== '') {
                $found = $this->searchUser($conn, $baseDn, $userAttr, $username, $ldapConfig);
                if ($found !== null) {
                    $userMeta = $found['meta'];
                }
            }

            return [
                'status' => 'success',
                'username' => $userMeta['username'],
                'display_name' => $userMeta['display_name'],
                'email' => $userMeta['email'],
                'groups' => $userMeta['groups'],
            ];
        } finally {
            @ldap_unbind($conn);
        }
    }

    private function isTcpReachable(string $host, int $port, int $timeout, ?string &$errorMsg = null): bool
    {
        $cleanHost = preg_replace('#^ldaps?://#i', '', trim($host));
        $errno = 0;
        $errstr = '';
        $sock = @fsockopen($cleanHost, $port, $errno, $errstr, (float) $timeout);
        if ($sock === false) {
            $errorMsg = $errstr !== '' ? $errstr : 'Connexion TCP refusée ou expirée';
            return false;
        }
        fclose($sock);
        return true;
    }

    /**
     * @return resource|\LDAP\Connection|null
     */
    private function connectAndConfigure(array $ldapConfig, ?string &$errorMsg = null)
    {
        $host = trim((string) ($ldapConfig['host'] ?? ''));
        $port = (int) ($ldapConfig['port'] ?? 636);
        $useTls = strtolower((string) ($ldapConfig['use_tls'] ?? 'ldaps'));
        $timeout = max(1, (int) ($ldapConfig['timeout'] ?? 5));
        $tlsVerify = (bool) ($ldapConfig['tls_verify'] ?? true);
        $caCert = trim((string) ($ldapConfig['tls_ca_cert'] ?? ''));

        $cleanHost = preg_replace('#^ldaps?://#i', '', $host);
        $scheme = $useTls === 'ldaps' || $port === 636 ? 'ldaps://' : 'ldap://';
        $uri = $scheme . $cleanHost . ':' . $port;

        // Vérification stricte des certificats TLS en production
        if (defined('LDAP_OPT_X_TLS_REQUIRE_CERT')) {
            $certPolicy = $tlsVerify ? LDAP_OPT_X_TLS_HARD : LDAP_OPT_X_TLS_NEVER;
            @ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, $certPolicy);
        }
        if ($caCert !== '' && is_file($caCert) && defined('LDAP_OPT_X_TLS_CACERTFILE')) {
            @ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $caCert);
        }

        $conn = @ldap_connect($uri);
        if ($conn === false) {
            $errorMsg = 'Impossible d\'initialiser la connexion LDAP vers ' . $uri;
            return null;
        }

        @ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        @ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        @ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, $timeout);
        @ldap_set_option($conn, LDAP_OPT_TIMELIMIT, $timeout);

        if ($useTls === 'starttls' && $scheme === 'ldap://') {
            if (!@ldap_start_tls($conn)) {
                $errorMsg = 'Échec de la négociation StartTLS : ' . ldap_error($conn);
                @ldap_unbind($conn);
                return null;
            }
        }

        return $conn;
    }

    /**
     * @param resource|\LDAP\Connection $conn
     */
    private function searchUser($conn, string $baseDn, string $userAttr, string $username, array $ldapConfig): ?array
    {
        $shortUser = $username;
        if (str_contains($shortUser, '@')) {
            $shortUser = explode('@', $shortUser, 2)[0];
        } elseif (str_contains($shortUser, '\\')) {
            $parts = explode('\\', $shortUser, 2);
            $shortUser = $parts[1] ?? $shortUser;
        }

        $escapedAttr = ldap_escape($shortUser, '', LDAP_ESCAPE_FILTER);
        $safeAttr = preg_replace('/[^a-zA-Z0-9\-_]/', '', $userAttr) ?: 'sAMAccountName';
        $extraFilter = trim((string) ($ldapConfig['user_filter'] ?? ''));

        $filter = $extraFilter !== ''
            ? "(&({$safeAttr}={$escapedAttr}){$extraFilter})"
            : "(&(objectClass=user)({$safeAttr}={$escapedAttr}))";

        $attrs = ['dn', $safeAttr, 'displayName', 'cn', 'mail', 'memberOf', 'userAccountControl'];
        $search = @ldap_search($conn, $baseDn, $filter, $attrs, 0, 1, max(1, (int) ($ldapConfig['timeout'] ?? 5)));
        if ($search === false) {
            return null;
        }

        $entries = @ldap_get_entries($conn, $search);
        if (!is_array($entries) || ($entries['count'] ?? 0) < 1) {
            return null;
        }

        $entry = $entries[0];
        $uac = (int) ($entry['useraccountcontrol'][0] ?? 0);
        $isDisabled = ($uac & 2) === 2;

        $groups = [];
        if (isset($entry['memberof']) && is_array($entry['memberof'])) {
            $count = (int) ($entry['memberof']['count'] ?? 0);
            for ($i = 0; $i < $count; $i++) {
                if (isset($entry['memberof'][$i])) {
                    $groups[] = (string) $entry['memberof'][$i];
                }
            }
        }

        return [
            'dn' => (string) ($entry['dn'] ?? ''),
            'disabled' => $isDisabled,
            'meta' => [
                'username' => (string) ($entry[strtolower($safeAttr)][0] ?? $shortUser),
                'display_name' => (string) ($entry['displayname'][0] ?? $entry['cn'][0] ?? $shortUser),
                'email' => (string) ($entry['mail'][0] ?? ''),
                'groups' => $groups,
            ],
        ];
    }
}

