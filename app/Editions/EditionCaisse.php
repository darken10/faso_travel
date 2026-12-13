<?php

namespace App\Editions;

use App\Enums\StatutColis;
use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\Caisse;
use App\Services\Colis\ColisCaisseService;
use App\Support\Montant;

class EditionCaisse extends ModeleEdition
{
    final public function __construct(private readonly Caisse $caisse) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        return new static(Caisse::where('compagnie_id', $compagnie->id)
            ->with(['compagnie', 'user', 'gare.ville'])->findOrFail((int) ($parametres['id'] ?? 0)));
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Caisse;
    }

    public function compagnie(): Compagnie
    {
        return $this->caisse->compagnie;
    }

    public function parametres(): array
    {
        return ['id' => $this->caisse->id];
    }

    protected function empreinte(): string
    {
        return $this->empreinteDesChiffres();
    }

    public function titre(): string
    {
        return 'Rapport de caisse';
    }

    public function prefixe(): string
    {
        return 'RC';
    }

    public function resume(): array
    {
        $c = $this->caisse;

        return array_filter([
            'Agent' => $c->user?->name,
            'Ouverture' => $c->opened_at?->format('d/m/Y à H:i'),
            'Clôture' => $c->closed_at?->format('d/m/Y à H:i') ?? 'En cours',
            'Fonds de caisse' => Montant::fcfa($c->montant_ouverture),
            'Ventes en espèces' => Montant::fcfa($c->totalVentes()),
            'Argent sorti' => $c->totalSorties() ? Montant::fcfa($c->totalSorties()) : null,
            'Colis remis' => ($n = $c->evenementsColis()->where('statut', StatutColis::Retire)->count()) ? (string) $n : null,
            'Montant compté' => $c->montant_fermeture === null ? null : Montant::fcfa($c->montant_fermeture),
        ]);
    }

    public function donnees(): array
    {
        return ['caisse' => $this->caisse, 'ventes' => $this->caisse->lignesVentes(), 'sorties' => $this->caisse->lignesSorties(), 'activite' => app(ColisCaisseService::class)->activite($this->caisse)];
    }

    public function vue(): string
    {
        return 'exports.caisse';
    }

    public function permissionVoir(): string
    {
        return 'caisse.historique.export';
    }

    public function sujet(): Caisse
    {
        return $this->caisse;
    }
}
