<?php

namespace App\Enums;

enum StatutBordereauRecap: string
{
    case Transmis = 'transmis';
    case Comptabilise = 'comptabilise';
    case Rejete = 'rejete';

    public function label(): string
    {
        return match ($this) {
            self::Transmis => 'À valider en comptabilité',
            self::Comptabilise => 'Comptabilisé',
            self::Rejete => 'Rejeté par la comptabilité',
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
