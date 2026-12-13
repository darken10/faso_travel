<?php

namespace App\Editions;

use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Models\Finance\PromoCode;
use App\Models\Ticket\Ticket;
use App\Support\Montant;
use Illuminate\Support\Collection;

class EditionPromos extends ModeleEdition
{
    /** @param Collection<int, array<string, mixed>> $lignes */
    final public function __construct(private readonly Compagnie $compagnie, private readonly string $recherche, private readonly Collection $lignes) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        $recherche = mb_substr(trim((string) ($parametres['q'] ?? '')), 0, 50);
        $promos = PromoCode::where('compagnie_id', $compagnie->id)
            ->when($recherche !== '', fn ($q) => $q->where('code', 'like', '%'.strtoupper($recherche).'%'))
            ->latest()->get();

        $stats = Ticket::withoutGlobalScopes()
            ->whereIn('promo_code_id', $promos->pluck('id'))
            ->selectRaw('promo_code_id, COUNT(*) as utilisations, COALESCE(SUM(reduction), 0) as reduction')
            ->groupBy('promo_code_id')
            ->get()->keyBy('promo_code_id');

        return new static($compagnie, $recherche, $promos->map(fn (PromoCode $p): array => [
            'code' => $p->code,
            'type' => $p->type,
            'valeur' => $p->valeur,
            'periode' => 'Du '.($p->date_debut?->format('d/m/Y') ?? '–').' au '.($p->date_fin?->format('d/m/Y') ?? '–'),
            'active' => $p->active,
            'usage_limit' => $p->usage_limit,
            'utilisations' => (int) ($stats[$p->id]->utilisations ?? 0),
            'reduction' => (int) ($stats[$p->id]->reduction ?? 0),
        ])->toBase());
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Promos;
    }

    public function compagnie(): Compagnie
    {
        return $this->compagnie;
    }

    public function parametres(): array
    {
        return ['q' => $this->recherche];
    }

    protected function empreinte(): string
    {
        return sha1($this->recherche.json_encode($this->lignes, JSON_THROW_ON_ERROR));
    }

    public function titre(): string
    {
        return 'Rapport des codes promo';
    }

    public function prefixe(): string
    {
        return 'PR';
    }

    public function resume(): array
    {
        return [
            'Codes promo' => (string) $this->lignes->count(),
            'Utilisations' => (string) $this->lignes->sum('utilisations'),
            'Réductions accordées' => Montant::fcfa($this->lignes->sum('reduction')),
        ];
    }

    public function donnees(): array
    {
        return [
            'rows' => $this->lignes,
            'totalUtilisations' => (int) $this->lignes->sum('utilisations'),
            'totalReduction' => (int) $this->lignes->sum('reduction'),
        ];
    }

    public function vue(): string
    {
        return 'exports.promos';
    }

    public function permissionVoir(): string
    {
        return 'finance.rapport.export';
    }
}
