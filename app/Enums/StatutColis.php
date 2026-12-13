<?php

namespace App\Enums;

/** Parcours d'un colis, du dépôt au guichet à la remise au destinataire. */
enum StatutColis: string
{
    case Enregistre = 'enregistre';
    case Embarque = 'embarque';
    case Arrive = 'arrive';
    case Retire = 'retire';
    case Annule = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::Enregistre => 'Enregistré',
            self::Embarque => 'En route',
            self::Arrive => 'Arrivé, à retirer',
            self::Retire => 'Remis',
            self::Annule => 'Annulé',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Enregistre => 'gray',
            self::Embarque => 'blue',
            self::Arrive => 'amber',
            self::Retire => 'green',
            self::Annule => 'red',
        };
    }
}
