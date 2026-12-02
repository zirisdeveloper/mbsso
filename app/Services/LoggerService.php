<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service de journalisation structurée multi-niveaux avec rotation quotidienne et masquage des secrets.
 */
class LoggerService
{
    public const LEVEL_INFO = 'INFO';
    public const LEVEL_WARNING = 'WARNING';
    public const LEVEL_ERROR = 'ERROR';
    public const LEVEL_SECURITY = 'SECURITY';

    private const SENSITIVE_KEYS = [
        'password',
        'bind_password',
        'secret',
        'client_secret',
        'client_secret_hash',
        'ticket',
        'raw_ticket',
        'authorization',
        'cookie',
        'token',
        'csrf_token',
    ];

    private string $logDirectory;
    private string $appName;
    private int $retentionDays;

    public function __construct(ConfigService $config, int $retentionDays = 90)
    {
        $this->logDirectory = $config->getLogDirectory();
        $this->appName = $config->getAppName();
        $this->retentionDays = max(1, $retentionDays);
    }

    public function info(string $event, string $message, array $context = []): void
    {
        $this->log(self::LEVEL_INFO, $event, $message, $context);
    }

    public function warning(string $event, string $message, array $context = []): void
    {
        $this->log(self::LEVEL_WARNING, $event, $message, $context);
    }

    public function error(string $event, string $message, array $context = []): void
    {
        $this->log(self::LEVEL_ERROR, $event, $message, $context);
    }

    public function security(string $event, string $message, array $context = []): void
    {
        $this->log(self::LEVEL_SECURITY, $event, $message, $context);
    }

    /**
     * Écrit une entrée JSON structurée dans le fichier journal du jour.
     */
    public function log(string $level, string $event, string $message, array $context = []): void
    {
        $level = strtoupper($level);
        if (!in_array($level, [self::LEVEL_INFO, self::LEVEL_WARNING, self::LEVEL_ERROR, self::LEVEL_SECURITY], true)) {
            $level = self::LEVEL_INFO;
        }

        if (!is_dir($this->logDirectory)) {
            @mkdir($this->logDirectory, 0750, true);
        }

        $safeContext = $this->sanitizeContext($context);
        $entry = [
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'local_time' => date('Y-m-d H:i:s'),
            'level' => $level,
            'application' => $this->appName,
            'event' => $event,
            'message' => $this->scrubMessage($message),
            'ip' => $safeContext['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'cli'),
            'username' => $safeContext['username'] ?? ($_SESSION['username'] ?? '-'),
            'context' => $safeContext,
        ];

        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line === false) {
            return;
        }

        $file = $this->getLogFileForDate(date('Y-m-d'));
        $isNew = !is_file($file);

        $fp = @fopen($file, 'ab');
        if ($fp !== false) {
            if (flock($fp, LOCK_EX)) {
                fwrite($fp, $line . "\n");
                fflush($fp);
                flock($fp, LOCK_UN);
            }
            fclose($fp);
            if ($isNew) {
                @chmod($file, 0640);
                $this->rotateOldLogs();
            }
        } else {
            // Repli vers error_log PHP si le répertoire de logs est temporairement inaccessible
            error_log('[' . $this->appName . '] [' . $level . '] ' . $entry['message']);
        }
    }

    public function getLogFileForDate(string $date): string
    {
        $safeDate = preg_replace('/[^0-9\-]/', '', $date);
        return $this->logDirectory . DIRECTORY_SEPARATOR . 'mbsso-' . $safeDate . '.log';
    }

    /**
     * Liste les dates disponibles pour la consultation dans l'interface d'administration.
     *
     * @return array<int, string>
     */
    public function getAvailableDates(): array
    {
        if (!is_dir($this->logDirectory)) {
            return [];
        }

        $files = glob($this->logDirectory . DIRECTORY_SEPARATOR . 'mbsso-*.log');
        if (!is_array($files)) {
            return [];
        }

        $dates = [];
        foreach ($files as $file) {
            if (preg_match('/mbsso-(\d{4}-\d{2}-\d{2})\.log$/', basename($file), $m)) {
                $dates[] = $m[1];
            }
        }

        rsort($dates);
        return $dates;
    }

