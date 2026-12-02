<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service de génération et validation des jetons anti-CSRF.
 */
class CsrfService
{
    private SessionService $session;
    private ConfigService $config;

    public function __construct(SessionService $session, ConfigService $config)
    {
        $this->session = $session;
        $this->config = $config;
    }

    public function isEnabled(): bool
    {
        return $this->config->isCsrfEnabled();
    }

    public function getToken(): string
    {
        $this->session->start();
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public function validate(?string $submittedToken): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        if ($submittedToken === null || $submittedToken === '') {
            return false;
        }

        $expected = $this->getToken();
        return hash_equals($expected, $submittedToken);
    }

    public function rotateToken(): string
    {
        $this->session->start();
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['_csrf_token'];
    }
}

