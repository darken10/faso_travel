<?php

namespace App\Services\Colis;

use App\Enums\CompagnieSettingKey;
use App\Models\Colis\Colis;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Report\ReportService;
use App\Services\Ticket\QrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfDocument;

/**
 * Deux tickets pour imprimante thermique de 80 mm, dans l'ordre où le guichet s'en sert :
 * celui du client, avec le code de retrait, puis l'étiquette à coller sur le colis, qui ne
 * doit jamais porter ce code.
 */
class ColisPdfService
{
    /** 80 × 140 mm, en points. L'imprimante coupe entre les deux pages. */
    private const PAPIER = [0.0, 0.0, 226.77, 396.85];

    public function __construct(
        private readonly QrCodeService $qr,
        private readonly ReportService $rapports,
        private readonly CompagnieSettingService $reglages,
    ) {}

    public function document(Colis $colis): DomPdfDocument
    {
        $colis->loadMissing(['compagnie', 'gareDepart.ville', 'gareArrivee.ville', 'user']);

        return Pdf::loadView('colis.pdf', [
            'colis' => $colis,
            'qr' => $this->qr->dataUri($colis->contenuQr()),
            'logo' => $this->rapports->logoDataUri($colis->compagnie),
            'telephone' => $this->reglages->get((int) $colis->compagnie_id, CompagnieSettingKey::CONTACT_TELEPHONE),
        ])->setPaper(self::PAPIER)
            ->setOptions(['dpi' => 96, 'defaultFont' => 'Helvetica', 'isRemoteEnabled' => false]);
    }
}
