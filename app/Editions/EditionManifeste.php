<?php

namespace App\Editions;

use App\Enums\StatutTicket;
use App\Enums\TypeEdition;
use App\Models\Bagage\Bagage;
use App\Models\Compagnie\Compagnie;
use App\Models\Ticket\Ticket;
use App\Models\Voyage\VoyageInstance;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class EditionManifeste extends ModeleEdition
{
    /** @var Collection<int, Bagage>|null */
    private ?Collection $bagages = null;

    final public function __construct(private readonly VoyageInstance $instance, private readonly Compagnie $compagnie) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        return new static(VoyageInstance::with([
            'voyage.trajet.depart', 'voyage.trajet.arriver', 'voyage.compagnie',
            'care', 'chauffer', 'tickets.user', 'tickets.autre_personne',
        ])
            ->whereHas('voyage', fn ($q) => $q->where('compagnie_id', $compagnie->id))
            ->findOrFail((string) ($parametres['id'] ?? '')), $compagnie);
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Manifeste;
    }

    public function compagnie(): Compagnie
    {
        return $this->compagnie;
    }

    public function parametres(): array
    {
        return ['id' => (string) $this->instance->getKey()];
    }

    /** Un passager de plus ou de moins fait un nouveau manifeste. */
    protected function empreinte(): string
    {
        return sha1(json_encode([
            $this->parametres(), $this->resume(),
            $this->passagers()->map(fn (Ticket $t): string => $t->id.':'.$t->numero_chaise)->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function titre(): string
    {
        return 'Manifeste d\'embarquement';
    }

    public function prefixe(): string
    {
        return 'MAN';
    }

    public function resume(): array
    {
        return [
            'Trajet' => ($this->instance->villeDepart()?->name ?? '–').' - '.($this->instance->villeArrive()?->name ?? '–'),
            'Départ' => Carbon::parse($this->instance->date)->format('d/m/Y').' à '.Carbon::parse($this->instance->heure)->format('H\hi'),
            'Véhicule' => $this->instance->care?->immatrculation ?? 'Non affecté',
            'Passagers' => (string) $this->passagers()->count(),
            ...($this->bagages()->isEmpty() ? [] : [
                'Bagages' => $this->bagages()->sum(fn (Bagage $b): int => $b->pieces->count()).', '.str_replace('.', ',', (string) $this->bagages()->sum('poids')).' kg',
            ]),
        ];
    }

    public function donnees(): array
    {
        return ['instance' => $this->instance, 'passengers' => $this->passagers(), 'bagages' => $this->bagages()];
    }

    public function vue(): string
    {
        return 'exports.manifeste';
    }

    public function permissionVoir(): string
    {
        return 'embarquement.manifeste.view';
    }

    public function sujet(): VoyageInstance
    {
        return $this->instance;
    }

    /** @return Collection<int, Bagage> */
    private function bagages(): Collection
    {
        return $this->bagages ??= Bagage::whereIn('ticket_id', $this->passagers()->pluck('id'))->enCours()->with('pieces')->get();
    }

    /** @return Collection<int, Ticket> */
    private function passagers(): Collection
    {
        return $this->instance->tickets
            ->filter(fn (Ticket $t): bool => $t->statut !== StatutTicket::Annuler)
            ->sortBy('numero_chaise')->values();
    }
}
