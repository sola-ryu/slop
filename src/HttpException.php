<?php

declare(strict_types=1);

namespace Slop;

/**
 * An exception that maps to an HTTP response: throw it from a handler (or
 * future middleware) and App renders it with the given status.
 */
class HttpException extends \RuntimeException
{
    public function __construct(string $message = '', private int $status = 400)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
