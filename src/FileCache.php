<?php

declare(strict_types=1);

namespace Slop;

/**
 * Cache backed by files in a directory — one serialized item per key.
 * Keys are hashed to filenames, so any key shape is safe.
 */
class FileCache extends Cache
{
    public function __construct(private string $directory)
    {
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException("Cannot create cache directory: {$directory}");
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return $default;
        }

        $item = @unserialize((string) file_get_contents($file));
        if (!is_array($item) || !array_key_exists('value', $item)) {
            return $default;
        }

        if ($item['expires'] !== null && $item['expires'] < time()) {
            @unlink($file);
            return $default;
        }

        return $item['value'];
    }

    public function set(string $key, mixed $value, ?int $ttl = null): self
    {
        file_put_contents($this->path($key), serialize([
            'value' => $value,
            'expires' => $ttl === null ? null : time() + $ttl,
        ]));

        return $this;
    }

    public function delete(string $key): self
    {
        @unlink($this->path($key));

        return $this;
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . sha1($key) . '.cache';
    }
}
