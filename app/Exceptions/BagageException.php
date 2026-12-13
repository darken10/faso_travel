<?php

namespace App\Exceptions;

use DomainException;

/**
 * Geste refusé sur un bagage. Le message s'adresse à l'agent et peut être affiché tel quel.
 */
class BagageException extends DomainException
{
    /** Le bagage n'a jamais été scanné au départ : l'agent peut confirmer qu'il le rend quand même. */
    public const NON_CHARGE = 'non_charge';

    public function __construct(string $message, int $code = 0, public readonly ?string $raison = null)
    {
        parent::__construct($message, $code);
    }
}
