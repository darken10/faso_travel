<?php

namespace App\Enums;

enum TypeIncident: string
{
    case Retard = 'retard';
    case Panne = 'panne';
    case Accident = 'accident';

    public function label(): string
    {
        return match ($this) {
            self::Retard => 'Retard',
            self::Panne => 'Panne',
            self::Accident => 'Accident',
        };
    }

    /** Un accident s'annonce avec des mots choisis : la gare écrit elle-même aux voyageurs. */
    public function previentLesVoyageurs(): bool
    {
        return $this !== self::Accident;
    }

    public function immobiliseLeCar(): bool
    {
        return $this !== self::Retard;
    }
}
