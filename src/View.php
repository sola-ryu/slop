<?php

declare(strict_types=1);

namespace Slop;

/**
 * Native PHP template rendering. Templates live in a directory, receive
 * extracted data as local variables, and escape output with the global e()
 * helper. An optional layout wraps the rendered template as $content.
 */
class View
{
    public function __construct(
        private string $directory,
        private string $template,
        private array $data = [],
        private ?string $layout = null,
    ) {}

    /** Render the template (and its layout, if any) to a string. */
    public function render(): string
    {
        $content = $this->renderFile($this->path($this->template), $this->data);

        if ($this->layout === null) {
            return $content;
        }

        return $this->renderFile(
            $this->path($this->layout),
            array_merge($this->data, ['content' => $content]),
        );
    }

    /**
     * Render a partial with the view's data, overridable per call. Callable
     * from templates as $this->partial('nav').
     */
    public function partial(string $template, array $data = []): string
    {
        return $this->renderFile($this->path($template), array_merge($this->data, $data));
    }

    private function path(string $name): string
    {
        if (str_contains($name, '..')) {
            throw new \RuntimeException("Invalid view name: {$name}");
        }

        return $this->directory . '/' . (str_ends_with($name, '.php') ? $name : $name . '.php');
    }

    /**
     * @param array<string, mixed> $data Extracted as local variables; keys
     *                                   clashing with renderFile's own
     *                                   locals are skipped (EXTR_SKIP).
     */
    private function renderFile(string $file, array $data): string
    {
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$file}");
        }

        extract($data, EXTR_SKIP);

        ob_start();
        try {
            include $file;
            return ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
}
