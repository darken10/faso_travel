<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Prévient la personne à qui un bordereau revient, dans la cloche de l'espace compagnie. */
class BordereauNotification extends Notification
{
    public function __construct(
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
        return ['type' => 'bordereau', 'title' => $this->titre, 'message' => $this->message, 'chemin_compagnie' => $this->chemin];
    }
}
