<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Enums\StatutEnvoiColis;
use App\Enums\StatutVoyageInstance;
use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Models\Colis\ColisEnvoiLigne;
use App\Models\Compagnie\Gare;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\ColisNotification;
use Illuminate\Database\Eloquent\Collection as Colisage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Pointage des colis : la sortie (chargement au départ) et l'entrée (déchargement à l'arrivée).
 *
 * Le scan dit où se trouve le colis. Il prime sur ce qui était prévu : un colis scanné dans
 * une gare y est, même si personne n'avait annoncé son arrivée.
 */
class ColisEnvoiService
{
    public function __construct(private readonly ColisService $colis) {}

    /** Ouvre une sortie, ou rouvre celle qui est déjà en cours pour le même véhicule. */
    public function ouvrir(User $agent, int $gareDepartId, int $gareArriveeId, ?VoyageInstance $instance = null, ?string $vehicule = null): ColisEnvoi
    {
        $compagnieId = (int) $agent->compagnie_id;
        $gares = Gare::withoutGlobalScopes()->whereIn('id', [$gareDepartId, $gareArriveeId])
            ->where(fn ($q) => $q->where('compagnie_id', $compagnieId)->orWhere('is_default', true))->get()->keyBy('id');
        $vehicule = trim((string) $vehicule) ?: null;

        if ($gares->count() < 2) {
            throw new ColisException('Choisissez deux gares différentes de votre compagnie.');
        }
        $this->colis->exigerGare($agent, $gareDepartId, 'Vous ne pouvez faire une sortie que depuis votre gare.');

        if ($instance) {
            $this->verifierCar($instance, $compagnieId, $gares[$gareDepartId], $gares[$gareArriveeId]);
            $vehicule = null;
        } elseif ($vehicule === null) {
            throw new ColisException('Choisissez un car, ou indiquez le véhicule.');
        }

        return DB::transaction(function () use ($agent, $compagnieId, $gareDepartId, $gareArriveeId, $instance, $vehicule): ColisEnvoi {
            // Verrou sur la gare : deux agents qui ouvrent la même sortie doivent partager la même liste.
            Gare::withoutGlobalScopes()->whereKey($gareDepartId)->lockForUpdate()->first();
            $cles = [
                'compagnie_id' => $compagnieId, 'gare_depart_id' => $gareDepartId, 'gare_arrivee_id' => $gareArriveeId,
                'voyage_instance_id' => $instance?->id, 'vehicule' => $vehicule, 'statut' => StatutEnvoiColis::Ouvert,
            ];

            return ColisEnvoi::where($cles)->first() ?? ColisEnvoi::create($cles + ['ouvert_par' => $agent->id]);
        });
    }

    private function verifierCar(VoyageInstance $instance, int $compagnieId, Gare $depart, Gare $arrivee): void
    {
        if ((int) $instance->voyage?->compagnie_id !== $compagnieId) {
            throw new ColisException('Ce départ n\'appartient pas à votre compagnie.');
        }
        if ($instance->villeDepart()?->id !== $depart->ville_id || $instance->villeArrive()?->id !== $arrivee->ville_id) {
            throw new ColisException('Ce car ne va pas de '.$depart->ville?->name.' à '.$arrivee->ville?->name.'.');
        }
        if (in_array($instance->statut, [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF], true)) {
            throw new ColisException('Ce départ est annulé.');
        }
        if ($instance->getHeureDepart()->lt(now()->subDay())) {
            throw new ColisException('Ce départ est déjà passé.');
        }
    }

    /**
     * Cars de la compagnie entre les villes de ces deux gares, d'hier à dans trois jours.
     *
     * @return Collection<int, VoyageInstance>
     */
    public function cars(int $compagnieId, Gare $depart, Gare $arrivee): Collection
    {
        return VoyageInstance::query()
            ->whereHas('voyage', fn ($q) => $q->withoutGlobalScopes()->where('compagnie_id', $compagnieId)
                ->whereHas('trajet', fn ($q) => $q->where('depart_id', $depart->ville_id)->where('arriver_id', $arrivee->ville_id)))
            ->whereBetween('date', [today()->subDay()->toDateString(), today()->addDays(3)->toDateString()])
            ->whereNotIn('statut', [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF])
            ->with('care')->orderBy('date')->orderBy('heure')->get()
            ->reject(fn (VoyageInstance $i): bool => $i->getHeureDepart()->lt(now()->subHours(6)))
            ->values();
    }

