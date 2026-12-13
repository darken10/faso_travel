<?php

namespace App\Livewire\Notifications;

use App\Support\BoiteNotifications;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Page des notifications d'un panneau. La même sert la compagnie et l'administration, chacune avec les siennes. */
class NotificationsPanneau extends Component
{
    use OuvreNotification;
    use WithPagination;

    #[Locked]
    public string $espace;

    /** vide pour toutes, `non-lues` sinon */
    #[Url]
    public string $filtre = '';

    public function mount(): void
    {
        $this->espace = request()->routeIs('panel.admin.*') ? 'admin' : 'compagnie';
    }

    #[On('notifications-lues')]
    public function actualiser(): void {}

    public function filtrer(string $filtre): void
    {
        $this->filtre = $filtre === 'non-lues' ? $filtre : '';
        $this->resetPage();
    }

    public function render()
    {
        $page = BoiteNotifications::pour(Auth::user(), $this->espace)
            ->when($this->filtre === 'non-lues', fn ($q) => $q->whereNull('read_at'))
            ->paginate(20);

        return view('livewire.notifications.notifications-panneau', [
            'page' => $page,
            'parJour' => $page->getCollection()->map(BoiteNotifications::lisible(...))->groupBy(fn (array $n): string => match (true) {
                $n['date']->isToday() => 'Aujourd\'hui',
                $n['date']->isYesterday() => 'Hier',
                default => ucfirst($n['date']->translatedFormat('l j F Y')),
            }),
            'nonLues' => BoiteNotifications::nonLues(Auth::user(), $this->espace),
        ])->layout('layouts.'.$this->espace.'-panel');
    }
}
