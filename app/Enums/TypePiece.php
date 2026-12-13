<?php

namespace App\Enums;

enum TypePiece: string
{
    case Cnib = 'cnib';
    case Passeport = 'passeport';
    case Permis = 'permis';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Cnib => 'CNIB',
            self::Passeport => 'Passeport',
            self::Permis => 'Permis de conduire',
            self::Autre => 'Autre pièce',
        };
    }
}
