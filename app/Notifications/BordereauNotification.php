<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/** Prévient la personne à qui un bordereau revient, dans la cloche de l'espace compagnie. */
class BordereauNotification extends Notification
{
    public function __construct(
        private readonly string $titre,
        private readonly string $message,
        private readonly string $chemin,
    ) {}

    /** Prévient tous ceux qui peuvent traiter l'étape suivante, sauf l'auteur du geste. */
    public static function prevenir(int $compagnieId, string $permission, User $auteur, self $notification): void
    {
        NotificationFacade::send(
            User::where('compagnie_id', $compagnieId)->whereKeyNot($auteur->id)->get()
                ->filter(fn (User $u): bool => ! $u->estSuspendu() && $u->hasPermission($permission)),
            $notification,
        );
    }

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
