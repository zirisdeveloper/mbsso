<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Application;
use RuntimeException;

/**
 * Service de génération, stockage sécurisé par fichiers (/run/mbsso/tickets) et consommation atomique des tickets SSO.
 * N'utilise aucune base de données et ne stocke jamais les tickets bruts sur disque.
 */
class TicketService
{
    private string $ticketDir;
    private int $ttl;
    private LoggerService $logger;

    public function __construct(ConfigService $config, LoggerService $logger)
    {
        $this->ticketDir = $config->getTicketDirectory();
        $this->ttl = $config->getTicketTtl();
        $this->logger = $logger;
    }

    /**
     * Génère un ticket cryptographiquement aléatoire et enregistre uniquement son empreinte SHA-256.
     */
    public function createTicket(array $user, Application $app): string
    {
        $this->ensureDirectory();
        $this->cleanupExpired();

        $rawTicket = bin2hex(random_bytes(32));
        $ticketHash = hash('sha256', $rawTicket);
        $now = time();

        $payload = [
            'ticket_hash' => $ticketHash,
            'username' => (string) ($user['username'] ?? ''),
            'display_name' => (string) ($user['display_name'] ?? $user['username'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'application_id' => $app->getApplicationId(),
            'created_at' => $now,
            'expires_at' => $now + $this->ttl,
            'used' => false,
        ];

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('Échec de sérialisation du ticket SSO.');
        }

        $targetPath = $this->getTicketPath($ticketHash);
        $tmpPath = $this->ticketDir . DIRECTORY_SEPARATOR . '.tmp_' . bin2hex(random_bytes(8));

        if (file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
            @unlink($tmpPath);
            throw new RuntimeException('Impossible d\'écrire le ticket SSO temporaire.');
        }

        @chmod($tmpPath, 0600);
        if (!@rename($tmpPath, $targetPath)) {
            @unlink($tmpPath);
            throw new RuntimeException('Impossible de finaliser le fichier ticket SSO.');
        }

        $this->logger->info('sso.ticket.issued', 'Ticket SSO généré pour l\'application cible.', [
            'username' => $payload['username'],
            'application_id' => $payload['application_id'],
            'ticket_hash_prefix' => substr($ticketHash, 0, 12),
            'ttl' => $this->ttl,
        ]);

        return $rawTicket;
    }

    /**
     * Valide et consomme de façon atomique un ticket SSO à usage unique.
     *
     * @return array{valid: bool, error?: string, data?: array<string, mixed>}
     */
    public function consumeTicket(string $rawTicket, string $expectedApplicationId): array
    {
        if (strlen($rawTicket) !== 64 || !ctype_xdigit($rawTicket)) {
            $this->logger->security('sso.ticket.rejected', 'Format de ticket SSO invalide.', [
                'application_id' => $expectedApplicationId,
            ]);
            return ['valid' => false, 'error' => 'invalid_ticket_format'];
        }

        $ticketHash = hash('sha256', $rawTicket);
        $hashPrefix = substr($ticketHash, 0, 12);
        $ticketPath = $this->getTicketPath($ticketHash);

        // Consommation atomique : rename() garantit qu'un seul processus concurrent peut acquérir le fichier.
        $lockPath = $ticketPath . '.consuming.' . bin2hex(random_bytes(6));
        if (!is_file($ticketPath) || !@rename($ticketPath, $lockPath)) {
            $this->logger->security('sso.ticket.rejected', 'Ticket SSO introuvable ou déjà consommé (tentative de rejeu possible).', [
                'application_id' => $expectedApplicationId,
                'ticket_hash_prefix' => $hashPrefix,
            ]);
            return ['valid' => false, 'error' => 'ticket_not_found_or_used'];
        }

        try {
            $raw = @file_get_contents($lockPath);
        } finally {
            @unlink($lockPath);
        }

        if ($raw === false || $raw === '') {
            return ['valid' => false, 'error' => 'ticket_unreadable'];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['valid' => false, 'error' => 'ticket_corrupted'];
        }

        if (!empty($data['used']) || !hash_equals($ticketHash, (string) ($data['ticket_hash'] ?? ''))) {
            $this->logger->security('sso.ticket.rejected', 'Incohérence ou réutilisation détectée sur un ticket.', [
                'application_id' => $expectedApplicationId,
                'ticket_hash_prefix' => $hashPrefix,
            ]);
            return ['valid' => false, 'error' => 'ticket_invalid'];
        }

        if ((int) ($data['expires_at'] ?? 0) < time()) {
            $this->logger->warning('sso.ticket.rejected', 'Ticket SSO expiré refusé.', [
                'application_id' => $expectedApplicationId,
                'username' => $data['username'] ?? '-',
                'ticket_hash_prefix' => $hashPrefix,
            ]);
            return ['valid' => false, 'error' => 'ticket_expired'];
        }

        $ticketAppId = (string) ($data['application_id'] ?? '');
        if (!hash_equals($ticketAppId, $expectedApplicationId)) {
            $this->logger->security('sso.ticket.rejected', 'Tentative de validation d\'un ticket destiné à une autre application.', [
                'expected_application_id' => $expectedApplicationId,
                'ticket_application_id' => $ticketAppId,
                'username' => $data['username'] ?? '-',
                'ticket_hash_prefix' => $hashPrefix,
            ]);
            return ['valid' => false, 'error' => 'application_mismatch'];
        }

        $this->logger->info('sso.ticket.validated', 'Ticket SSO validé et consommé avec succès.', [
            'application_id' => $expectedApplicationId,
            'username' => $data['username'] ?? '-',
            'ticket_hash_prefix' => $hashPrefix,
        ]);

        return [
            'valid' => true,
            'data' => [
                'username' => (string) ($data['username'] ?? ''),
                'display_name' => (string) ($data['display_name'] ?? ''),
                'email' => (string) ($data['email'] ?? ''),
                'application_id' => $ticketAppId,
                'issued_at' => (int) ($data['created_at'] ?? 0),
                'validated_at' => time(),
            ],
        ];
    }

    /**
     * Supprime les fichiers de tickets expirés ou verrouillés abandonnés.
     */
    public function cleanupExpired(): int
    {
        if (!is_dir($this->ticketDir)) {
            return 0;
        }

        $removed = 0;
        $now = time();
        $files = glob($this->ticketDir . DIRECTORY_SEPARATOR . '*.json');
        if (is_array($files)) {
            foreach ($files as $file) {
                $raw = @file_get_contents($file);
                if ($raw === false) {
                    continue;
                }
                $data = json_decode($raw, true);
                $expiresAt = is_array($data) ? (int) ($data['expires_at'] ?? 0) : 0;
                if ($expiresAt === 0 || $expiresAt < $now) {
                    if (@unlink($file)) {
                        $removed++;
                    }
                }
            }
        }

        // Nettoyage d'éventuels fichiers .consuming.* orphelins (> 60s)
        $locks = glob($this->ticketDir . DIRECTORY_SEPARATOR . '*.consuming.*');
        if (is_array($locks)) {
            foreach ($locks as $lockFile) {
                $mtime = @filemtime($lockFile);
                if ($mtime !== false && ($now - $mtime) > 60) {
                    @unlink($lockFile);
                }
            }
        }

        return $removed;
    }

    public function countActiveTickets(): int
    {
        if (!is_dir($this->ticketDir)) {
            return 0;
        }
        $this->cleanupExpired();
        $files = glob($this->ticketDir . DIRECTORY_SEPARATOR . '*.json');
        return is_array($files) ? count($files) : 0;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->ticketDir)) {
            if (!@mkdir($this->ticketDir, 0700, true) && !is_dir($this->ticketDir)) {
                throw new RuntimeException("Impossible de créer le répertoire des tickets SSO : {$this->ticketDir}");
            }
        }
        if (!is_writable($this->ticketDir)) {
            throw new RuntimeException("Répertoire des tickets SSO non accessible en écriture : {$this->ticketDir}");
        }
    }

    private function getTicketPath(string $ticketHash): string
    {
        return $this->ticketDir . DIRECTORY_SEPARATOR . $ticketHash . '.json';
    }
}

