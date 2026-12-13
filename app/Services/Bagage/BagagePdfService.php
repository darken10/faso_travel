<?php

namespace App\Services\Bagage;

use App\Enums\CompagnieSettingKey;
use App\Models\Bagage\Bagage;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Report\ReportService;
use App\Services\Ticket\QrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfDocument;

/** Pour imprimante thermique de 80 mm : le reçu du passager, puis une étiquette par bagage. */
class BagagePdfService
{
    /** 80 × 140 mm, en points : le même papier que les colis. */
    private const PAPIER = [0.0, 0.0, 226.77, 396.85];

    public function __construct(
        private readonly QrCodeService $qr,
        private readonly ReportService $rapports,
        private readonly CompagnieSettingService $reglages,
    ) {}

    public function document(Bagage $bagage): DomPdfDocument
    {
        $bagage->loadMissing(['compagnie', 'gare', 'user', 'pieces', 'ticket.user', 'ticket.autre_personne', 'ticket.voyageInstance.voyage.gareArrive']);

        return Pdf::loadView('bagage.pdf', [
            'bagage' => $bagage,
            'instance' => $bagage->ticket->voyageInstance,
            'qr' => $bagage->pieces->mapWithKeys(fn ($p): array => [$p->id => $this->qr->dataUri($p->contenuQr())]),
            'logo' => $this->rapports->logoDataUri($bagage->compagnie),
            'telephone' => $this->reglages->get((int) $bagage->compagnie_id, CompagnieSettingKey::CONTACT_TELEPHONE),
        ])->setPaper(self::PAPIER)
            ->setOptions(['dpi' => 96, 'defaultFont' => 'Helvetica', 'isRemoteEnabled' => false]);
    }
}
