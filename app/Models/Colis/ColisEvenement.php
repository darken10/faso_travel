<?php

namespace App\Models\Colis;

use App\Enums\StatutColis;
use App\Models\Compagnie\Gare;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ColisEvenement extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'colis_evenements';

    protected $fillable = ['colis_id', 'statut', 'user_id', 'caisse_id', 'gare_id', 'voyage_instance_id', 'note'];

    protected function casts(): array
    {
        return ['statut' => StatutColis::class, 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }

    public function gare(): BelongsTo
    {
        return $this->belongsTo(Gare::class)->withoutGlobalScopes();
    }

    public function voyageInstance(): BelongsTo
    {
        return $this->belongsTo(VoyageInstance::class);
    }
}
