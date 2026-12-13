<?php

namespace App\Services\Parc;

use App\Enums\NatureDepense;
use App\Enums\StatutCare;
use App\Exceptions\ParcException;
use App\Models\Compagnie\Care;
use App\Models\Document;
use App\Models\Finance\CategorieDepense;
use App\Models\Finance\Depense;
use App\Models\Parc\EntretienIntervention;
use App\Models\Parc\EntretienPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Carnet d'entretien des cars : échéances, passages au garage, compteur. */
class EntretienService
{
    /** Un relevé plus loin que cela est presque toujours une faute de frappe. */
    private const SAUT_MAX_KM = 20000;

    /** Sans rappel réglé sur le document, on prévient ce nombre de jours avant l'expiration. */
    public const DOCUMENT_JOURS = 15;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{type: string, libelle?: ?string, tous_les_km?: ?int, tous_les_mois?: ?int, dernier_km?: ?int, dernier_at: string, alerte_km?: int, alerte_jours?: int}  $donnees
     */
    public function planifier(Care $care, User $agent, array $donnees, ?EntretienPlan $plan = null): EntretienPlan
    {
        $this->memeCompagnie($care, $agent);
        if (empty($donnees['tous_les_km']) && empty($donnees['tous_les_mois'])) {
            throw new ParcException('Indiquez un nombre de kilomètres, un nombre de mois, ou les deux.');
        }
        if (! empty($donnees['tous_les_km']) && ! isset($donnees['dernier_km'])) {
            throw new ParcException('Indiquez à quel kilométrage cet entretien a été fait la dernière fois.');
        }

        $plan ??= new EntretienPlan(['compagnie_id' => $care->compagnie_id, 'care_id' => $care->id]);
        $plan->fill($donnees + ['alerte_niveau' => EntretienPlan::A_JOUR])->save();

        return $plan;
    }

    /**
     * Enregistre un passage au garage. Son prix devient une dépense du car, et l'échéance repart de là.
     *
     * @param  array{type: string, libelle: string, date: string, km?: ?int, montant?: int, garage?: ?string, pieces?: ?string}  $donnees
     */
    public function enregistrer(Care $care, User $agent, array $donnees, ?EntretienPlan $plan = null, bool $remettreEnService = false): EntretienIntervention
    {
        $this->memeCompagnie($care, $agent);
        if ($plan && (int) $plan->care_id !== (int) $care->id) {
            throw new ParcException('Cette échéance concerne un autre car.');
        }
        if ($plan?->tous_les_km && empty($donnees['km'])) {
            throw new ParcException('Indiquez le kilométrage : la prochaine échéance en dépend.');
        }

        return DB::transaction(function () use ($care, $agent, $donnees, $plan, $remettreEnService): EntretienIntervention {
            $km = $donnees['km'] ?? null;
            // Un passage saisi après coup peut porter un kilométrage plus bas que le compteur du jour.
            if ($km !== null && $km > (int) $care->km_actuel) {
                $this->releverCompteur($care, $km);
            }

            $montant = (int) ($donnees['montant'] ?? 0);
            $depense = $montant > 0 ? $this->depense($care, $agent, NatureDepense::Entretien, [
                'libelle' => $donnees['libelle'], 'montant' => $montant, 'date' => $donnees['date'], 'km' => $km,
                'note' => $donnees['garage'] ?? null,
            ]) : null;

            $avant = $plan ? ['dernier_km' => $plan->dernier_km, 'dernier_at' => $plan->dernier_at->toDateString()] : null;
            $intervention = EntretienIntervention::create([
                'compagnie_id' => $care->compagnie_id, 'care_id' => $care->id, 'entretien_plan_id' => $plan?->id,
                'type' => $donnees['type'], 'libelle' => $donnees['libelle'], 'date' => $donnees['date'], 'km' => $km,
                'montant' => $montant, 'garage' => $donnees['garage'] ?? null, 'pieces' => $donnees['pieces'] ?? null,
                'depense_id' => $depense?->id, 'user_id' => $agent->id, 'plan_avant' => $avant,
            ]);

            if ($plan && $intervention->date->gte($plan->dernier_at)) {
                $plan->update(['dernier_km' => $km ?? $plan->dernier_km, 'dernier_at' => $donnees['date'], 'alerte_niveau' => EntretienPlan::A_JOUR]);
            }
            if ($remettreEnService) {
                $this->remettreEnService($care);
            }

            return $intervention;
        });
    }

    /** Efface une saisie fausse, avec sa dépense, et rend à l'échéance sa valeur d'avant. */
    public function annuler(EntretienIntervention $intervention, User $agent): void
    {
        if ((int) $intervention->compagnie_id !== (int) $agent->compagnie_id) {
            throw new ParcException('Ce passage au garage n\'appartient pas à votre compagnie.');
        }
        $plan = $intervention->plan;
        if ($plan && EntretienIntervention::where('entretien_plan_id', $plan->id)->where('id', '>', $intervention->id)->exists()) {
            throw new ParcException('Un passage plus récent a été enregistré pour cette échéance. Annulez-le d\'abord.');
        }

        DB::transaction(function () use ($intervention, $plan): void {
            $avant = $intervention->attributesToArray();
            if ($plan && $intervention->plan_avant) {
                $plan->update($intervention->plan_avant + ['alerte_niveau' => EntretienPlan::A_JOUR]);
            }
            $intervention->depense?->delete();
            $intervention->delete();
            $this->audit->log('entretien.annuler', $intervention->care, $avant, []);
        });
    }

