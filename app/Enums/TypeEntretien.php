<?php

namespace App\Enums;

enum TypeEntretien: string
{
    case Vidange = 'vidange';
    case Pneus = 'pneus';
    case Freins = 'freins';
    case Filtres = 'filtres';
    case Courroie = 'courroie';
    case Batterie = 'batterie';
    case Climatisation = 'climatisation';
    case Revision = 'revision';
    case Reparation = 'reparation';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Vidange => 'Vidange',
            self::Pneus => 'Pneus',
            self::Freins => 'Freins',
            self::Filtres => 'Filtres',
            self::Courroie => 'Courroie',
            self::Batterie => 'Batterie',
            self::Climatisation => 'Climatisation',
            self::Revision => 'Révision générale',
            self::Reparation => 'Réparation',
            self::Autre => 'Autre',
        };
    }

    /** @return list<self> Ce qui revient à intervalle régulier : une réparation ne se planifie pas. */
    public static function planifiables(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t): bool => $t !== self::Reparation));
    }
}
