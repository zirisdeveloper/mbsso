<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service de limitation des tentatives de connexion (anti-bruteforce) basé sur des fichiers verrouillés.
 */
class RateLimitService
{
    private string $cacheDir;
    private int $maxAttempts;
    private int $lockoutDuration;

    public function __construct(ConfigService $config)
    {
        $this->cacheDir = $config->getStorageDirectory() . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'ratelimit';
        $this->maxAttempts = $config->getMaxLoginAttempts();
        $this->lockoutDuration = $config->getLockoutDuration();
    }

    /**
     * Vérifie si le couple IP/utilisateur est temporairement bloqué.
     *
     * @return int Nombre de secondes restantes avant déblocage (0 si non bloqué).
     */
    public function getRemainingLockoutSeconds(string $ip, string $username): int
    {
        $file = $this->getFilePath($ip, $username);
        if (!is_file($file)) {
            return 0;
        }

        $data = $this->readState($file);
        $now = time();
        $lockedUntil = (int) ($data['locked_until'] ?? 0);

        if ($lockedUntil > $now) {
            return $lockedUntil - $now;
        }

        return 0;
    }

    /**
     * Enregistre un échec d'authentification et active le verrouillage si le seuil est atteint.
     */
    public function recordFailure(string $ip, string $username): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0750, true);
        }

        $file = $this->getFilePath($ip, $username);
        $fp = @fopen($file, 'c+b');
        if ($fp === false) {
            return;
        }

        try {
            if (flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
                if (!is_array($data)) {
                    $data = ['attempts' => 0, 'first_attempt' => time(), 'locked_until' => 0];
                }

                $now = time();
                if (($now - (int) ($data['first_attempt'] ?? 0)) > $this->lockoutDuration) {
                    $data = ['attempts' => 0, 'first_attempt' => $now, 'locked_until' => 0];
                }

                $data['attempts'] = (int) ($data['attempts'] ?? 0) + 1;
                if ($data['attempts'] >= $this->maxAttempts) {
                    $data['locked_until'] = $now + $this->lockoutDuration;
                }

                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($data));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
            @chmod($file, 0640);
        }
    }

    /**
     * Réinitialise le compteur après une connexion réussie.
     */
    public function clear(string $ip, string $username): void
    {
        $file = $this->getFilePath($ip, $username);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function getFilePath(string $ip, string $username): string
    {
        $key = hash('sha256', $ip . '|' . strtolower(trim($username)));
        return $this->cacheDir . DIRECTORY_SEPARATOR . $key . '.json';
    }

    private function readState(string $file): array
    {
        $fp = @fopen($file, 'rb');
        if ($fp === false) {
            return [];
        }
        $data = [];
        if (flock($fp, LOCK_SH)) {
            $raw = stream_get_contents($fp);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return $data;
    }
}