    /**
     * Lit et filtre les journaux d'une date donnée.
     *
     * @return array<int, array<string, mixed>>
     */
    public function readLogs(?string $date = null, ?string $level = null, ?string $search = null, int $limit = 200): array
    {
        $targetDate = $date !== null && $date !== '' ? $date : date('Y-m-d');
        $file = $this->getLogFileForDate($targetDate);

        if (!is_file($file) || !is_readable($file)) {
            return [];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }

        $lines = array_reverse($lines);
        $levelFilter = $level !== null && $level !== '' ? strtoupper(trim($level)) : null;
        $searchFilter = $search !== null && $search !== '' ? strtolower(trim($search)) : null;

        $results = [];
        foreach ($lines as $line) {
            $decoded = json_decode($line, true);
            if (!is_array($decoded)) {
                continue;
            }

            if ($levelFilter !== null && ($decoded['level'] ?? '') !== $levelFilter) {
                continue;
            }

            if ($searchFilter !== null) {
                $haystack = strtolower(
                    ($decoded['event'] ?? '') . ' ' .
                    ($decoded['message'] ?? '') . ' ' .
                    ($decoded['username'] ?? '') . ' ' .
                    ($decoded['ip'] ?? '')
                );
                if (!str_contains($haystack, $searchFilter)) {
                    continue;
                }
            }

            $results[] = $decoded;
            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    /**
     * Calcule les statistiques de connexion et SSO à partir des fichiers journaux récents.
     */
    public function computeStatistics(int $days = 7): array
    {
        $stats = [
            'online_logins' => 0,
            'offline_logins' => 0,
            'failed_logins' => 0,
            'ad_unavailable_events' => 0,
            'tickets_issued' => 0,
            'tickets_validated' => 0,
            'tickets_rejected' => 0,
            'logouts' => 0,
            'by_day' => [],
            'by_app' => [],
        ];

        $dates = array_slice($this->getAvailableDates(), 0, $days);
        foreach ($dates as $date) {
            $dayStats = [
                'date' => $date,
                'online' => 0,
                'offline' => 0,
                'failed' => 0,
                'sso' => 0,
            ];

            $file = $this->getLogFileForDate($date);
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }

            $fh = @fopen($file, 'rb');
            if ($fh === false) {
                continue;
            }

            while (($line = fgets($fh)) !== false) {
                $entry = json_decode(trim($line), true);
                if (!is_array($entry)) {
                    continue;
                }
                $event = (string) ($entry['event'] ?? '');
                $ctx = is_array($entry['context'] ?? null) ? $entry['context'] : [];

                switch ($event) {
                    case 'auth.login.online.success':
                        $stats['online_logins']++;
                        $dayStats['online']++;
                        break;
                    case 'auth.login.offline.success':
                        $stats['offline_logins']++;
                        $dayStats['offline']++;
                        break;
                    case 'auth.login.failed':
                    case 'auth.login.offline.unknown_user':
                    case 'auth.login.rate_limited':
                        $stats['failed_logins']++;
                        $dayStats['failed']++;
                        break;
                    case 'ldap.unavailable':
                        $stats['ad_unavailable_events']++;
                        break;
                    case 'sso.ticket.issued':
                        $stats['tickets_issued']++;
                        $dayStats['sso']++;
                        $appId = (string) ($ctx['application_id'] ?? 'inconnu');
                        $stats['by_app'][$appId] = ($stats['by_app'][$appId] ?? 0) + 1;
                        break;
                    case 'sso.ticket.validated':
                        $stats['tickets_validated']++;
                        break;
                    case 'sso.ticket.rejected':
                        $stats['tickets_rejected']++;
                        break;
                    case 'auth.logout':
                        $stats['logouts']++;
                        break;
                }
            }

            fclose($fh);
            $stats['by_day'][] = $dayStats;
        }

        arsort($stats['by_app']);
        return $stats;
    }

    /**
     * Supprime les journaux plus anciens que la durée de rétention configurée.
     */
    public function rotateOldLogs(): void
    {
        if (!is_dir($this->logDirectory)) {
            return;
        }

        $cutoff = time() - ($this->retentionDays * 86400);
        $files = glob($this->logDirectory . DIRECTORY_SEPARATOR . 'mbsso-*.log');
        if (!is_array($files)) {
            return;
        }

        foreach ($files as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $cutoff) {
                @unlink($file);
            }
        }
    }

    private function sanitizeContext(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $sensitive) {
                if (str_contains($lowerKey, $sensitive)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizeContext($value);
            } elseif (is_string($value)) {
                $clean[$key] = $this->scrubMessage($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function scrubMessage(string $message): string
    {
        return (string) preg_replace('/([?&]ticket=)[^&\s]+/i', '$1[REDACTED]', $message);
    }
}

