<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Entretien à prévoir ou incident en route, dans la cloche de l'espace compagnie. */
class ParcNotification extends Notification
{
    /** @param  string  $nature  `entretien` ou `incident` */
    public function __construct(
        private readonly string $nature,
        private readonly string $titre,
        private readonly string $message,
        private readonly string $chemin,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['type' => $this->nature, 'title' => $this->titre, 'message' => $this->message, 'chemin_compagnie' => $this->chemin];
    }
}
