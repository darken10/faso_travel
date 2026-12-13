<?php

namespace App\Models\Colis;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Événements : arrivee (annoncée sur demande du guichet), retrait (automatique, à l'expéditeur).
 * Statuts : en_attente, en_cours (envoi à Nexora), soumis (accepté par Nexora), envoye
 * (accepté par l'opérateur), remis (reçu sur le téléphone), echec.
 */
class ColisMessage extends Model
{
    public const ARRIVEE = 'arrivee';

    public const RETRAIT = 'retrait';

    protected $table = 'colis_messages';

    protected $fillable = ['colis_id', 'evenement', 'role', 'canal', 'telephone', 'statut', 'nexora_id', 'tentatives', 'relances', 'erreur', 'envoye_at'];

    protected function casts(): array
    {
        return ['tentatives' => 'integer', 'envoye_at' => 'datetime'];
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }
}
