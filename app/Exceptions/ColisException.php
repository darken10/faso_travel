<?php

namespace App\Exceptions;

use DomainException;

/**
 * Geste refusé sur un colis. Le message s'adresse à l'agent et peut être affiché tel quel.
 */
class ColisException extends DomainException
{
    /** Le colis ne va pas à la destination de l'envoi : l'agent peut confirmer une correspondance. */
    public const AUTRE_DESTINATION = 'autre_destination';

    public function __construct(string $message, int $code = 0, public readonly ?string $raison = null)
    {
        parent::__construct($message, $code);
    }
}
