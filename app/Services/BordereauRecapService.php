<?php

namespace App\Services;

use App\Enums\StatutBordereauRecap;
use App\Enums\StatutBordereauVersement;
use App\Models\Finance\BordereauRecap;
use App\Models\Finance\BordereauVersement;
use App\Models\Finance\Recette;
use App\Models\User;
use App\Notifications\BordereauNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Montant;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Récapitulatif des versements comptés par une personne, jugé d'un bloc par celui qui les clôt. */
class BordereauRecapService
{
    public function __construct(private readonly AuditLogger $journal) {}

    /** @param list<int> $bordereauIds */
    public function transmettre(User $finance, array $bordereauIds, ?string $reference = null, ?string $note = null, ?BordereauRecap $remplace = null): BordereauRecap
    {
        $ids = array_values(array_unique(array_map('intval', $bordereauIds)));

        if ($ids === []) {
            throw new DomainException('Choisissez au moins un bordereau.');
        }

        $recap = DB::transaction(function () use ($finance, $ids, $reference, $note, $remplace): BordereauRecap {
            $bordereaux = BordereauVersement::query()->where('compagnie_id', $finance->compagnie_id)
                ->whereKey($ids)->orderBy('id')->lockForUpdate()->get();

            if ($bordereaux->count() !== count($ids)
                || $bordereaux->contains(fn (BordereauVersement $b): bool => $b->statut !== StatutBordereauVersement::RecuFinance || $b->recap_id !== null)) {
                throw new DomainException('Un des bordereaux n’est plus disponible. Actualisez la page.');
            }

            // Les espèces ont été comptées par une seule personne : c'est elle qui en répond.
            if ($bordereaux->contains(fn (BordereauVersement $b): bool => (int) $b->received_by_id !== (int) $finance->id)) {
                throw new DomainException('Seul celui qui a compté les espèces peut les transmettre.');
            }

            // Le réglage a pu changer entre deux caisses : un récapitulatif n'a qu'un destinataire.
            if ($bordereaux->map(fn (BordereauVersement $b): string => $b->circuit->value)->unique()->count() > 1) {
                throw new DomainException('Ces bordereaux ne suivent pas le même circuit. Faites un récapitulatif pour chacun.');
            }

            $recap = BordereauRecap::create([
                'compagnie_id' => $finance->compagnie_id,
                'statut' => StatutBordereauRecap::Transmis,
                'circuit' => $bordereaux->first()->circuit,
                'montant_declare' => $bordereaux->sum('montant_declare'),
                'montant_recu' => $bordereaux->sum('montant_recu'),
                'reference_comptable' => $reference ?: null,
                'note' => $note ?: null,
                'emitted_by_id' => $finance->id,
                'emitted_at' => now(),
                'remplace_id' => $remplace?->statut === StatutBordereauRecap::Rejete && (int) $remplace->compagnie_id === (int) $finance->compagnie_id ? $remplace->id : null,
            ]);
            $recap->update(['numero' => sprintf('BR-%s-%06d', now()->format('Ymd'), $recap->id)]);

            foreach ($bordereaux as $b) {
                $recap->lignes()->create([
                    'bordereau_id' => $b->id,
                    'montant_attendu' => $b->montant_attendu,
                    'montant_declare' => $b->montant_declare,
                    'montant_recu' => $b->montant_recu,
                    'note' => $b->note_reception,
                ]);
                $b->update([
                    'statut' => StatutBordereauVersement::TransmisComptabilite,
                    'recap_id' => $recap->id,
                    'transmitted_by_id' => $finance->id,
                    'transmitted_at' => now(),
                    'reference_comptable' => $reference ?: null,
                ]);
            }

            return $recap->refresh();
        });

        $this->journal->log('caisse.bordereau.transfer', $recap, [], [
            'numero' => $recap->numero,
            'montant_recu' => $recap->montant_recu,
            'bordereaux' => $recap->lignes()->with('bordereau')->get()->pluck('bordereau.numero')->implode(', '),
        ], $note ?: null);
        BordereauNotification::prevenir($recap->compagnie_id, $recap->circuit->permissionValidation(), $finance, new BordereauNotification(
            'Versements à valider',
            "{$finance->name} transmet le récapitulatif {$recap->numero}, ".Montant::fcfa($recap->montant_recu).'.',
            'bordereaux-recap/'.$recap->id,
        ));

        return $recap;
    }

