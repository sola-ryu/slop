<?php

declare(strict_types=1);

namespace Slop;

/**
 * Configuration store: loads .php, .json and .ini files from a directory
 * (or a single file) and exposes dot-notation access.
 */
class Config
{
    /** @var array<string, mixed> */
    private array $items = [];

    /**
     * Load config files from a directory or a single file. Directory loads
     * merge in alphabetical order, so later files override earlier keys.
     *
     * @throws \RuntimeException When the path is missing or a file is malformed.
     */
    public function load(string $path): self
    {
        if (is_dir($path)) {
            $files = [];
            foreach (['php', 'json', 'ini'] as $ext) {
                $files = array_merge($files, glob(rtrim($path, '/') . '/*.' . $ext) ?: []);
            }
            sort($files);
            foreach ($files as $file) {
                $this->items = array_merge($this->items, $this->parse($file));
            }
            return $this;
        }

        if (!is_file($path)) {
            throw new \RuntimeException("Config path not found: {$path}");
        }

        $this->items = array_merge($this->items, $this->parse($path));
        return $this;
    }

    /**
     * Load a dotenv file: KEY=value lines, # comments, an optional export
     * prefix, and optional quotes. Values are strings except 'true',
     * 'false' and 'null', which cast to bool/null. Inline comments after
     * unquoted values are stripped; quote the value to keep a '#'.
     *
     * @throws \RuntimeException When the file is missing.
     */
    public function loadEnv(string $path): self
    {
        if (!is_file($path)) {
            throw new \RuntimeException("Env file not found: {$path}");
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            if ($key === '') {
                continue;
            }

            $quoted = strlen($value) >= 2
                && (($value[0] === '"' && str_ends_with($value, '"'))
                    || ($value[0] === "'" && str_ends_with($value, "'")));

            if ($quoted) {
                $value = substr($value, 1, -1);
            } else {
                $value = (string) preg_replace('/\s+#.*$/', '', $value);
            }

            $this->items[$key] = match ($value) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => $value,
            };
        }

        return $this;
    }

    /** Dot-notation get, e.g. $config->get('db.host', 'localhost'). */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /** Dot-notation set, creating intermediate arrays as needed. */
    public function set(string $key, mixed $value): self
    {
        $ref = &$this->items;

        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }

        $ref = $value;
        return $this;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * @return array<string, mixed>
     * @throws \RuntimeException
     */
    private function parse(string $file): array
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        if ($ext === 'php') {
            $items = require $file;
        } elseif ($ext === 'json') {
            $items = json_decode((string) file_get_contents($file), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException("Invalid JSON in config: {$file}");
            }
        } elseif ($ext === 'ini') {
            $items = parse_ini_file($file);
            if ($items === false) {
                throw new \RuntimeException("Invalid INI in config: {$file}");
            }
        } else {
            throw new \RuntimeException("Unsupported config file: {$file}");
        }

        if (!is_array($items)) {
            throw new \RuntimeException("Config file must return an array: {$file}");
        }

        return $items;
    }
}
