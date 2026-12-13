<?php

namespace App\Services\Colis;

use App\Models\Colis\Colis;
use App\Services\Ticket\QrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfDocument;

/** Deux pages distinctes : l'étiquette se colle sur le colis, le code de retrait ne doit pas y être. */
class ColisPdfService
{
    /** A6 en points. */
    private const PAPIER = [0.0, 0.0, 297.64, 419.53];

    public function __construct(private readonly QrCodeService $qr) {}

    public function document(Colis $colis): DomPdfDocument
    {
        $colis->loadMissing(['compagnie', 'gareDepart.ville', 'gareArrivee.ville', 'user']);

        return Pdf::loadView('colis.pdf', ['colis' => $colis, 'qr' => $this->qr->dataUri($colis->contenuQr())])
            ->setPaper(self::PAPIER)
            ->setOptions(['dpi' => 96, 'defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true]);
    }
}
