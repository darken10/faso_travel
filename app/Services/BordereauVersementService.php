<?php

namespace App\Services;

use App\Enums\CircuitVersement;
use App\Enums\CompagnieSettingKey;
use App\Enums\StatutBordereauVersement;
use App\Enums\StatutCaisse;
use App\Models\Finance\BordereauVersement;
use App\Models\Finance\Caisse;
use App\Models\Finance\Recette;
use App\Models\User;
use App\Notifications\BordereauNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Compagnie\CompagnieSettingService;
use Closure;
use App\Support\Montant;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Parcours d'un versement de caisse, du guichetier à celui qui le clôt.
 *
 * Qui compte les espèces et qui clôt le versement dépend de la compagnie : {@see CircuitVersement}. Chaque étape est journalisée ici, quel que soit l'écran.
 */
class BordereauVersementService
{
    public function __construct(
        private readonly AuditLogger $journal,
        private readonly CompagnieSettingService $reglages,
    ) {}

    public function emettre(Caisse $caisse, User $emetteur, ?string $note = null, ?string $motifEcart = null): BordereauVersement
    {
        if ($caisse->statut !== StatutCaisse::Fermee) {
            throw new DomainException('La caisse doit être clôturée avant l’émission du bordereau.');
        }

        if ((int) $caisse->user_id !== (int) $emetteur->id) {
            throw new DomainException('Seul le titulaire de la caisse peut émettre son bordereau.');
        }

        if ($caisse->montant_fermeture === null) {
            throw new DomainException('Le montant de fermeture doit être renseigné avant l’émission du bordereau.');
        }

        $bordereau = DB::transaction(function () use ($caisse, $emetteur, $note, $motifEcart): BordereauVersement {
            $caisseVerrouillee = Caisse::query()->lockForUpdate()->findOrFail($caisse->id);
            $existant = BordereauVersement::query()
                ->where('caisse_id', $caisseVerrouillee->id)
                ->lockForUpdate()
                ->first();

            if ($existant) {
                return $existant;
            }

            $attendu = $caisseVerrouillee->montant_attendu ?? $caisseVerrouillee->calculerMontantAttendu();
            $bordereau = BordereauVersement::create([
                'compagnie_id' => $caisseVerrouillee->compagnie_id,
                'caisse_id' => $caisseVerrouillee->id,
                'montant_attendu' => $attendu,
                'montant_declare' => $caisseVerrouillee->montant_fermeture,
                'motif_ecart' => $this->motifEcart($attendu, $caisseVerrouillee->montant_fermeture, $motifEcart ?? $caisseVerrouillee->motif_ecart),
                'statut' => StatutBordereauVersement::Emis,
                'circuit' => $this->reglages->get($caisseVerrouillee->compagnie_id, CompagnieSettingKey::CIRCUIT_VERSEMENT),
                'emitted_by_id' => $emetteur->id,
                'emitted_at' => now(),
                'note_emission' => $note,
            ]);

            $bordereau->update([
                'numero' => sprintf('BV-%s-%06d', now()->format('Ymd'), $bordereau->id),
            ]);

            return $bordereau;
        });

        if ($bordereau->wasRecentlyCreated) {
            $this->journal->log('caisse.bordereau.emit', $bordereau, [], $bordereau->attributesToArray(), $note);
            $bordereau->refresh();
            BordereauNotification::prevenir($bordereau->compagnie_id, $bordereau->permissionDecision(), $emetteur, new BordereauNotification(
                'Versement à recevoir',
                "{$emetteur->name} présente le bordereau {$bordereau->numero}, ".Montant::fcfa($bordereau->montant_declare).'.',
                'bordereaux-versement/'.$bordereau->id,
            ));
        }

        return $bordereau->refresh();
    }

    /** Un écart, en trop ou en moins, se justifie. Sans écart, il n'y a pas de motif à garder. */
    private function motifEcart(int $attendu, int $declare, ?string $motif): ?string
    {
        if ($attendu === $declare) {
            return null;
        }

        $motif = trim((string) $motif);

        return mb_strlen($motif) >= 5 ? $motif
            : throw new DomainException('Expliquez l’écart de '.Montant::ecart($declare - $attendu).' entre la caisse et le montant attendu.');
    }

