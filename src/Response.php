<?php

declare(strict_types=1);

namespace Slop;

class Response
{
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {}

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            body: json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            status: $status,
            headers: ['Content-Type' => 'application/json'],
        );
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self(
            body: $html,
            status: $status,
            headers: ['Content-Type' => 'text/html; charset=utf-8'],
        );
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self(
            body: $text,
            status: $status,
            headers: ['Content-Type' => 'text/plain; charset=utf-8'],
        );
    }

    /** Redirect to $url; 302 by default, pass 301 for a permanent move. */
    public static function redirect(string $url, int $status = 302): self
    {
        return (new self('', $status))->withHeader('Location', $url);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function withStatus(int $status): self
    {
        $clone = clone $this;
        $clone->status = $status;
        return $clone;
    }

    public function withoutBody(): self
    {
        $clone = clone $this;
        $clone->body = '';
        return $clone;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }
        return $default;
    }

    /**
     * Append a Set-Cookie header. Options: expires (int timestamp), max-age,
     * path, domain, secure, httponly, samesite. Multiple cookies accumulate.
     */
    public function withCookie(string $name, string $value, array $options = []): self
    {
        $parts = ["{$name}=" . urlencode($value)];

        if (isset($options['expires'])) {
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s T', $options['expires']);
        }
        if (isset($options['max-age'])) {
            $parts[] = 'Max-Age=' . $options['max-age'];
        }
        if (isset($options['path'])) {
            $parts[] = 'Path=' . $options['path'];
        }
        if (isset($options['domain'])) {
            $parts[] = 'Domain=' . $options['domain'];
        }
        if (!empty($options['secure'])) {
            $parts[] = 'Secure';
        }
        if (!empty($options['httponly'])) {
            $parts[] = 'HttpOnly';
        }
        if (isset($options['samesite'])) {
            $parts[] = 'SameSite=' . $options['samesite'];
        }

        $clone = clone $this;
        $existing = $clone->headers['Set-Cookie'] ?? null;
        $cookie = implode('; ', $parts);
        $clone->headers['Set-Cookie'] = $existing === null ? $cookie : [...(array) $existing, $cookie];

        return $clone;
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            // Values may be arrays (multiple Set-Cookie headers).
            foreach ((array) $value as $headerValue) {
                header("{$name}: {$headerValue}");
            }
        }

        echo $this->body;
    }
}