    /**
     * Scanne un colis au départ.
     *
     * @param  bool  $correspondance  L'agent confirme que le colis passe par cette gare pour aller plus loin.
     */
    public function charger(ColisEnvoi $envoi, Colis $colis, User $agent, bool $correspondance = false): Colis
    {
        return DB::transaction(function () use ($envoi, $colis, $agent, $correspondance): Colis {
            $envoi = $this->verrouiller($envoi, $agent);
            $this->colis->exigerGare($agent, $envoi->gare_depart_id, 'Cette sortie ne part pas de votre gare.');
            if ($envoi->statut !== StatutEnvoiColis::Ouvert) {
                throw new ColisException('Cette sortie est déjà terminée. Ouvrez-en une nouvelle.');
            }

            return $this->colis->avancer($colis, $agent,
                [StatutColis::Enregistre, StatutColis::Transit, StatutColis::Embarque, StatutColis::Manquant], StatutColis::Embarque,
                function (Colis $colis) use ($envoi, $correspondance): void {
                    if ($colis->statut === StatutColis::Embarque && (int) $colis->colis_envoi_id === $envoi->id) {
                        throw new ColisException('Ce colis est déjà scanné dans cette sortie.');
                    }
                    if ((int) $colis->gare_actuelle_id !== $envoi->gare_depart_id) {
                        throw new ColisException('Ce colis est noté à '.$colis->gareActuelle?->name.'. Scannez d\'abord son arrivée ici.');
                    }
                    if ((int) $colis->gare_arrivee_id !== $envoi->gare_arrivee_id && ! $correspondance) {
                        throw new ColisException('Ce colis va à '.$this->lieu($colis->gareArrivee).', pas à '.$this->lieu($envoi->gareArrivee).'.', raison: ColisException::AUTRE_DESTINATION);
                    }

                    // Resté au quai alors que sa sortie était notée : il quitte l'ancienne liste.
                    // Une ligne « manquant » reste, c'est la trace de l'incident.
                    ColisEnvoiLigne::where('colis_id', $colis->id)->where('statut', ColisEnvoiLigne::CHARGE)->delete();
                    ColisEnvoiLigne::updateOrCreate(['colis_envoi_id' => $envoi->id, 'colis_id' => $colis->id], ['statut' => ColisEnvoiLigne::CHARGE]);
                    $colis->colis_envoi_id = $envoi->id;
                    $colis->voyage_instance_id = $envoi->voyage_instance_id;
                },
                $envoi->numero().', vers '.$envoi->gareArrivee?->name.', '.$envoi->transport());
        }, 3);
    }

    /** Retire d'une sortie en cours un colis scanné par erreur. */
    public function retirer(ColisEnvoi $envoi, Colis $colis, User $agent): Colis
    {
        return DB::transaction(function () use ($envoi, $colis, $agent): Colis {
            $envoi = $this->verrouiller($envoi, $agent);
            $this->colis->exigerGare($agent, $envoi->gare_depart_id, 'Cette sortie ne part pas de votre gare.');
            if ($envoi->statut !== StatutEnvoiColis::Ouvert) {
                throw new ColisException('Cette sortie est terminée : sa liste ne change plus.');
            }
            $retour = (int) $colis->gare_actuelle_id === (int) $colis->gare_depart_id ? StatutColis::Enregistre : StatutColis::Transit;

            return $this->colis->avancer($colis, $agent, [StatutColis::Embarque], $retour, function (Colis $colis) use ($envoi): void {
                if ((int) $colis->colis_envoi_id !== $envoi->id) {
                    throw new ColisException('Ce colis n\'est pas dans cette sortie.');
                }
                $envoi->lignes()->where('colis_id', $colis->id)->delete();
                $colis->colis_envoi_id = null;
                $colis->voyage_instance_id = null;
            }, 'Retiré de '.$envoi->numero());
        }, 3);
    }

    public function terminerSortie(ColisEnvoi $envoi, User $agent): ColisEnvoi
    {
        return DB::transaction(function () use ($envoi, $agent): ColisEnvoi {
            $envoi = $this->verrouiller($envoi, $agent);
            $this->colis->exigerGare($agent, $envoi->gare_depart_id, 'Cette sortie ne part pas de votre gare.');
            if ($envoi->statut !== StatutEnvoiColis::Ouvert) {
                throw new ColisException('Cette sortie est déjà terminée.');
            }
            if ($envoi->lignes()->doesntExist()) {
                throw new ColisException('Aucun colis n\'a été scanné dans cette sortie.');
            }
            $envoi->update(['statut' => StatutEnvoiColis::Parti, 'parti_at' => now()]);

            return $envoi;
        });
    }

