<?php

namespace App\Editions;

use App\Enums\StatutBordereauRecap;
use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\BordereauRecap;
use App\Services\Colis\ColisCaisseService;
use App\Support\Montant;

class EditionRecapitulatif extends ModeleEdition
{
    final public function __construct(private readonly BordereauRecap $recap) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        return new static(BordereauRecap::where('compagnie_id', $compagnie->id)
            ->with(['compagnie', 'emetteur', 'comptable', 'rejeteur', 'remplace', 'lignes.bordereau.caisse', 'lignes.bordereau.caisse.gare.ville', 'lignes.bordereau.emetteur',
                'lignes.bordereau.recepteurFinance', 'lignes.bordereau.comptable', 'lignes.bordereau.rejeteur'])
            ->findOrFail((int) ($parametres['id'] ?? 0)));
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Recapitulatif;
    }

    public function compagnie(): Compagnie
    {
        return $this->recap->compagnie;
    }

    public function parametres(): array
    {
        return ['id' => $this->recap->id];
    }

    protected function empreinte(): string
    {
        return (string) $this->recap->id;
    }

    public function titre(): string
    {
        return 'Bordereau récapitulatif des versements';
    }

    public function reference(): ?string
    {
        return $this->recap->numero;
    }

    public function resume(): array
    {
        $r = $this->recap;

        return array_filter([
            'Établi par' => $r->emetteur?->name,
            'Transmis le' => $r->emitted_at?->format('d/m/Y à H:i'),
            'Bordereaux joints' => (string) $r->lignes->count(),
            'Total déclaré' => Montant::fcfa($r->montant_declare),
            'Total reçu' => Montant::fcfa($r->montant_recu),
            'Total comptabilisé' => $r->montant_comptabilise === null ? null : Montant::fcfa($r->montant_comptabilise),
            'Statut' => $r->statut->label($r->circuit),
        ]);
    }

    public function donnees(): array
    {
        return [
            'recap' => $this->recap,
            'ventes' => $this->recap->lignes->mapWithKeys(
                fn ($ligne): array => [$ligne->bordereau_id => $ligne->bordereau->caisse->lignesVentes()]
            ),
            'sorties' => $this->recap->lignes->mapWithKeys(
                fn ($ligne): array => [$ligne->bordereau_id => $ligne->bordereau->caisse->lignesSorties()]
            ),
            'activites' => $this->recap->lignes->mapWithKeys(
                fn ($ligne): array => [$ligne->bordereau_id => app(ColisCaisseService::class)->activite($ligne->bordereau->caisse)]
            ),
        ];
    }

    public function vue(): string
    {
        return 'exports.bordereau-recap';
    }

    public function permissionVoir(): string
    {
        return 'caisse.bordereau.view';
    }

    public function permissionImprimer(): string
    {
        return 'caisse.bordereau.export';
    }

    public function permissionDestinataire(): ?string
    {
        // Rejeté, il revient à celui qui l'a établi ; sinon c'est à celui qui clôt de se prononcer.
        return $this->recap->statut === StatutBordereauRecap::Rejete ? 'caisse.bordereau.transfer' : $this->recap->circuit->permissionValidation();
    }

    public function sujet(): BordereauRecap
    {
        return $this->recap;
    }
}
