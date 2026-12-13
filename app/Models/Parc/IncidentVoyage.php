<?php

namespace App\Models\Parc;

use App\Enums\TypeIncident;
use App\Models\Compagnie\Care;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Panne, retard ou accident signalé par le chauffeur pendant son voyage. */
class IncidentVoyage extends Model
{
    protected $table = 'incidents_voyage';

    protected $fillable = [
        'compagnie_id', 'voyage_instance_id', 'care_id', 'user_id', 'type', 'retard_minutes', 'lieu', 'description',
        'voyageurs_prevenus_at', 'resolu_at', 'resolu_par', 'resolution',
    ];

    protected function casts(): array
    {
        return ['type' => TypeIncident::class, 'voyageurs_prevenus_at' => 'datetime', 'resolu_at' => 'datetime'];
    }

    public function voyageInstance(): BelongsTo
    {
        return $this->belongsTo(VoyageInstance::class)->withTrashed();
    }

    public function care(): BelongsTo
    {
        return $this->belongsTo(Care::class)->withoutGlobalScopes();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resoluPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolu_par');
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('incidents_voyage.compagnie_id', $compagnieId);
    }

    public function scopeOuverts(Builder $query): Builder
    {
        return $query->whereNull('incidents_voyage.resolu_at');
    }

    /** Une portée « gare » ne voit que les départs et les arrivées de ses gares. */
    public function scopeVisiblesPar(Builder $query, User $user): Builder
    {
        return $query->ofCompagnie((int) $user->compagnie_id)
            ->when($user->porteePour('voyage.incident.view') === 'gare', fn (Builder $q) => $q->whereHas('voyageInstance.voyage',
                fn (Builder $q) => $q->whereIn('depart_id', $user->gareIds())->orWhereIn('arrive_id', $user->gareIds())));
    }

    public function titre(): string
    {
        $duree = $this->retard_minutes ? self::duree($this->retard_minutes) : null;

        return match (true) {
            $duree === null => $this->type->label(),
            $this->type === TypeIncident::Retard => "Retard de {$duree}",
            default => "{$this->type->label()}, environ {$duree} de retard",
        };
    }

    /** « 45 min », « 1 h 30 » */
    public static function duree(int $minutes): string
    {
        return $minutes < 60 ? $minutes.' min' : intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) : '');
    }
}
