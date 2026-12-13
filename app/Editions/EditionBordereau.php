<?php

namespace App\Editions;

use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\BordereauVersement;
use App\Support\Montant;

class EditionBordereau extends ModeleEdition
{
    final public function __construct(private readonly BordereauVersement $bordereau) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        return new static(BordereauVersement::where('compagnie_id', $compagnie->id)
            ->with(['compagnie', 'caisse.user', 'emetteur.gares', 'recepteurFinance', 'comptable', 'rejeteur'])
            ->findOrFail((int) ($parametres['id'] ?? 0)));
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Bordereau;
    }

    public function compagnie(): Compagnie
    {
        return $this->bordereau->compagnie;
    }

    public function parametres(): array
    {
        return ['id' => $this->bordereau->id];
    }

    protected function empreinte(): string
    {
        return $this->bordereau->id.':v'.$this->bordereau->version;
    }

    public function titre(): string
    {
        return 'Bordereau de versement';
    }

    public function reference(): ?string
    {
        return $this->bordereau->numero.($this->bordereau->version > 1 ? '-R'.($this->bordereau->version - 1) : '');
    }

    public function resume(): array
    {
        $b = $this->bordereau;

        return array_filter([
            'Guichetier' => $b->emetteur?->name,
            'Émis le' => $b->emitted_at?->format('d/m/Y à H:i'),
            'Montant attendu' => Montant::fcfa($b->montant_attendu),
            'Montant déclaré' => Montant::fcfa($b->montant_declare),
            'Montant reçu' => $b->montant_recu === null ? null : Montant::fcfa($b->montant_recu),
            'Montant comptabilisé' => $b->montant_comptabilise === null ? null : Montant::fcfa($b->montant_comptabilise),
            'Statut' => $b->statut->label(),
        ]);
    }

    public function donnees(): array
    {
        return ['bordereau' => $this->bordereau, 'ventes' => $this->bordereau->caisse->lignesVentes(), 'sorties' => $this->bordereau->caisse->lignesSorties()];
    }

    public function vue(): string
    {
        return 'exports.bordereau-versement';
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
        return $this->bordereau->attendFinance() ? 'caisse.bordereau.receive' : 'caisse.bordereau.account';
    }

    public function sujet(): BordereauVersement
    {
        return $this->bordereau;
    }
}
