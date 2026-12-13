<?php

namespace App\Services\Messagerie;

use RuntimeException;

class NexoraException extends RuntimeException
{
    /** @param bool $provisoire Panne ou surcharge : le même envoi peut réussir plus tard. */
    public function __construct(string $message, public readonly bool $provisoire)
    {
        parent::__construct($message);
    }
}
