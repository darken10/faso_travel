<?php

namespace App\Editions;

use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\PromoCode;
use App\Models\Ticket\Ticket;
use App\Support\Montant;
use Illuminate\Support\Collection;

class EditionPromo extends ModeleEdition
{
    /** @param Collection<int, Ticket> $tickets */
    final public function __construct(private readonly Compagnie $compagnie, private readonly PromoCode $promo, private readonly Collection $tickets) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        $promo = PromoCode::where('compagnie_id', $compagnie->id)->findOrFail((int) ($parametres['id'] ?? 0));

        return new static($compagnie, $promo, Ticket::withoutGlobalScopes()->where('promo_code_id', $promo->id)
            ->with(['user', 'autre_personne', 'voyageInstance.voyage.trajet.depart', 'voyageInstance.voyage.trajet.arriver', 'payements'])
            ->latest()->get());
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Promo;
    }

    public function compagnie(): Compagnie
    {
        return $this->compagnie;
    }

    public function parametres(): array
    {
        return ['id' => $this->promo->id];
    }

    protected function empreinte(): string
    {
        return $this->empreinteDesChiffres();
    }

    public function titre(): string
    {
        return 'Bénéficiaires du code '.$this->promo->code;
    }

    public function prefixe(): string
    {
        return 'PR';
    }

    public function resume(): array
    {
        return [
            'Code' => $this->promo->code,
            'Utilisations' => (string) $this->tickets->count(),
            'Réductions accordées' => Montant::fcfa($this->tickets->sum('reduction')),
        ];
    }

    public function donnees(): array
    {
        return [
            'promo' => $this->promo,
            'tickets' => $this->tickets,
            'totalUtilisations' => $this->tickets->count(),
            'totalReduction' => (int) $this->tickets->sum('reduction'),
        ];
    }

    public function vue(): string
    {
        return 'exports.promo-detail';
    }

    public function permissionVoir(): string
    {
        return 'finance.rapport.export';
    }
}
