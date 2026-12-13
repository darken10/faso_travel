<?php

namespace App\Services\Parc;

use App\Enums\StatutCare;
use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Enums\TypeIncident;
use App\Enums\TypeNotification;
use App\Exceptions\ParcException;
use App\Models\Parc\IncidentVoyage;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\ParcNotification;
use App\Notifications\Ticket\TicketNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Ce qui arrive en route : le chauffeur le signale, la gare et les voyageurs l'apprennent aussitôt. */
class IncidentService
{
    public function __construct(private readonly EntretienService $entretien) {}

    /**
     * @param  array{retard_minutes?: ?int, lieu?: ?string, description?: ?string}  $donnees
     */
    public function signaler(User $auteur, VoyageInstance $depart, TypeIncident $type, array $donnees = []): IncidentVoyage
    {
        if ((int) $depart->chauffer?->user_id !== (int) $auteur->id) {
            throw new ParcException('Ce départ n\'est pas le vôtre.');
        }
        if (in_array($depart->statut, [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF], true)) {
            throw new ParcException('Ce départ a été annulé.');
        }
        if (! $this->signalable($depart)) {
            throw new ParcException('Un incident se signale la veille, le jour du départ ou le lendemain.');
        }
        $minutes = $donnees['retard_minutes'] ?? null;
        if ($type === TypeIncident::Retard && ! $minutes) {
            throw new ParcException('Indiquez la durée du retard.');
        }

        $incident = DB::transaction(function () use ($auteur, $depart, $type, $donnees, $minutes): IncidentVoyage {
            // Verrou : deux appuis sur le bouton ne doivent pas prévenir deux fois tout le car.
            VoyageInstance::whereKey($depart->id)->lockForUpdate()->first();
            if (IncidentVoyage::where('voyage_instance_id', $depart->id)->ouverts()->where('type', $type)->where('retard_minutes', $minutes)->exists()) {
                throw new ParcException('C\'est déjà signalé. La gare est prévenue.');
            }

            $incident = IncidentVoyage::create([
                'compagnie_id' => $depart->voyage->compagnie_id, 'voyage_instance_id' => $depart->id, 'care_id' => $depart->care_id,
                'user_id' => $auteur->id, 'type' => $type, 'retard_minutes' => $minutes,
                'lieu' => $donnees['lieu'] ?? null, 'description' => $donnees['description'] ?? null,
            ]);
            $depart->update(['statut' => StatutVoyageInstance::RETARDE, 'retard_minutes' => $minutes ?? $depart->retard_minutes]);
            if ($type->immobiliseLeCar()) {
                $depart->care?->update(['statut' => StatutCare::EnPanne]);
            }

            return $incident;
        });

        $this->prevenirLaGare($incident);
        if ($type->previentLesVoyageurs()) {
            $this->prevenirVoyageurs($incident, $this->messageVoyageurs($incident));
        }

        return $incident;
    }

    public function signalable(VoyageInstance $depart): bool
    {
        return $depart->date->between(today()->subDay(), today()->addDay()->endOfDay());
    }

    /** L'envoi part après la réponse : le chauffeur n'attend pas cinquante e-mails sur un réseau faible. */
    public function prevenirVoyageurs(IncidentVoyage $incident, string $message): void
    {
        $incident->update(['voyageurs_prevenus_at' => now()]);
        PrevenirVoyageurs::dispatchAfterResponse($incident->id, $message);
    }

    /** @return int nombre de voyageurs prévenus */
    public function envoyerAuxVoyageurs(IncidentVoyage $incident, string $message): int
    {
        // Une seule alerte à qui a acheté quatre places.
        $billets = $this->billets($incident->voyageInstance)->with('user')->get()->whereNotNull('user')->unique('user_id');
        $titre = $incident->type === TypeIncident::Retard ? 'Votre car a du retard' : 'Information sur votre voyage';

        return $billets->filter(function (Ticket $billet) use ($titre, $message): bool {
            try {
                $billet->user->notify(new TicketNotification($billet, TypeNotification::VOYAGE_RETARDE, $titre, $message));

                return true;
            } catch (Throwable $e) {
                report($e);

                return false;
            }
        })->count();
    }

    public function messageVoyageurs(IncidentVoyage $incident): string
    {
        $depart = $incident->voyageInstance;
        $voyage = $this->trajet($depart).' du '.$depart->date->format('d/m').' à '.$depart->heure->format('H:i');
        $retard = $incident->retard_minutes ? IncidentVoyage::duree($incident->retard_minutes) : null;

        return match ($incident->type) {
            TypeIncident::Retard => "Le voyage {$voyage} a environ {$retard} de retard.",
            TypeIncident::Panne => "Le car du voyage {$voyage} est en panne. La compagnie s'en occupe et vous tiendra informé."
                .($retard ? " Retard estimé : {$retard}." : ''),
            TypeIncident::Accident => '',
        };
    }

    public function resoudre(IncidentVoyage $incident, User $agent, string $resolution, bool $remettreEnService = false): void
    {
        if ($incident->resolu_at) {
            throw new ParcException('Cet incident est déjà clos.');
        }

        DB::transaction(function () use ($incident, $agent, $resolution, $remettreEnService): void {
            $incident->update(['resolu_at' => now(), 'resolu_par' => $agent->id, 'resolution' => trim($resolution) ?: null]);
            if ($remettreEnService && $incident->care) {
                $this->entretien->remettreEnService($incident->care);
            }
        });
    }

    /** Passagers attendus à bord. */
    public function billets(VoyageInstance $depart): Builder
    {
        return Ticket::where('voyage_instance_id', $depart->id)->whereIn('statut', [StatutTicket::Payer, StatutTicket::Valider]);
    }

    public function trajet(VoyageInstance $depart): string
    {
        return ($depart->villeDepart()?->name ?? '?').' - '.($depart->villeArrive()?->name ?? '?');
    }

    private function prevenirLaGare(IncidentVoyage $incident): void
    {
        $depart = $incident->voyageInstance;
        $equipe = User::where('compagnie_id', $incident->compagnie_id)->whereKeyNot($incident->user_id)->get()
            ->filter(fn (User $u): bool => ! $u->estSuspendu() && $u->hasPermission('voyage.incident.view', $depart));

        $aReaffecter = $incident->type->immobiliseLeCar() && $incident->care_id
            ? VoyageInstance::where('care_id', $incident->care_id)->whereDate('date', '>', today())->where('statut', '!=', StatutVoyageInstance::ANNULE)->count() : 0;

        Notification::send($equipe, new ParcNotification('incident', $incident->titre().' : '.$this->trajet($depart), implode(' ', array_filter([
            ($incident->care?->immatrculation ?? 'Car non affecté').', '.($depart->chauffer?->fullName() ?? 'chauffeur inconnu').($depart->chauffer?->telephone ? ' ('.$depart->chauffer->telephone.')' : '').'.',
            $incident->lieu ? 'Lieu : '.$incident->lieu.'.' : null,
            $incident->description,
            $aReaffecter ? "Ce car a encore {$aReaffecter} départ".($aReaffecter > 1 ? 's' : '').' programmé'.($aReaffecter > 1 ? 's' : '').'.' : null,
        ])), 'incidents'));
    }
}
