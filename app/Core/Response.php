<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Encapsule la réponse HTTP avec les en-têtes de sécurité standards.
 */
class Response
{
    private int $statusCode;
    private array $headers;
    private string $body;

    public function __construct(string $body = '', int $statusCode = 200, array $headers = [])
    {
        $this->body = $body;
        $this->statusCode = $statusCode;
        $this->headers = $headers;
    }

    public static function html(string $content, int $statusCode = 200, array $headers = []): self
    {
        $headers['Content-Type'] = 'text/html; charset=UTF-8';
        return new self($content, $statusCode, $headers);
    }

    public static function json(array $data, int $statusCode = 200, array $headers = []): self
    {
        $headers['Content-Type'] = 'application/json; charset=UTF-8';
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return new self($encoded !== false ? $encoded : '{"error":"json_encode_error"}', $statusCode, $headers);
    }

    public static function redirect(string $location, int $statusCode = 302, array $headers = []): self
    {
        // Empêche l'injection d'en-têtes CRLF dans Location
        $safeLocation = str_replace(["\r", "\n", "\0"], '', $location);
        $headers['Location'] = $safeLocation;
        return new self('', $statusCode, $headers);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[str_replace(["\r", "\n", "\0"], '', $name)] = str_replace(["\r", "\n", "\0"], '', $value);
        return $clone;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * Applique les en-têtes de sécurité HTTP et envoie la réponse au client.
     */
    public function send(bool $isHttps = false): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);

            $securityHeaders = [
                'X-Frame-Options' => 'DENY',
                'X-Content-Type-Options' => 'nosniff',
                'X-XSS-Protection' => '0',
                'Referrer-Policy' => $this->headers['Referrer-Policy'] ?? 'strict-origin-when-cross-origin',
                'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()',
                'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'",
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ];

            if ($isHttps) {
                $securityHeaders['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
            }

            foreach (array_merge($securityHeaders, $this->headers) as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }
}

