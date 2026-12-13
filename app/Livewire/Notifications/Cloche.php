<?php

namespace App\Livewire\Notifications;

use App\Support\BoiteNotifications;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Cloche de l'en-tête d'un panneau : les dernières notifications de cet espace, sans le quitter. */
class Cloche extends Component
{
    use OuvreNotification;

    /** compagnie ou admin */
    #[Locked]
    public string $espace;

    #[On('notifications-lues')]
    public function actualiser(): void {}

    public function render()
    {
        return view('livewire.notifications.cloche', [
            'nonLues' => BoiteNotifications::nonLues(Auth::user(), $this->espace),
            'dernieres' => BoiteNotifications::pour(Auth::user(), $this->espace)->limit(6)->get()->map(BoiteNotifications::lisible(...)),
        ]);
    }
}
