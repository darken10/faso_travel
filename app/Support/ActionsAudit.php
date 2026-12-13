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
        'colis.ticket.print' => 'a imprimé le ticket et l\'étiquette du colis',
        'colis.envoi.cancel' => 'a annulé l\'envoi du colis',
        'colis.piece.photographier' => 'a photographié la pièce d\'identité pour le colis',
        'colis.piece.consulter' => 'a consulté la pièce d\'identité du colis',
        'colis.tarif.save' => 'a modifié les tarifs des colis',
        'colis.perte.declarer' => 'a déclaré le colis perdu',
        'colis.perte.annuler' => 'a annulé la déclaration de perte du colis',
        'colis.perte.payer' => 'a payé le dédommagement du colis',
        'colis.garde.offrir' => 'a offert les frais de garde du colis',
        'colis.piece.effacer' => 'a effacé les photos de la pièce d\'identité du colis',
        'entretien.annuler' => 'a annulé un passage au garage',
        'bagage.annuler' => 'a annulé le bagage',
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
