<?php

namespace App\Traits;

use App\Enums\StatutBordereauVersement;
use App\Models\Finance\BordereauVersement;
use App\Services\BordereauVersementService;
use DomainException;

/** Fenêtre d'action sur un bordereau, commune à la liste et à la page de détail. */
trait TraiteBordereaux
{
    use AutoriseLesActions;

    public ?int $bordereauId = null;

    /** reception, rejet, correction ou comptabilisation */
    public ?string $actionEnCours = null;

    public int $montant = 0;

    public string $note = '';

    /** Demandé à la correction si le montant déclaré n'est pas celui attendu. */
    public string $motifEcart = '';

    public function ouvrirAction(string $action, int $bordereauId): void
    {
        $bordereau = BordereauVersement::findOrFail($bordereauId);
        $this->autoriser($this->permissionPour($action, $bordereau), $bordereau);

        $this->resetValidation();
        $this->bordereauId = $bordereau->id;
        $this->actionEnCours = $action;
        $this->montant = match ($action) {
            'comptabilisation' => $bordereau->montant_recu ?? $bordereau->montant_declare,
            'reception' => $bordereau->montant_recu ?? $bordereau->montant_declare,
            default => $bordereau->montant_declare,
        };
        $this->motifEcart = $action === 'correction' ? (string) $bordereau->motif_ecart : '';
        $this->note = $action === 'reception' ? (string) $bordereau->note_reception : '';
    }

    public function annulerAction(): void
    {
        $this->reset(['bordereauId', 'actionEnCours', 'montant', 'note', 'motifEcart']);
        $this->resetValidation();
    }

    public function confirmerAction(): void
    {
        if ($this->actionEnCours === null) {
            return;
        }

        $bordereau = BordereauVersement::findOrFail($this->bordereauId);
        $this->autoriser($this->permissionPour($this->actionEnCours, $bordereau), $bordereau);
        $this->validate(
            ['montant' => 'required|integer|min:0', 'note' => 'nullable|string|max:1000', 'motifEcart' => 'nullable|string|max:1000'],
            ['montant.*' => 'Saisissez un montant en francs CFA.'],
        );

        $service = app(BordereauVersementService::class);
        $auteur = auth()->user();

        try {
            match ($this->actionEnCours) {
                'reception' => $service->prendreEnCharge($bordereau, $auteur, $this->montant, $this->note ?: null),
                'rejet' => $service->rejeter($bordereau, $auteur, $this->note),
                'correction' => $service->corriger($bordereau, $auteur, $this->montant, $this->note, $this->motifEcart),
                'comptabilisation' => $service->comptabiliser($bordereau, $auteur, $this->montant, $this->note ?: null),
            };
        } catch (DomainException $e) {
            $this->addError('action', $e->getMessage());

            return;
        }

        $message = match ($this->actionEnCours) {
            'reception' => 'Versement validé.',
            'rejet' => 'Bordereau renvoyé au guichetier.',
            'correction' => 'Bordereau corrigé et présenté de nouveau.',
            'comptabilisation' => 'Versement clôturé.',
        };
        $this->annulerAction();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    private function permissionPour(string $action, BordereauVersement $bordereau): string
    {
        return match ($action) {
            'reception' => $bordereau->circuit->permissionReception(),
            'rejet' => $bordereau->permissionDecision(),
            'correction' => 'caisse.bordereau.emit',
            'comptabilisation' => $bordereau->circuit->permissionValidation(),
            default => abort(404),
        };
    }

    /**
     * Actions possibles sur ce bordereau pour la personne connectée.
     *
     * @return array<string, string>
     */
    public function actionsPossibles(BordereauVersement $bordereau): array
    {
        $libelles = match (true) {
            $bordereau->attendReception() => [
                'reception' => $bordereau->statut === StatutBordereauVersement::Emis ? 'Valider' : 'Corriger le compte',
                'rejet' => 'Rejeter',
            ],
            $bordereau->attendValidation() => ['comptabilisation' => 'Valider', 'rejet' => 'Rejeter'],
            $bordereau->statut === StatutBordereauVersement::Rejete => ['correction' => 'Corriger'],
            default => [],
        };
        $estEmetteur = (int) $bordereau->emitted_by_id === (int) auth()->id();

        return array_filter(
            $libelles,
            fn (string $action): bool => $estEmetteur === ($action === 'correction')
                && auth()->user()->peutOuObserve($this->permissionPour($action, $bordereau), $bordereau),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
