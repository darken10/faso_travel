<?php

namespace App\Support;

use App\Models\AuditLog;

/** Met la piste d'audit en phrases lisibles. */
final class ActionsAudit
{
    public const LIBELLES = [
        'document.view' => 'a ouvert le document',
        'document.print' => 'a imprimé le document',
        'document.send' => 'a envoyé le document',
        'document.verify' => 'a scanné le QR code',
        'caisse.bordereau.emit' => 'a émis le bordereau',
        'caisse.bordereau.receive' => 'a compté et validé les espèces',
        'caisse.bordereau.reject' => 'a rejeté',
        'caisse.bordereau.correct' => 'a corrigé le bordereau',
        'caisse.bordereau.transfer' => 'a transmis à la comptabilité',
        'caisse.bordereau.account' => 'a comptabilisé',
    ];

    public static function phrase(AuditLog $trace): string
    {
        $auteur = $trace->user?->name ?? ($trace->action === 'document.verify' ? 'Une personne extérieure' : 'Le système');

        return $auteur.' '.(self::LIBELLES[$trace->action] ?? 'a effectué « '.$trace->action.' »');
    }

    /** Précision utile à la lecture : exemplaire, destinataire, montant. */
    public static function detail(AuditLog $trace): ?string
    {
        $apres = $trace->apres ?? [];
        $morceaux = array_filter([
            $apres['exemplaire'] ?? null,
            isset($apres['destinataire']) ? 'à '.$apres['destinataire'].' par '.($apres['canal'] ?? '') : null,
            isset($apres['montant_declare']) && $trace->action === 'caisse.bordereau.correct' ? 'Déclaré : '.Montant::fcfa($apres['montant_declare']) : null,
            isset($apres['montant_comptabilise']) ? 'Comptabilisé : '.Montant::fcfa($apres['montant_comptabilise'])
                : (isset($apres['montant_recu']) ? 'Compté : '.Montant::fcfa($apres['montant_recu']) : null),
        ]);

        return $morceaux === [] ? null : implode('. ', $morceaux);
    }
}
