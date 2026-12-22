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

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        echo $this->body;
    }
}
