<?php

namespace App\Enums;

/** Parcours d'un colis, du dépôt au guichet à la remise au destinataire. */
enum StatutColis: string
{
    case Enregistre = 'enregistre';
    case Embarque = 'embarque';
    /** Déchargé dans une autre gare que la sienne : il doit repartir. */
    case Transit = 'transit';
    /** Parti avec un envoi, jamais scanné à l'arrivée. */
    case Manquant = 'manquant';
    /** Déclaré perdu par un responsable, qui fixe le dédommagement du client. */
    case Perdu = 'perdu';
    case Arrive = 'arrive';
    case Retire = 'retire';
    case Annule = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::Enregistre => 'À expédier',
            self::Embarque => 'En route',
            self::Transit => 'À réexpédier',
            self::Manquant => 'Manquant',
            self::Perdu => 'Perdu',
            self::Arrive => 'À retirer',
            self::Retire => 'Remis',
            self::Annule => 'Annulé',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Enregistre => 'gray',
            self::Embarque => 'blue',
            self::Transit => 'purple',
            self::Manquant, self::Perdu, self::Annule => 'red',
            self::Arrive => 'amber',
            self::Retire => 'green',
        };
    }

    /** @return list<self> Colis posés dans une gare, en attente d'un départ. */
    public static function aExpedier(): array
    {
        return [self::Enregistre, self::Transit];
    }
}
