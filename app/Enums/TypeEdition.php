<?php

namespace App\Enums;

use App\Editions;

/** Documents PDF édités depuis l'espace compagnie. */
enum TypeEdition: string
{
    case Bordereau = 'bordereau';
    case Recapitulatif = 'recapitulatif';
    case Caisse = 'caisse';
    case Dedommagement = 'dedommagement';
    case Manifeste = 'manifeste';
    case Rapport = 'rapport';
    case Promos = 'promos';
    case Promo = 'promo';

    /** @return class-string<Editions\ModeleEdition> */
    public function modele(): string
    {
        return match ($this) {
            self::Bordereau => Editions\EditionBordereau::class,
            self::Recapitulatif => Editions\EditionRecapitulatif::class,
            self::Caisse => Editions\EditionCaisse::class,
            self::Dedommagement => Editions\EditionDedommagement::class,
            self::Manifeste => Editions\EditionManifeste::class,
            self::Rapport => Editions\EditionRapport::class,
            self::Promos => Editions\EditionPromos::class,
            self::Promo => Editions\EditionPromo::class,
        };
    }
}
