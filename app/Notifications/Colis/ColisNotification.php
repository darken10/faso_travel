<?php

namespace App\Notifications\Colis;

use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Notifications\Channels\ExpoChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Le code de retrait n'y figure jamais : une notification se lit écran verrouillé. */
class ColisNotification extends Notification
{
    use Queueable;

    public function __construct(public Colis $colis, public StatutColis $etape, public bool $destinataire) {}

    public function via(object $notifiable): array
    {
        return ['database', ExpoChannel::class];
    }

    public function toExpo(object $notifiable): array
    {
        return ['title' => $this->titre(), 'body' => $this->message(), 'data' => $this->donnees()];
    }

    public function toArray(object $notifiable): array
    {
        return $this->donnees() + ['title' => $this->titre(), 'message' => $this->message()];
    }

    /** @return array<string, string> */
    private function donnees(): array
    {
        return ['type' => 'parcel', 'parcel_code' => $this->colis->code];
    }

    private function titre(): string
    {
        return match ($this->etape) {
            StatutColis::Enregistre => $this->destinataire ? 'Un colis vous est envoyé' : 'Colis enregistré',
            StatutColis::Embarque => 'Votre colis est en route',
            StatutColis::Arrive => 'Votre colis est arrivé',
            StatutColis::Retire => 'Colis remis',
            StatutColis::Annule => 'Envoi annulé',
        };
    }

    private function message(): string
    {
        $c = $this->colis;

        return match ($this->etape) {
            StatutColis::Enregistre => $this->destinataire
                ? "{$c->expediteur_nom} vous envoie un colis, {$c->trajet()}. Suivez-le avec le code {$c->codeLisible()}."
                : "Votre colis pour {$c->destinataire_nom}, {$c->trajet()}, est enregistré sous le code {$c->codeLisible()}.",
            StatutColis::Embarque => "Le colis {$c->codeLisible()} est parti, {$c->trajet()}.",
            StatutColis::Arrive => $this->destinataire
                ? "Le colis {$c->codeLisible()} vous attend à {$c->gareArrivee?->name}. Munissez-vous du code de retrait."
                : "Le colis {$c->codeLisible()} est arrivé à {$c->gareArrivee?->name}. {$c->destinataire_nom} peut le retirer.",
            StatutColis::Retire => "Le colis {$c->codeLisible()} a été remis à {$c->retire_par}.",
            StatutColis::Annule => "L'envoi du colis {$c->codeLisible()}, {$c->trajet()}, est annulé.",
        };
    }
}
