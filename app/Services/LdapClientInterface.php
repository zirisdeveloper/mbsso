<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Interface d'abstraction du client LDAP/Active Directory permettant le découplage et les tests d'indisponibilité AD.
 */
interface LdapClientInterface
{
    /**
     * Vérifie la disponibilité technique du serveur Active Directory.
     *
     * @return array{available: bool, latency_ms: int, error_code: int, message: string}
     */
    public function checkAvailability(array $ldapConfig): array;

    /**
     * Tente d'authentifier un utilisateur auprès de l'Active Directory.
     *
     * @return array{
     *   status: string,
     *   username: string,
     *   display_name?: string,
     *   email?: string,
     *   groups?: array<int, string>,
     *   error_code?: int,
     *   detail?: string
     * }
     */
    public function authenticate(array $ldapConfig, string $username, string $password): array;
}

