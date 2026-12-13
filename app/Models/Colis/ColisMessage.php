<?php

namespace App\Models\Colis;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Statuts : en_attente, en_cours (envoi à Nexora), soumis (accepté par Nexora), envoye
 * (accepté par l'opérateur), remis (reçu sur le téléphone), echec.
 */
class ColisMessage extends Model
{
    protected $table = 'colis_messages';

    protected $fillable = ['colis_id', 'role', 'canal', 'telephone', 'statut', 'nexora_id', 'tentatives', 'relances', 'erreur', 'envoye_at'];

    protected function casts(): array
    {
        return ['tentatives' => 'integer', 'envoye_at' => 'datetime'];
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }
}
