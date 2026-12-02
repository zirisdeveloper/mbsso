<?php
declare(strict_types=1);

namespace Tests;

use App\Services\LdapClientInterface;

/**
 * Client LDAP simulé permettant de tester les modes online, mauvais identifiants et panne AD
 * sans arrêter le contrôleur de domaine réel.
 */
class MockLdapClient implements LdapClientInterface
{
    private string $mode = 'available';

    /** @var array<string, array{password: string, display_name: string, email: string}> */
    private array $users = [
        'j.dupont' => [
            'password' => 'MotDePasseValide123!',
            'display_name' => 'Jean Dupont',
            'email' => 'j.dupont@entreprise.dz',
        ],
        'admin.sso' => [
            'password' => 'AdminSecret123!',
            'display_name' => 'Administrateur SSO',
            'email' => 'admin.sso@entreprise.dz',
        ],
    ];

    public function setMode(string $mode): void
    {
        $this->mode = $mode;
    }

    public function checkAvailability(array $ldapConfig): array
    {
        if ($this->mode === 'unavailable') {
            return [
                'available' => false,
                'latency_ms' => 5001,
                'error_code' => -1,
                'message' => 'Simulation : serveur AD injoignable (timeout).',
            ];
        }

        return [
            'available' => true,
            'latency_ms' => 4,
            'error_code' => 0,
            'message' => 'Simulation : serveur AD disponible.',
        ];
    }

    public function authenticate(array $ldapConfig, string $username, string $password): array
    {
        if ($this->mode === 'unavailable') {
            return [
                'status' => 'unavailable',
                'username' => $username,
                'error_code' => -1,
                'detail' => 'Simulation : contrôleur AD injoignable.',
            ];
        }

        $key = strtolower(trim($username));
        if (!isset($this->users[$key]) || !hash_equals($this->users[$key]['password'], $password)) {
            return [
                'status' => 'invalid_credentials',
                'username' => $username,
                'error_code' => 49,
                'detail' => 'Simulation : identifiants invalides.',
            ];
        }

        $u = $this->users[$key];
        return [
            'status' => 'success',
            'username' => $key,
            'display_name' => $u['display_name'],
            'email' => $u['email'],
            'groups' => ['CN=Users,DC=entreprise,DC=dz'],
        ];
    }
}