    /** Le chef de caisse ou la direction financière a compté les espèces. Il peut corriger son compte tant que rien n'est transmis. */
    public function prendreEnCharge(BordereauVersement $bordereau, User $finance, int $montantRecu, ?string $note = null): BordereauVersement
    {
        if ($montantRecu < 0) {
            throw new DomainException('Le montant reçu ne peut pas être négatif.');
        }

        return $this->faireAvancer($bordereau, $finance, 'caisse.bordereau.receive', $note, function (BordereauVersement $b) use ($finance, $montantRecu, $note): void {
            if (! $b->attendReception()) {
                throw new DomainException('Les espèces de ce bordereau ne sont pas à compter.');
            }

            if ((int) $b->emitted_by_id === (int) $finance->id) {
                throw new DomainException('Le vendeur ne peut pas réceptionner son propre versement.');
            }
            $this->exigerEtape($b, $finance);

            if ($montantRecu !== $b->montant_declare && blank($note)) {
                throw new DomainException('Une note est obligatoire lorsqu’un écart est constaté à la réception.');
            }

            $b->update([
                'montant_recu' => $montantRecu,
                'received_by_id' => $finance->id,
                'received_at' => now(),
                'note_reception' => $note,
                'statut' => StatutBordereauVersement::RecuFinance,
            ]);
        });
    }

    /** Renvoie le bordereau au guichetier, qui le corrige et le présente de nouveau. */
    public function rejeter(BordereauVersement $bordereau, User $auteur, string $motif): BordereauVersement
    {
        if (mb_strlen(trim($motif)) < 5) {
            throw new DomainException('Indiquez au guichetier ce qu’il doit corriger.');
        }

        $bordereau = $this->faireAvancer($bordereau, $auteur, 'caisse.bordereau.reject', $motif, function (BordereauVersement $b) use ($auteur, $motif): void {
            if (! $b->attendReception() && ! $b->attendValidation()) {
                throw new DomainException('Ce bordereau ne peut plus être rejeté.');
            }

            if ((int) $b->emitted_by_id === (int) $auteur->id) {
                throw new DomainException('Le vendeur ne peut pas rejeter son propre versement.');
            }
            $this->exigerEtape($b, $auteur);

            $b->update([
                'statut' => StatutBordereauVersement::Rejete,
                'rejected_by_id' => $auteur->id,
                'rejected_at' => now(),
                'motif_rejet' => trim($motif),
                'montant_recu' => null,
                'received_by_id' => null,
                'received_at' => null,
                'note_reception' => null,
                'transmitted_by_id' => null,
                'transmitted_at' => null,
            ]);
        });

        $bordereau->emetteur?->notify(new BordereauNotification(
            'Bordereau à corriger',
            "Le bordereau {$bordereau->numero} a été rejeté : {$bordereau->motif_rejet}",
            'bordereaux-versement/'.$bordereau->id,
        ));

        return $bordereau;
    }