    public function comptabiliser(BordereauRecap $recap, User $comptable, int $montant, ?string $note = null): BordereauRecap
    {
        if ($montant < 0) {
            throw new DomainException('Le montant comptabilisé ne peut pas être négatif.');
        }

        [$recap, $avant] = DB::transaction(function () use ($recap, $comptable, $montant, $note): array {
            $recap = $this->verrouiller($recap, $comptable);

            if ($montant !== $recap->montant_recu && blank($note)) {
                throw new DomainException('Une note est obligatoire lorsqu’un écart est constaté.');
            }

            $avant = $recap->attributesToArray();
            $recette = Recette::create([
                'compagnie_id' => $recap->compagnie_id,
                'libelle' => 'Versements de caisse '.$recap->numero,
                'montant' => $montant,
                'date_recette' => now()->toDateString(),
                'source' => 'Versement de caisse',
                'reference' => $recap->reference_comptable ?? $recap->numero,
                'note' => $note,
                'user_id' => $comptable->id,
            ]);
            $recap->update([
                'statut' => StatutBordereauRecap::Comptabilise,
                'montant_comptabilise' => $montant,
                'accounted_by_id' => $comptable->id,
                'accounted_at' => now(),
                'note_comptabilite' => $note ?: null,
                'recette_id' => $recette->id,
            ]);

            // Un écart sur le total ne peut être imputé à un guichetier : il reste sur le récapitulatif.
            BordereauVersement::where('recap_id', $recap->id)->update([
                'statut' => StatutBordereauVersement::Comptabilise,
                'montant_comptabilise' => DB::raw('montant_recu'),
                'accounted_by_id' => $comptable->id,
                'accounted_at' => now(),
            ]);

            return [$recap->refresh(), $avant];
        });

        $this->journal->logModification('caisse.bordereau.account', $recap, $avant, $note ?: null);

        return $recap;
    }

    /** Rend les bordereaux à celui qui les a comptés. Il les corrige puis établit un nouveau récapitulatif. */
    public function rejeter(BordereauRecap $recap, User $comptable, string $motif): BordereauRecap
    {
        if (mb_strlen(trim($motif)) < 5) {
            throw new DomainException('Indiquez ce qu’il faut corriger.');
        }

        [$recap, $avant] = DB::transaction(function () use ($recap, $comptable, $motif): array {
            $recap = $this->verrouiller($recap, $comptable);
            $avant = $recap->attributesToArray();
            $recap->update([
                'statut' => StatutBordereauRecap::Rejete,
                'rejected_by_id' => $comptable->id,
                'rejected_at' => now(),
                'motif_rejet' => trim($motif),
            ]);
            BordereauVersement::where('recap_id', $recap->id)->update([
                'statut' => StatutBordereauVersement::RecuFinance,
                'recap_id' => null,
                'transmitted_by_id' => null,
                'transmitted_at' => null,
            ]);

            return [$recap->refresh(), $avant];
        });

        $this->journal->logModification('caisse.bordereau.reject', $recap, $avant, trim($motif));
        $recap->emetteur?->notify(new BordereauNotification(
            'Récapitulatif à corriger',
            ucfirst($recap->circuit->valideur())." a rejeté le récapitulatif {$recap->numero} : {$recap->motif_rejet}",
            'bordereaux-recap/'.$recap->id,
        ));

        return $recap;
    }

    private function verrouiller(BordereauRecap $recap, User $comptable): BordereauRecap
    {
        $recap = BordereauRecap::query()->lockForUpdate()->findOrFail($recap->id);

        if ((int) $recap->compagnie_id !== (int) $comptable->compagnie_id) {
            throw new DomainException('Ce récapitulatif ne relève pas de votre compagnie.');
        }

        if ($recap->statut !== StatutBordereauRecap::Transmis) {
            throw new DomainException('Ce récapitulatif a déjà été traité.');
        }

        $versants = BordereauVersement::where('recap_id', $recap->id)->pluck('emitted_by_id')->push($recap->emitted_by_id);

        if ($versants->contains(fn ($id): bool => (int) $id === (int) $comptable->id)) {
            throw new DomainException('Celui qui a versé ou réceptionné les espèces ne peut pas se prononcer sur ce versement.');
        }

        if (! $comptable->peutOuObserve($recap->circuit->permissionValidation(), $recap)) {
            throw new DomainException('Ce récapitulatif attend '.$recap->circuit->valideur().'.');
        }

        return $recap;
    }
}
