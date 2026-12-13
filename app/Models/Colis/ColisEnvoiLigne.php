<?php

namespace App\Models\Colis;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ColisEnvoiLigne extends Model
{
    public const CHARGE = 'charge';

    public const RECU = 'recu';

    public const MANQUANT = 'manquant';

    protected $table = 'colis_envoi_lignes';

    protected $fillable = ['colis_envoi_id', 'colis_id', 'statut', 'recu_at'];

    protected function casts(): array
    {
        return ['recu_at' => 'datetime'];
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }

    public function envoi(): BelongsTo
    {
        return $this->belongsTo(ColisEnvoi::class, 'colis_envoi_id');
    }
}
