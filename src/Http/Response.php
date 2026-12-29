<?php
declare(strict_types=1);

namespace LANGuard\Http;

final class Response
{
    /** @param array<string, mixed> $payload */
    private function __construct(
        private readonly int $status,
        private readonly array|string $payload,
        private readonly string $contentType = 'application/json; charset=utf-8',
    ) {
    }

    /** @param array<string, mixed> $payload */
    public static function json(array $payload, int $status = 200): self
    {
        return new self($status, $payload);
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, $body, 'text/html; charset=utf-8');
    }

    public static function asset(string $body, string $contentType): self
    {
        return new self(200, $body, $contentType);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: ' . $this->contentType);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('X-Permitted-Cross-Domain-Policies: none');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");

        echo is_array($this->payload)
            ? json_encode($this->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
            : $this->payload;
    }
}
