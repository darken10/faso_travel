<?php

namespace App\Models\Voyage;

use App\Enums\TypeAlerteVoyage;
use App\Models\User;
use App\Models\Ville\Ville;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande d'un voyageur d'être prévenu. Elle ne sert qu'une fois. */
class AlerteVoyage extends Model
{
    protected $table = 'alertes_voyage';

    protected $fillable = ['user_id', 'type', 'voyage_instance_id', 'depart_id', 'arriver_id', 'date', 'places', 'notified_at'];

    protected function casts(): array
    {
        return [
            'type' => TypeAlerteVoyage::class,
            'date' => 'date',
            'places' => 'integer',
            'notified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function voyageInstance(): BelongsTo
    {
        return $this->belongsTo(VoyageInstance::class);
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Ville::class, 'depart_id');
    }

    public function arriver(): BelongsTo
    {
        return $this->belongsTo(Ville::class, 'arriver_id');
    }

    /** À montrer au voyageur : celles qui courent, et celles tout juste satisfaites. */
    public function scopeVisibles(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->actives()->orWhere('notified_at', '>=', now()->subDays(2)));
    }

    /** Alertes encore utiles : pas déjà envoyées, pas sur une date passée. */
    public function scopeActives(Builder $query): Builder
    {
        return $query->whereNull('notified_at')
            ->where(fn (Builder $q) => $q->whereNull('date')->orWhereDate('date', '>=', today()));
    }
}
