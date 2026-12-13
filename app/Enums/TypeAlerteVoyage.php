<?php

namespace App\Enums;

enum TypeAlerteVoyage: string
{
    /** Un départ complet : prévenir dès que des places se libèrent. */
    case Place = 'place';
    /** Un trajet sans départ : prévenir dès qu'il est ouvert à la vente. */
    case Trajet = 'trajet';
}
