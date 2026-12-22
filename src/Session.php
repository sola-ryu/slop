<?php

declare(strict_types=1);

namespace Slop;

/**
 * Session wrapper over $_SESSION. Starts lazily on first use, so requests
 * that never touch the session pay nothing. Flash messages queued with
 * setFlash() become readable (once) on the next request.
 */
class Session
{
    public function __construct(private string $name = 'SLOPSESSID')
    {}

    /** Start the session if it isn't active yet, and age flash messages. */
    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name($this->name);
        session_start();
        $this->ageFlash();
    }

    /**
     * Move flash messages queued by the previous request into the readable
     * slot. Public so the aging logic can be tested without two requests.
     */
    public function ageFlash(): void
    {
        $_SESSION['_flash'] = $_SESSION['_flash_next'] ?? [];
        unset($_SESSION['_flash_next']);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): self
    {
        $this->ensureStarted();
        $_SESSION[$key] = $value;
        return $this;
    }

    public function has(string $key): bool
    {
        $this->ensureStarted();
        return array_key_exists($key, $_SESSION);
    }

    public function remove(string $key): self
    {
        $this->ensureStarted();
        unset($_SESSION[$key]);
        return $this;
    }

    /** Queue a value to be readable via getFlash() on the next request. */
    public function setFlash(string $key, mixed $value): self
    {
        $this->ensureStarted();
        $_SESSION['_flash_next'][$key] = $value;
        return $this;
    }

    /** Read this request's flash message. */
    public function getFlash(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();
        return $_SESSION['_flash'][$key] ?? $default;
    }

    public function regenerate(): void
    {
        $this->ensureStarted();
        session_regenerate_id(true);
    }

    public function destroy(): void
    {
        $this->ensureStarted();
        $_SESSION = [];
        session_destroy();
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $this->ensureStarted();
        return $_SESSION;
    }

    private function ensureStarted(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $this->start();
        }
    }
}
