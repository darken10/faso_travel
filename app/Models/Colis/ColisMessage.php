<?php

namespace App\Models\Colis;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Événements : arrivee (annoncée sur demande du guichet), relance_1 à relance_3 (colis qui
 * attend, automatique), retrait (automatique, à l'expéditeur).
 * Statuts : en_attente, en_cours (envoi à Nexora), soumis (accepté par Nexora), envoye
 * (accepté par l'opérateur), remis (reçu sur le téléphone), echec.
 */
class ColisMessage extends Model
{
    public const ARRIVEE = 'arrivee';

    public const RETRAIT = 'retrait';

    public const RELANCE = 'relance_';

    protected $table = 'colis_messages';

    protected $fillable = ['colis_id', 'evenement', 'role', 'canal', 'telephone', 'statut', 'nexora_id', 'tentatives', 'relances', 'erreur', 'envoye_at'];

    protected function casts(): array
    {
        return ['tentatives' => 'integer', 'envoye_at' => 'datetime'];
    }

    public function estRelance(): bool
    {
        return str_starts_with((string) $this->evenement, self::RELANCE);
    }

    /** « Colis arrivé », tel qu'affiché au guichet. */
    public function evenementLisible(): string
    {
        return match (true) {
            $this->evenement === self::RETRAIT => 'colis retiré',
            $this->estRelance() => 'relance '.substr($this->evenement, strlen(self::RELANCE)),
            default => 'colis arrivé',
        };
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }
}
