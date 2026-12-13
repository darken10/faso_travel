<?php

namespace App\Exceptions;

use RuntimeException;

/** Achat refusé pour une raison à montrer telle quelle au client. */
class AchatImpossibleException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }
}
