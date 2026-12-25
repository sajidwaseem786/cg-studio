<?php

namespace App\Services\Writing;

use RuntimeException;

/** A preparation document failed validation: nothing was stored or written. Carries every actionable error. */
class PreparationRejected extends RuntimeException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The response could not be imported: '.implode(' ', array_slice($errors, 0, 3)).(count($errors) > 3 ? ' (+'.(count($errors) - 3).' more)' : ''));
    }
}