    /**
     * Scanne un colis au déchargement. Dans sa gare il est à retirer, ailleurs il doit repartir.
     */
    public function recevoir(Colis $colis, int $gareId, User $agent): Colis
    {
        $this->colis->exigerGare($agent, $gareId, 'Vous ne pouvez pointer que les arrivées de votre gare.');
        $gare = Gare::withoutGlobalScopes()->where(fn ($q) => $q->where('compagnie_id', $agent->compagnie_id)->orWhere('is_default', true))->find($gareId)
            ?? throw new ColisException('Cette gare n\'appartient pas à votre compagnie.');
        $aDestination = (int) $colis->gare_arrivee_id === $gareId;
        $retrouve = false;

        $colis = $this->colis->avancer($colis, $agent,
            [StatutColis::Enregistre, StatutColis::Embarque, StatutColis::Transit, StatutColis::Manquant],
            $aDestination ? StatutColis::Arrive : StatutColis::Transit,
            function (Colis $colis) use ($gareId, &$retrouve): void {
                if ((int) $colis->gare_actuelle_id === $gareId) {
                    throw new ColisException(match ($colis->statut) {
                        StatutColis::Transit => 'Ce colis est déjà pointé ici. Il doit continuer vers '.$this->lieu($colis->gareArrivee).'.',
                        StatutColis::Enregistre => 'Ce colis part d\'ici. Scannez-le dans une sortie.',
                        default => 'Ce colis est sorti d\'ici. S\'il n\'est pas parti, scannez-le dans une nouvelle sortie.',
                    });
                }
                $retrouve = $colis->statut === StatutColis::Manquant;

                if ($colis->colis_envoi_id) {
                    ColisEnvoiLigne::where('colis_envoi_id', $colis->colis_envoi_id)->where('colis_id', $colis->id)
                        ->update(['statut' => ColisEnvoiLigne::RECU, 'recu_at' => now()]);
                    // L'agent de départ a oublié de terminer : le véhicule est pourtant arrivé.
                    ColisEnvoi::whereKey($colis->colis_envoi_id)->where('statut', StatutEnvoiColis::Ouvert)
                        ->update(['statut' => StatutEnvoiColis::Parti, 'parti_at' => now()]);
                }
                $colis->gare_actuelle_id = $gareId;
            },
            $aDestination ? null : 'Déchargé à '.$gare->name.', à réexpédier vers '.$colis->gareArrivee?->name);

        if ($retrouve && $colis->envoi) {
            $this->prevenir($colis->envoi, 'Colis retrouvé', "Le colis {$colis->codeLisible()}, signalé manquant, a été scanné à {$gare->name}.", 'colis/'.$colis->id);
        }

        return $colis;
    }

    /**
     * Fin du déchargement. Ce qui était parti et n'a pas été scanné est signalé à la gare de départ.
     *
     * @return Colisage<int, Colis> Colis manquants.
     */
    public function terminerArrivee(ColisEnvoi $envoi, User $agent): Colisage
    {
        $manquants = DB::transaction(function () use ($envoi, $agent): Colisage {
            $envoi = $this->verrouiller($envoi, $agent);
            $this->colis->exigerGare($agent, $envoi->gare_arrivee_id, 'Cet envoi n\'est pas destiné à votre gare.');
            if ($envoi->statut === StatutEnvoiColis::Pointe) {
                throw new ColisException('L\'arrivée de cet envoi est déjà pointée.');
            }

            $lignes = $envoi->lignes()->where('statut', ColisEnvoiLigne::CHARGE)->pluck('colis_id');
            $manquants = Colis::whereKey($lignes)->get()->map(fn (Colis $colis): Colis => $this->colis->avancer(
                $colis, $agent, [StatutColis::Embarque], StatutColis::Manquant, fn () => null,
                $envoi->numero().' : non scanné à '.$envoi->gareArrivee?->name));
            $envoi->lignes()->where('statut', ColisEnvoiLigne::CHARGE)->update(['statut' => ColisEnvoiLigne::MANQUANT]);
            $envoi->update([
                'statut' => StatutEnvoiColis::Pointe, 'pointe_at' => now(), 'pointe_par' => $agent->id,
                'parti_at' => $envoi->parti_at ?? now(),
            ]);

            return new Colisage($manquants->all());
        }, 3);

        if ($manquants->isNotEmpty()) {
            $codes = $manquants->take(5)->map(fn (Colis $c): string => $c->codeLisible())->implode(', ').($manquants->count() > 5 ? '…' : '');
            $this->prevenir($envoi, $manquants->count() > 1 ? $manquants->count().' colis manquants' : 'Un colis manquant',
                "Envoi {$envoi->numero()} : non scanné".($manquants->count() > 1 ? 's' : '')." à {$envoi->gareArrivee?->name} : {$codes}.", 'colis/manquants');
        }

        return $manquants;
    }

    /** Équipe colis de la gare de départ ; à défaut d'affectations, les comptes qui voient toute la compagnie. */
    private function prevenir(ColisEnvoi $envoi, string $titre, string $message, string $chemin): void
    {
        $equipe = User::where('compagnie_id', $envoi->compagnie_id)->get()
            ->filter(fn (User $u): bool => ! $u->estSuspendu() && $u->hasPermission('colis.envoi.view', $envoi));
        $surPlace = $equipe->filter(fn (User $u): bool => $u->estAffecteALaGare($envoi->gare_depart_id));

        Notification::send(
            $surPlace->isNotEmpty() ? $surPlace : $equipe->filter(fn (User $u): bool => $u->gareIds() === []),
            new ColisNotification($titre, $message, $chemin),
        );
    }

    private function verrouiller(ColisEnvoi $envoi, User $agent): ColisEnvoi
    {
        $envoi = ColisEnvoi::whereKey($envoi->id)->lockForUpdate()->firstOrFail();

        if ((int) $envoi->compagnie_id !== (int) $agent->compagnie_id) {
            throw new ColisException('Cet envoi n\'appartient pas à votre compagnie.');
        }

        return $envoi;
    }

    /** « Bobo-Dioulasso (gare de Colma) » : une ville peut avoir plusieurs gares. */
    private function lieu(?Gare $gare): string
    {
        return ($gare?->ville?->name ?? '').' ('.($gare?->name ?? '').')';
    }
}
