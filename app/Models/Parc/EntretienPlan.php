<?php

namespace App\Models\Parc;

use App\Enums\TypeEntretien;
use App\Models\Compagnie\Care;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entretien qui revient tous les tant de kilomètres, tous les tant de mois, ou au premier des deux. */
class EntretienPlan extends Model
{
    public const A_JOUR = 0;

    public const BIENTOT = 1;

    public const DEPASSE = 2;

    protected $fillable = [
        'compagnie_id', 'care_id', 'type', 'libelle', 'tous_les_km', 'tous_les_mois', 'dernier_km', 'dernier_at',
        'alerte_km', 'alerte_jours', 'alerte_niveau',
    ];

    protected $attributes = ['alerte_km' => 1000, 'alerte_jours' => 15, 'alerte_niveau' => 0];

    protected function casts(): array
    {
        return ['type' => TypeEntretien::class, 'dernier_at' => 'date'];
    }

    public function care(): BelongsTo
    {
        return $this->belongsTo(Care::class)->withoutGlobalScopes();
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('entretien_plans.compagnie_id', $compagnieId);
    }

    public function nom(): string
    {
        return $this->libelle ?: $this->type->label();
    }

    public function prochainKm(): ?int
    {
        return $this->tous_les_km === null || $this->dernier_km === null ? null : $this->dernier_km + $this->tous_les_km;
    }

    public function prochainAt(): ?CarbonInterface
    {
        return $this->tous_les_mois === null ? null : $this->dernier_at->copy()->addMonthsNoOverflow($this->tous_les_mois);
    }

    /** Négatif quand l'échéance est passée, null quand le compteur n'a jamais été relevé. */
    public function kmRestants(): ?int
    {
        return $this->prochainKm() === null || $this->care?->km_actuel === null ? null : $this->prochainKm() - $this->care->km_actuel;
    }

    public function joursRestants(): ?int
    {
        return $this->prochainAt() === null ? null : (int) today()->diffInDays($this->prochainAt(), false);
    }

    public function niveau(): int
    {
        $km = $this->kmRestants();
        $jours = $this->joursRestants();

        return match (true) {
            ($km !== null && $km <= 0) || ($jours !== null && $jours < 0) => self::DEPASSE,
            ($km !== null && $km <= $this->alerte_km) || ($jours !== null && $jours <= $this->alerte_jours) => self::BIENTOT,
            default => self::A_JOUR,
        };
    }

    /** « dans 800 km ou 12 jours », « dépassé de 300 km » */
    public function echeance(): string
    {
        $km = $this->kmRestants();
        $jours = $this->joursRestants();
        $kmLisible = fn (int $n): string => number_format(abs($n), 0, ',', ' ').' km';
        $joursLisible = fn (int $n): string => abs($n).' jour'.(abs($n) > 1 ? 's' : '');

        $retards = array_filter([
            $km !== null && $km < 0 ? $kmLisible($km) : null,
            $jours !== null && $jours < 0 ? $joursLisible($jours) : null,
        ]);
        if ($retards !== []) {
            return 'dépassé de '.implode(' et ', $retards);
        }
        if ($km === 0 || $jours === 0) {
            return 'à faire aujourd\'hui';
        }

        $restes = array_filter([$km === null ? null : $kmLisible($km), $jours === null ? null : $joursLisible($jours)]);

        return $restes === [] ? 'compteur à relever' : 'dans '.implode(' ou ', $restes);
    }
}
