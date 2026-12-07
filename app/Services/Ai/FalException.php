<?php

namespace App\Services\Ai;

use RuntimeException;

/** A fal.ai error with a readable message. "transient" errors (busy, rate limit, 5xx) can be tried again. */
class FalException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 0, public readonly bool $transient = false)
    {
        parent::__construct($message);
    }
}
