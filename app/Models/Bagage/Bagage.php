<?php

namespace App\Models\Bagage;

use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\Ticket\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Une pesée : les bagages déposés ensemble par un passager, et le supplément qu'il a payé. */
class Bagage extends Model
{
    protected $table = 'bagages';

    protected $fillable = [
        'compagnie_id', 'ticket_id', 'gare_id', 'user_id', 'caisse_id', 'poids', 'poids_facture', 'prix_kg', 'montant',
        'annule_at', 'annule_par', 'annule_motif',
    ];

    protected function casts(): array
    {
        return [
            'poids' => 'float', 'poids_facture' => 'float', 'prix_kg' => 'integer', 'montant' => 'integer',
            'annule_at' => 'datetime',
        ];
    }

    public function compagnie(): BelongsTo
    {
        return $this->belongsTo(Compagnie::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function gare(): BelongsTo
    {
        return $this->belongsTo(Gare::class)->withoutGlobalScopes();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function caisse(): BelongsTo
    {
        return $this->belongsTo(Caisse::class)->withoutGlobalScopes();
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(BagagePiece::class)->orderBy('rang');
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('bagages.compagnie_id', $compagnieId);
    }

    public function scopeEnCours(Builder $query): Builder
    {
        return $query->whereNull('bagages.annule_at');
    }

    /** Suppléments réellement gardés : une pesée annulée a été remboursée. */
    public function scopeEncaisses(Builder $query): Builder
    {
        return $query->whereNull('bagages.annule_at')->where('bagages.montant', '>', 0);
    }

    public function numero(): string
    {
        return 'BG-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function passager(): string
    {
        $t = $this->ticket;

        return (string) (($t?->is_my_ticket ? $t->user?->name : $t?->autre_personne?->name) ?? $t?->user?->name ?? 'Passager');
    }
}
