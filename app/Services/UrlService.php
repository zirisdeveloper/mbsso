<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Service central de génération et validation des URLs en fonction du base_path configuré.
 */
class UrlService
{
    private ConfigService $config;

    public function __construct(ConfigService $config)
    {
        $this->config = $config;
    }

    public function getBasePath(): string
    {
        return $this->config->getBasePath();
    }

    /**
     * Génère un chemin interne préfixé par deployment.base_path.
     */
    public function path(string $routePath = '/'): string
    {
        $basePath = $this->getBasePath();
        $clean = '/' . ltrim($routePath, '/');
        if ($clean === '/') {
            return $basePath === '' ? '/' : $basePath . '/';
        }
        return $basePath . $clean;
    }

    /**
     * Génère le chemin vers une ressource statique (CSS, JS, image, vendor).
     */
    public function asset(string $assetPath): string
    {
        $clean = ltrim($assetPath, '/');
        return $this->path('/assets/' . $clean);
    }

    /**
     * Génère une URL absolue complète (base_url + base_path + route).
     */
    public function full(string $routePath = '/'): string
    {
        $baseUrl = $this->config->getBaseUrl();
        return $baseUrl . $this->path($routePath);
    }

    /**
     * Vérifie qu'une URL de redirection externe est valide, sûre (HTTPS) et appartient bien à l'application cible.
     * Protège contre les redirections ouvertes et les schémas dangereux (javascript:, data:, etc.).
     */
    public function isSafeApplicationRedirect(string $targetUrl, string $expectedBaseUrl, bool $allowHttpForLocalDev = false): bool
    {
        if ($targetUrl === '' || preg_match('/[\r\n\0]/', $targetUrl) === 1) {
            return false;
        }

        $targetParts = parse_url($targetUrl);
        $baseParts = parse_url($expectedBaseUrl);

        if (!is_array($targetParts) || !is_array($baseParts)) {
            return false;
        }

        if (isset($targetParts['user']) || isset($targetParts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) ($targetParts['scheme'] ?? ''));
        $allowedSchemes = $allowHttpForLocalDev ? ['https', 'http'] : ['https'];
        if (!in_array($scheme, $allowedSchemes, true)) {
            return false;
        }

        $targetHost = strtolower((string) ($targetParts['host'] ?? ''));
        $baseHost = strtolower((string) ($baseParts['host'] ?? ''));

        if ($targetHost === '' || $baseHost === '' || $targetHost !== $baseHost) {
            return false;
        }

        $targetPort = $targetParts['port'] ?? null;
        $basePort = $baseParts['port'] ?? null;
        if ($targetPort !== $basePort) {
            return false;
        }

        return true;
    }

    /**
     * Ajoute un paramètre de requête à une URL de manière sûre.
     */
    public function appendQueryParam(string $url, string $key, string $value): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . rawurlencode($key) . '=' . rawurlencode($value);
    }
}

