<?php

namespace App\Enums;

/** Parcours d'un chargement de colis. */
enum StatutEnvoiColis: string
{
    case Ouvert = 'ouvert';
    case Parti = 'parti';
    case Pointe = 'pointe';

    public function label(): string
    {
        return match ($this) {
            self::Ouvert => 'Chargement en cours',
            self::Parti => 'En route',
            self::Pointe => 'Arrivée pointée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Ouvert => 'amber',
            self::Parti => 'blue',
            self::Pointe => 'green',
        };
    }
}
