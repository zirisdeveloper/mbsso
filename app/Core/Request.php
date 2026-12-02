<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Représente une requête HTTP entrante de manière encapsulée et sûre.
 */
class Request
{
    private string $method;
    private string $uriPath;
    private array $query;
    private array $post;
    private array $headers;
    private array $server;
    private ?string $rawBody;
    private ?array $jsonBody = null;

    public function __construct(
        ?string $method = null,
        ?string $uriPath = null,
        ?array $query = null,
        ?array $post = null,
        ?array $headers = null,
        ?array $server = null,
        ?string $rawBody = null
    ) {
        $this->server = $server ?? $_SERVER;
        $this->method = strtoupper($method ?? ($this->server['REQUEST_METHOD'] ?? 'GET'));
        $requestUri = $uriPath ?? ($this->server['REQUEST_URI'] ?? '/');
        $parsedPath = parse_url($requestUri, PHP_URL_PATH);
        $this->uriPath = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : '/';
        $this->query = $query ?? $_GET;
        $this->post = $post ?? $_POST;
        $this->headers = $headers ?? $this->extractHeaders($this->server);
        $this->rawBody = $rawBody;
    }

    /**
     * Crée une instance depuis les superglobales PHP.
     */
    public static function fromGlobals(): self
    {
        return new self();
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function getUriPath(): string
    {
        return $this->uriPath;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        if (!array_key_exists($key, $this->query)) {
            return $default;
        }
        $val = $this->query[$key];
        return is_string($val) ? $val : $default;
    }

    public function post(string $key, ?string $default = null): ?string
    {
        if (!array_key_exists($key, $this->post)) {
            return $default;
        }
        $val = $this->post[$key];
        return is_string($val) ? $val : $default;
    }

    public function allPost(): array
    {
        return $this->post;
    }

    public function getRawBody(): string
    {
        if ($this->rawBody === null) {
            $content = file_get_contents('php://input');
            $this->rawBody = is_string($content) ? $content : '';
        }
        return $this->rawBody;
    }

    /**
     * Retourne le corps décodé en JSON ou les données POST si la requête est formulée en x-www-form-urlencoded.
     */
    public function getJsonOrPost(): array
    {
        if ($this->jsonBody !== null) {
            return $this->jsonBody;
        }

        $contentType = strtolower($this->getHeader('Content-Type') ?? '');
        if (str_contains($contentType, 'application/json')) {
            $raw = trim($this->getRawBody());
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $this->jsonBody = $decoded;
                    return $this->jsonBody;
                }
            }
            $this->jsonBody = [];
            return $this->jsonBody;
        }

        if (!empty($this->post)) {
            $this->jsonBody = $this->post;
            return $this->jsonBody;
        }

        $raw = trim($this->getRawBody());
        if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $this->jsonBody = $decoded;
                return $this->jsonBody;
            }
        }

        $this->jsonBody = [];
        return $this->jsonBody;
    }

    public function getHeader(string $name): ?string
    {
        $normalized = strtolower($name);
        return $this->headers[$normalized] ?? null;
    }

    public function expectsJson(): bool
    {
        $accept = strtolower($this->getHeader('Accept') ?? '');
        $contentType = strtolower($this->getHeader('Content-Type') ?? '');
        return str_contains($accept, 'application/json') || str_contains($contentType, 'application/json');
    }

    /**
     * Retourne l'adresse IP client directement connectée (REMOTE_ADDR uniquement, pour éviter l'usurpation).
     */
    public function getClientIp(): string
    {
        $ip = $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }

    public function getUserAgent(): string
    {
        return substr((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function isHttps(): bool
    {
        if (!empty($this->server['HTTPS']) && strtolower((string) $this->server['HTTPS']) !== 'off') {
            return true;
        }
        return isset($this->server['SERVER_PORT']) && (int) $this->server['SERVER_PORT'] === 443;
    }

    private function extractHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] = $value;
            }
        }
        return $headers;
    }
}

