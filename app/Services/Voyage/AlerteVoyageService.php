<?php

namespace App\Services\Voyage;

use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Enums\TypeAlerteVoyage;
use App\Exceptions\AlerteInutileException;
use App\Models\User;
use App\Models\Voyage\AlerteVoyage;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\Voyage\AlerteVoyageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/** Prévient un voyageur quand une place se libère ou qu'un trajet ouvre. */
class AlerteVoyageService
{
    /** Une alerte identique et encore active est réutilisée plutôt que doublée. */
    public function surveillerPlaces(User $user, VoyageInstance $instance, int $places): AlerteVoyage
    {
        if (! $this->enVente($instance)) {
            throw new AlerteInutileException("Ce voyage n'est plus en vente.");
        }
        if ($this->placesRestantes($instance) >= $places) {
            throw new AlerteInutileException('Il reste des places sur ce voyage : vous pouvez réserver maintenant.');
        }

        return AlerteVoyage::updateOrCreate(
            ['user_id' => $user->id, 'type' => TypeAlerteVoyage::Place, 'voyage_instance_id' => $instance->id, 'notified_at' => null],
            ['places' => $places, 'date' => $instance->date],
        );
    }

    public function surveillerTrajet(User $user, int $departId, int $arriverId, ?string $date, int $places): AlerteVoyage
    {
        $alerte = new AlerteVoyage([
            'type' => TypeAlerteVoyage::Trajet, 'depart_id' => $departId, 'arriver_id' => $arriverId, 'date' => $date, 'places' => $places,
        ]);
        if ($this->departPour($alerte)) {
            throw new AlerteInutileException('Un départ est déjà disponible sur ce trajet.');
        }

        $existante = AlerteVoyage::actives()
            ->where(['user_id' => $user->id, 'type' => TypeAlerteVoyage::Trajet, 'depart_id' => $departId, 'arriver_id' => $arriverId])
            ->when($date, fn (Builder $q) => $q->whereDate('date', $date), fn (Builder $q) => $q->whereNull('date'))
            ->first();
        if ($existante) {
            $existante->update(['places' => $places]);

            return $existante;
        }

        $alerte->user_id = $user->id;
        $alerte->save();

        return $alerte;
    }

    /** Envoie les alertes satisfaites. Renvoie le nombre de voyageurs prévenus. */
    public function envoyer(): int
    {
        $envoyees = 0;

        AlerteVoyage::actives()->with(['user', 'voyageInstance.care'])->chunkById(200, function ($alertes) use (&$envoyees): void {
            foreach ($alertes as $alerte) {
                $depart = $this->departPour($alerte);
                if (! $depart || ! $alerte->user) {
                    continue;
                }

                // Marquée avant l'envoi : un canal en panne ne doit pas faire
                // repartir la même alerte toutes les cinq minutes.
                $alerte->update(['notified_at' => now(), 'voyage_instance_id' => $depart->id]);
                try {
                    $alerte->user->notify(new AlerteVoyageNotification($alerte, $depart, $this->placesRestantes($depart)));
                    $envoyees++;
                } catch (\Throwable $e) {
                    Log::warning("[alerte-voyage] alerte {$alerte->id} : {$e->getMessage()}");
                }
            }
        });

        return $envoyees;
    }

    /** Le départ qui satisfait l'alerte, s'il existe. */
    private function departPour(AlerteVoyage $alerte): ?VoyageInstance
    {
        if ($alerte->type === TypeAlerteVoyage::Place) {
            $instance = $alerte->voyageInstance;

            return $instance && $this->convient($instance, $alerte->places) ? $instance : null;
        }

        return VoyageInstance::query()
            ->with(['voyage', 'care'])
            // Seuls ces voyages apparaissent dans la recherche de l'application.
            ->whereHas('voyage', fn (Builder $q) => $q->where('is_quotidient', true)
                ->whereHas('trajet', fn (Builder $t) => $t->where('depart_id', $alerte->depart_id)->where('arriver_id', $alerte->arriver_id)))
            ->when(
                $alerte->date,
                fn (Builder $q) => $q->whereDate('date', $alerte->date),
                fn (Builder $q) => $q->whereDate('date', '>=', today()),
            )
            ->orderBy('date')->orderBy('heure')
            ->get()
            ->first(fn (VoyageInstance $instance): bool => $this->convient($instance, $alerte->places));
    }

    private function convient(VoyageInstance $instance, int $places): bool
    {
        return $this->enVente($instance) && $this->placesRestantes($instance) >= $places;
    }

    private function enVente(VoyageInstance $instance): bool
    {
        return in_array($instance->statut, [StatutVoyageInstance::DISPONIBLE, StatutVoyageInstance::RETARDE], true)
            && $instance->getHeureDepart()->isFuture();
    }

    public function placesRestantes(VoyageInstance $instance): int
    {
        $capacite = $instance->nb_place ?: ($instance->care?->number_place ?? 50);

        return max(0, $capacite - $instance->tickets()->where('statut', '!=', StatutTicket::Annuler)->count());
    }
}
