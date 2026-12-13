<?php

namespace App\Enums;

enum StatutBordereauRecap: string
{
    case Transmis = 'transmis';
    case Comptabilise = 'comptabilise';
    case Rejete = 'rejete';

    public function label(?CircuitVersement $circuit = null): string
    {
        return match ($this) {
            self::Transmis => 'Transmis '.CircuitVersement::a(($circuit ?? CircuitVersement::Finance)->valideur()),
            self::Comptabilise => $circuit?->finitEnFinance() ? 'Versement clôturé' : 'Comptabilisé',
            self::Rejete => 'Rejeté, à refaire',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Transmis => 'purple',
            self::Comptabilise => 'green',
            self::Rejete => 'red',
        };
    }
}
