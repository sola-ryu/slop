<?php

declare(strict_types=1);

namespace Slop;

class Request
{
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
        private array $server = [],
        private array $files = [],
        private array $cookies = [],
        private string $rawBody = '',
    ) {}

    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = $value;
            }
        }

        $raw = file_get_contents('php://input') ?: '';

        $body = [];
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        } else {
            $body = $_POST;
        }

        // HTML forms can only POST; honor the _method field as an override.
        if ($method === 'POST' && isset($body['_method']) && is_string($body['_method'])) {
            $method = strtoupper($body['_method']);
        }

        return new self(
            method: $method,
            path: $path,
            query: $_GET,
            body: $body,
            headers: $headers,
            server: $_SERVER,
            files: $_FILES,
            cookies: $_COOKIE,
            rawBody: $raw,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->body;
        }
        return $this->body[$key] ?? $default;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        // Case-insensitive lookup
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }
        return $default;
    }

    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    /** @return array<string, mixed> Raw $_FILES entries. */
    public function files(): array
    {
        return $this->files;
    }

    /** @return array<string, mixed>|null Raw $_FILES entry for one field. */
    public function file(string $name, mixed $default = null): mixed
    {
        return $this->files[$name] ?? $default;
    }

    public function cookie(string $name, mixed $default = null): mixed
    {
        return $this->cookies[$name] ?? $default;
    }

    /** The raw request body (empty for multipart uploads). */
    public function rawBody(): string
    {
        return $this->rawBody;
    }
}
