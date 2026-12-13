<?php

namespace App\Models\Colis;

use App\Enums\TypePiece;
use App\Models\Finance\Caisse;
use App\Models\Finance\Depense;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Colis déclaré perdu : ce que la compagnie doit au client, puis ce qu'elle lui a versé. */
class ColisPerte extends Model
{
    protected $table = 'colis_pertes';

    protected $fillable = [
        'motif', 'montant', 'decide_par', 'beneficiaire', 'piece_type', 'piece_numero',
        'caisse_id', 'depense_id', 'paye_par', 'paye_at',
    ];

    protected $hidden = ['piece_numero'];

    protected function casts(): array
    {
        return ['montant' => 'integer', 'piece_type' => TypePiece::class, 'piece_numero' => 'encrypted', 'paye_at' => 'datetime'];
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }

    public function decidePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par');
    }

    public function payePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paye_par');
    }

    public function caisse(): BelongsTo
    {
        return $this->belongsTo(Caisse::class)->withoutGlobalScopes();
    }

    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class)->withoutGlobalScopes();
    }

    public function scopeAPayer(Builder $query): Builder
    {
        return $query->whereNull('paye_at')->where('montant', '>', 0);
    }

    public function numero(): string
    {
        return 'DD-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
