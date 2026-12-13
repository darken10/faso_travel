<?php

namespace App\Http\Controllers\Divers;

use App\Http\Controllers\Controller;
use App\Models\Ticket\Ticket;
use App\Support\BoiteNotifications;
use App\Support\Espaces;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;

class NotificationsController extends Controller
{
    function allNotifications(): View|Factory|Application
    {
        return view('divers.notifications-liste',[
            'notifications' => BoiteNotifications::pour(\Auth::user(), 'client')->limit(200)->get(),
        ]);
    }

    function markAllAsRead(): RedirectResponse
    {
        BoiteNotifications::toutLire(\Auth::user(), 'client');

        return back()->with('success', 'Toutes vos notifications ont été marquées comme lues.');
    }

     function showNotification($notificationId): RedirectResponse
    {
        $notification = \Auth::user()->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        // Lien d'un ancien courriel ou d'un onglet resté ouvert : le travail se lit dans le panneau.
        if (isset($notification->data['chemin_compagnie'])) {
            return redirect(Espaces::url('compagnie', $notification->data['chemin_compagnie']));
        }

        $ticket = Ticket::find(BoiteNotifications::ticketId($notification));

        return $ticket ? to_route('ticket.show-ticket', $ticket) : to_route('user.notifications');
    }
}
