<?php

namespace App\Editions;

use App\Enums\TypeEdition;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisPerte;
use App\Models\Compagnie\Compagnie;
use App\Support\Montant;

/** Reçu signé par le client quand la compagnie le dédommage d'un colis perdu. */
class EditionDedommagement extends ModeleEdition
{
    final public function __construct(private readonly ColisPerte $perte) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        return new static(ColisPerte::whereNotNull('paye_at')
            ->whereHas('colis', fn ($q) => $q->ofCompagnie($compagnie->id))
            ->with(['colis.compagnie', 'colis.gareDepart.ville', 'colis.gareArrivee.ville', 'payePar', 'decidePar'])
            ->findOrFail((int) ($parametres['id'] ?? 0)));
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Dedommagement;
    }

    public function compagnie(): Compagnie
    {
        return $this->perte->colis->compagnie;
    }

    public function parametres(): array
    {
        return ['id' => $this->perte->id];
    }

    protected function empreinte(): string
    {
        return (string) $this->perte->id;
    }

    public function titre(): string
    {
        return 'Reçu de dédommagement';
    }

    public function reference(): ?string
    {
        return $this->perte->numero();
    }

    public function resume(): array
    {
        return [
            'Colis' => $this->perte->colis->codeLisible(),
            'Bénéficiaire' => (string) $this->perte->beneficiaire,
            'Somme versée' => Montant::fcfa($this->perte->montant),
            'Versée le' => (string) $this->perte->paye_at?->format('d/m/Y à H:i'),
        ];
    }

    public function donnees(): array
    {
        return ['perte' => $this->perte, 'colis' => $this->perte->colis];
    }

    public function vue(): string
    {
        return 'exports.dedommagement';
    }

    public function permissionVoir(): string
    {
        return 'colis.litige.pay';
    }

    public function sujet(): Colis
    {
        return $this->perte->colis;
    }
}
