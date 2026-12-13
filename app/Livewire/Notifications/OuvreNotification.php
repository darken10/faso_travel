<?php

namespace App\Livewire\Notifications;

use App\Support\BoiteNotifications;
use Illuminate\Support\Facades\Auth;

/** Gestes communs à la cloche et à la page des notifications d'un panneau. */
trait OuvreNotification
{
    /** Marque la notification lue et ouvre sa page, toujours dans le panneau. */
    public function ouvrir(string $id): void
    {
        $notification = BoiteNotifications::pour(Auth::user(), $this->espace)->findOrFail($id);
        $notification->markAsRead();

        if ($adresse = BoiteNotifications::adresse($notification, $this->espace)) {
            $this->redirect($adresse);
        }
    }

    public function toutLire(): void
    {
        BoiteNotifications::toutLire(Auth::user(), $this->espace);
        $this->dispatch('notifications-lues');
    }
}