    /** Correction par le guichetier. La nouvelle version est un nouveau document, avec son propre original. */
    public function corriger(BordereauVersement $bordereau, User $emetteur, int $montantDeclare, string $note, ?string $motifEcart = null): BordereauVersement
    {
        if ($montantDeclare < 0) {
            throw new DomainException('Le montant déclaré ne peut pas être négatif.');
        }

        if (mb_strlen(trim($note)) < 5) {
            throw new DomainException('Expliquez ce que vous avez corrigé.');
        }

        $bordereau = $this->faireAvancer($bordereau, $emetteur, 'caisse.bordereau.correct', $note, function (BordereauVersement $b) use ($emetteur, $montantDeclare, $note, $motifEcart): void {
            if ($b->statut !== StatutBordereauVersement::Rejete) {
                throw new DomainException('Seul un bordereau rejeté peut être corrigé.');
            }

            if ((int) $b->emitted_by_id !== (int) $emetteur->id) {
                throw new DomainException('Seul le guichetier qui a émis ce bordereau peut le corriger.');
            }

            $b->update([
                'statut' => StatutBordereauVersement::Emis,
                'version' => $b->version + 1,
                'montant_declare' => $montantDeclare,
                'motif_ecart' => $this->motifEcart($b->montant_attendu, $montantDeclare, $motifEcart ?? $b->motif_ecart),
                'note_emission' => trim($note),
                'corrected_at' => now(),
            ]);
        });

        $bordereau->rejeteur?->notify(new BordereauNotification(
            'Bordereau corrigé',
            "{$emetteur->name} a corrigé le bordereau {$bordereau->numero}.",
            'bordereaux-versement/'.$bordereau->id,
        ));

        return $bordereau;
    }

    /** Comptabilise un bordereau présenté seul, hors récapitulatif. */
    public function comptabiliser(BordereauVersement $bordereau, User $comptable, int $montantComptabilise, ?string $note = null): BordereauVersement
    {
        if ($montantComptabilise < 0) {
            throw new DomainException('Le montant comptabilisé ne peut pas être négatif.');
        }

        return $this->faireAvancer($bordereau, $comptable, 'caisse.bordereau.account', $note, function (BordereauVersement $b) use ($comptable, $montantComptabilise, $note): void {
            if (! $b->attendValidation()) {
                throw new DomainException('Ce bordereau n’attend pas '.$b->circuit->valideur().'.');
            }

            if (in_array((int) $comptable->id, [(int) $b->received_by_id, (int) $b->emitted_by_id], true)) {
                throw new DomainException('Celui qui a versé ou réceptionné les espèces ne peut pas les comptabiliser.');
            }
            $this->exigerEtape($b, $comptable);

            if ($montantComptabilise !== ($b->montant_recu ?? $b->montant_declare) && blank($note)) {
                throw new DomainException('Une note est obligatoire lorsqu’un écart est constaté.');
            }

            $recette = Recette::create([
                'compagnie_id' => $b->compagnie_id,
                'libelle' => 'Versement de caisse '.$b->numero,
                'montant' => $montantComptabilise,
                'date_recette' => now()->toDateString(),
                'source' => 'Versement de caisse',
                'reference' => $b->reference_comptable ?? $b->numero,
                'note' => $note,
                'user_id' => $comptable->id,
            ]);

            $b->update([
                'montant_comptabilise' => $montantComptabilise,
                'accounted_by_id' => $comptable->id,
                'accounted_at' => now(),
                'note_comptabilite' => $note,
                'recette_id' => $recette->id,
                'statut' => StatutBordereauVersement::Comptabilise,
            ]);
        });
    }

    /** Le circuit désigne qui se prononce : un chef de caisse ne compte pas à la place de la finance. */
    private function exigerEtape(BordereauVersement $b, User $auteur): void
    {
        if (! $auteur->peutOuObserve($b->permissionDecision(), $b)) {
            throw new DomainException('Ce bordereau attend '.($b->attendReception() ? $b->circuit->receveur() : $b->circuit->valideur()).'.');
        }
    }

    /** @param Closure(BordereauVersement): void $etape */
    private function faireAvancer(BordereauVersement $bordereau, User $auteur, string $action, ?string $motif, Closure $etape): BordereauVersement
    {
        [$bordereau, $avant] = DB::transaction(function () use ($bordereau, $auteur, $etape): array {
            $b = BordereauVersement::query()->lockForUpdate()->findOrFail($bordereau->id);

            if ((int) $b->compagnie_id !== (int) $auteur->compagnie_id) {
                throw new DomainException('Ce bordereau ne relève pas de votre compagnie.');
            }

            $avant = $b->attributesToArray();
            $etape($b);

            return [$b->refresh(), $avant];
        });

        $this->journal->logModification($action, $bordereau, $avant, $motif ?: null);

        return $bordereau;
    }
}
