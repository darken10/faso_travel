<?php

namespace App\Notifications\Ticket;

use App\Models\Ticket\Ticket;
use App\Notifications\Channels\ExpoChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Confirme un paiement sur le téléphone de l'acheteur : une seule notification
 * par paiement, quel que soit le nombre de billets. Les billets partent par courriel.
 */
class AchatConfirmeNotification extends Notification
{
    use Queueable;

    /** @param Collection<int, Ticket> $tickets */
    public function __construct(public Collection $tickets, public int $montant) {}

    public function via(object $notifiable): array
    {
        return ['database', ExpoChannel::class];
    }

    public function toExpo(object $notifiable): array
    {
        return ['title' => 'Paiement confirmé', 'body' => $this->message(), 'data' => $this->donnees()];
    }

    public function toArray(object $notifiable): array
    {
        return $this->donnees() + ['title' => 'Paiement confirmé', 'message' => $this->message()];
    }

    /** @return array<string, string|int> */
    private function donnees(): array
    {
        return [
            'type' => 'purchase_confirmed',
            'ticket_id' => (string) $this->tickets->first()->id,
            'tickets_count' => $this->tickets->count(),
        ];
    }

    private function message(): string
    {
        $instance = $this->tickets->first()->voyageInstance;
        $nombre = $this->tickets->count();
        $billets = $nombre > 1 ? "Vos {$nombre} tickets" : 'Votre ticket';
        $trajet = ($instance->villeDepart()?->name ?? '—').' → '.($instance->villeArrive()?->name ?? '—');
        $depart = $instance->getHeureDepart()->locale('fr')->translatedFormat('l j F à H\hi');
        $montant = number_format($this->montant, 0, ',', ' ');
        $prets = $nombre > 1 ? 'sont prêts' : 'est prêt';

        return "{$billets} {$trajet} du {$depart} {$prets}. Montant payé : {$montant} XOF.";
    }
}
