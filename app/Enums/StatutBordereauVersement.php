<?php

namespace App\Enums;

enum StatutBordereauVersement: string
{
    case Emis = 'emis';
    case RecuFinance = 'recu_finance';
    case TransmisComptabilite = 'transmis_comptabilite';
    case Comptabilise = 'comptabilise';
    case Rejete = 'rejete';

    public function label(?CircuitVersement $circuit = null): string
    {
        return match ($this) {
            self::Emis => 'Émis',
            self::RecuFinance => $circuit ? 'Compté par '.$circuit->receveur() : 'Espèces comptées',
            self::TransmisComptabilite => $circuit ? 'Transmis '.CircuitVersement::a($circuit->valideur()) : 'Transmis pour clôture',
            self::Comptabilise => $circuit?->finitEnFinance() ? 'Versement clôturé' : 'Comptabilisé',
            self::Rejete => 'Rejeté, à corriger',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Emis => 'amber',
            self::RecuFinance => 'blue',
            self::TransmisComptabilite => 'purple',
            self::Comptabilise => 'green',
            self::Rejete => 'red',
        };
    }
}