    /**
     * Plein, péage ou autre frais du car.
     *
     * @param  array{libelle?: ?string, montant: int, date: string, km?: ?int, litres?: ?float, note?: ?string, voyage_instance_id?: ?string}  $donnees
     */
    public function frais(Care $care, User $agent, NatureDepense $nature, array $donnees): Depense
    {
        $this->memeCompagnie($care, $agent);

        return DB::transaction(function () use ($care, $agent, $nature, $donnees): Depense {
            if (isset($donnees['km']) && $donnees['km'] > (int) $care->km_actuel) {
                $this->releverCompteur($care, $donnees['km']);
            }

            return $this->depense($care, $agent, $nature, $donnees);
        });
    }

    /** @param  bool  $corriger  Un responsable peut baisser un compteur mal saisi ; le chauffeur non. */
    public function releverCompteur(Care $care, int $km, bool $corriger = false): void
    {
        $actuel = $care->km_actuel;
        if (! $corriger && $actuel !== null) {
            $lisible = number_format($actuel, 0, ',', ' ');
            if ($km < $actuel) {
                throw new ParcException("Le compteur était déjà à {$lisible} km. Vérifiez votre saisie.");
            }
            if ($km > $actuel + self::SAUT_MAX_KM) {
                throw new ParcException("Le dernier relevé est de {$lisible} km. Vérifiez votre saisie.");
            }
        }

        $care->forceFill(['km_actuel' => $km, 'km_releve_at' => now()])->save();
    }

    public function remettreEnService(Care $care): void
    {
        if ($care->statut === StatutCare::EnPanne) {
            $care->update(['statut' => StatutCare::Disponible]);
        }
    }

    /** Litres aux 100 km, mesurés d'un plein à l'autre. Il faut au moins deux pleins avec le kilométrage. */
    public function consommation(Care $care): ?float
    {
        $pleins = Depense::withoutGlobalScopes()->where('care_id', $care->id)->where('nature', NatureDepense::Carburant)
            ->whereNotNull('litres')->whereNotNull('km')->orderByDesc('km')->limit(10)->get(['litres', 'km'])->reverse()->values();
        $distance = $pleins->isEmpty() ? 0 : $pleins->last()->km - $pleins->first()->km;

        // Le premier plein a servi avant la distance mesurée.
        return $distance > 0 ? round($pleins->skip(1)->sum('litres') * 100 / $distance, 1) : null;
    }

    /** @return Collection<int, EntretienPlan> Échéances de la compagnie, les plus pressées d'abord. */
    public function echeances(int $compagnieId, ?int $careId = null): Collection
    {
        return EntretienPlan::ofCompagnie($compagnieId)->when($careId, fn ($q) => $q->where('care_id', $careId))->with('care')->get()
            ->sortBy(fn (EntretienPlan $p): array => [-$p->niveau(), $p->joursRestants() ?? 9999, $p->kmRestants() ?? PHP_INT_MAX])->values();
    }

    /** @return Collection<int, Document> Assurance, visite technique, permis… expirés ou près de l'être. */
    public function documentsAPrevoir(?int $compagnieId = null): Collection
    {
        return Document::with(['documentable', 'rappels'])->where('has_expiration', true)->whereNotNull('date_expiration')
            ->when($compagnieId, fn ($q) => $q->where('compagnie_id', $compagnieId))
            ->whereIn('documentable_type', [Care::class, \App\Models\Compagnie\Chauffer::class])
            ->orderBy('date_expiration')->get()
            ->filter(fn (Document $d): bool => $d->documentable !== null && self::niveauDocument($d) > 0)->values();
    }

    public static function niveauDocument(Document $document): int
    {
        $reste = (int) today()->diffInDays($document->date_expiration, false);
        $avance = $document->rappels->max(fn ($r): int => $r->delai_unite === 'heures' ? (int) ceil($r->delai_valeur / 24) : (int) $r->delai_valeur) ?? self::DOCUMENT_JOURS;

        return match (true) {
            $reste < 0 => EntretienPlan::DEPASSE,
            $reste <= $avance => EntretienPlan::BIENTOT,
            default => EntretienPlan::A_JOUR,
        };
    }

    private function depense(Care $care, User $agent, NatureDepense $nature, array $d): Depense
    {
        return Depense::create([
            'compagnie_id' => $care->compagnie_id,
            'categorie_depense_id' => CategorieDepense::firstOrCreate(['compagnie_id' => $care->compagnie_id, 'nom' => $nature->label()])->id,
            'libelle' => ($d['libelle'] ?? null) ?: $nature->label().', '.$care->immatrculation,
            'montant' => $d['montant'], 'date_depense' => $d['date'], 'note' => $d['note'] ?? null, 'user_id' => $agent->id,
            'care_id' => $care->id, 'voyage_instance_id' => $d['voyage_instance_id'] ?? null, 'nature' => $nature,
            'litres' => $d['litres'] ?? null, 'km' => $d['km'] ?? null,
        ]);
    }

    private function memeCompagnie(Care $care, User $agent): void
    {
        if ((int) $care->compagnie_id !== (int) $agent->compagnie_id) {
            throw new ParcException('Ce car n\'appartient pas à votre compagnie.');
        }
    }
}
