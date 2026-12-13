<?php

namespace App\Notifications\Voyage;

use App\Enums\TypeAlerteVoyage;
use App\Models\Voyage\AlerteVoyage;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\Channels\ExpoChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Pas de courriel : une place libérée se reprend en quelques minutes. */
class AlerteVoyageNotification extends Notification
{
    use Queueable;

    public function __construct(
        public AlerteVoyage $alerte,
        public VoyageInstance $instance,
        public int $placesRestantes,
    ) {}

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
        return ['type' => 'trip_alert', 'trip_id' => (string) $this->instance->id];
    }

    private function titre(): string
    {
        return $this->alerte->type === TypeAlerteVoyage::Place ? 'Une place s\'est libérée' : 'Un départ est disponible';
    }

    private function message(): string
    {
        $trajet = ($this->instance->villeDepart()?->name ?? '—').' → '.($this->instance->villeArrive()?->name ?? '—');
        $depart = $this->instance->getHeureDepart()->locale('fr')->translatedFormat('l j F à H\hi');
        $places = $this->placesRestantes > 1 ? "{$this->placesRestantes} places disponibles" : '1 place disponible';

        return "{$trajet}, {$depart} : {$places}. Rien n'est réservé pour vous : faites vite.";
    }
}
