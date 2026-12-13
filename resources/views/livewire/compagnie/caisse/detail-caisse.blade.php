<div>
    <div class="flex items-center gap-3 mb-6">
        <a href="{{ route('panel.compagnie.caisse') }}" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div>
            <h1 class="text-xl font-semibold text-gray-800">Détail de la caisse</h1>
            <p class="text-sm text-gray-500">
                {{ $caisse->user?->name }}, {{ $caisse->nomGare() }}. Ouverte le {{ $caisse->opened_at?->format('d/m/Y à H:i') }}{{ $caisse->closed_at ? ', fermée le '.$caisse->closed_at->format('d/m/Y à H:i') : '' }}
            </p>
        </div>
        @php $isOpen = $caisse->isOuverte(); @endphp
        <div class="ml-auto flex items-center gap-2">
            @if(! $isOpen && ! $caisse->bordereauVersement && auth()->user()->peutOuObserve('caisse.bordereau.emit', $caisse))
                <button wire:click="emettreBordereau" wire:confirm="Émettre le bordereau de versement de cette caisse ?" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    Émettre le bordereau
                </button>
            @elseif($caisse->bordereauVersement)
                <a href="{{ route('panel.compagnie.bordereaux-versement.show', $caisse->bordereauVersement) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium border border-blue-200 text-blue-700 rounded-lg hover:bg-blue-50">
                    {{ $caisse->bordereauVersement->numero }}
                </a>
            @endif
            @if(auth()->user()->peutOuObserve('caisse.historique.export'))
                <x-edition.actions type="caisse" :parametres="['id' => $caisse->id]" />
            @endif
            <x-panel.badge :color="$isOpen ? 'green' : 'gray'" size="xs">{{ $isOpen ? 'Ouverte' : 'Fermée' }}</x-panel.badge>
        </div>
    </div>

    @php $peutEmettre = ! $isOpen && ! $caisse->bordereauVersement && auth()->user()->peutOuObserve('caisse.bordereau.emit', $caisse); @endphp
    @if($peutEmettre && ! $demanderMotif)
        <div class="mb-6 rounded-xl border border-blue-200 bg-blue-50 px-5 py-4 text-sm text-blue-900">
            <p class="font-semibold">{{ session('caisse-fermee') ? 'Caisse fermée.' : 'Cette caisse n\'est pas encore versée.' }} Il reste à remettre {{ \App\Support\Montant::fcfa($caisse->montant_fermeture) }}.</p>
            <p>Émettez le bordereau, imprimez-le et présentez-le avec les espèces. Vérifiez d'abord les opérations ci-dessous.</p>
        </div>
    @endif

    @if($demanderMotif)
        <form wire:submit="emettreBordereau" class="mb-6 bg-amber-50 border border-amber-200 rounded-xl p-5 space-y-3">
            <label for="motifEcart" class="block text-sm font-semibold text-amber-900">Écart de {{ \App\Support\Montant::ecart($caisse->ecart()) }} : pourquoi ?</label>
            <textarea id="motifEcart" wire:model="motifEcart" rows="2" maxlength="1000" autofocus class="w-full px-3 py-2 border border-amber-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400"></textarea>
            @error('motifEcart') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
            <div class="flex items-center gap-3">
                <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Émettre le bordereau</button>
                <span class="text-xs text-amber-900">Ce motif sera imprimé sur le bordereau.</span>
            </div>
        </form>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 mb-1">Fond initial</p>
            <p class="text-xl font-bold text-gray-800">{{ number_format($caisse->montant_ouverture, 0, ',', ' ') }} F</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 mb-1">Total ventes</p>
            <p class="text-xl font-bold text-blue-600">{{ number_format($caisse->totalVentes(), 0, ',', ' ') }} F</p>
            @foreach($caisse->totauxParNature() as $nature => $total)
                <p class="text-xs text-gray-500 mt-1">dont {{ Str::lower($nature) }} : {{ number_format($total, 0, ',', ' ') }} F</p>
            @endforeach
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <p class="text-xs text-gray-500 mb-1">Montant attendu</p>
            <p class="text-xl font-bold text-green-600">{{ number_format($caisse->calculerMontantAttendu(), 0, ',', ' ') }} F</p>
            @if($totalSorties = $caisse->totalSorties())<p class="text-xs text-gray-500 mt-1">après {{ number_format($totalSorties, 0, ',', ' ') }} F de dédommagements versés</p>@endif
        </div>
        @if(!$isOpen)
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                <p class="text-xs text-gray-500 mb-1">Écart fermeture</p>
                @php $ecart = $caisse->ecart(); @endphp
                <p class="text-xl font-bold {{ $ecart >= 0 ? 'text-green-600' : 'text-red-600' }}">
                    {{ $ecart >= 0 ? '+' : '' }}{{ number_format($ecart ?? 0, 0, ',', ' ') }} F
                </p>
                @if($caisse->motif_ecart)<p class="text-xs text-gray-600 mt-1">{{ $caisse->motif_ecart }}</p>@endif
            </div>
        @else
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                <p class="text-xs text-gray-500 mb-1">Nb. tickets</p>
                <p class="text-xl font-bold text-gray-800">{{ $caisse->nombreTickets() }}</p>
            </div>
        @endif
    </div>

    @include('livewire.compagnie.caisse.detail-colis')

    {{-- Billets --}}
    @if($tickets->total() > 0 || $activite['operations']->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="px-4 py-3 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-700">Tickets de cette session</h3>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">N° Ticket</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Client</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Voyage</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Siège</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Statut</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Créé le</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($tickets as $ticket)
                    @php
                        $sc = match($ticket->statut) {
                            \App\Enums\StatutTicket::Valider => 'green',
                            \App\Enums\StatutTicket::Payer => 'blue',
                            \App\Enums\StatutTicket::EnAttente, \App\Enums\StatutTicket::Pause => 'amber',
                            default => 'red',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-gray-700">{{ $ticket->numero_ticket }}</td>
                        <td class="px-4 py-3 text-gray-800">
                            {{ $ticket->autre_personne?->name ?? $ticket->user?->name ?? '—' }}
                        </td>
                        <td class="px-4 py-3 text-gray-500 text-xs">
                            {{ $ticket->voyageInstance?->voyage?->trajet?->depart?->name }} → {{ $ticket->voyageInstance?->voyage?->trajet?->arriver?->name }}
                        </td>
                        <td class="px-4 py-3 font-mono text-gray-600">{{ $ticket->numero_chaise ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <x-panel.badge :color="$sc" size="xs">{{ $ticket->statut?->value }}</x-panel.badge>
                        </td>
                        <td class="px-4 py-3 text-gray-400 text-xs">{{ $ticket->created_at?->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Aucun ticket pour cette session</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($tickets->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">{{ $tickets->links() }}</div>
        @endif
    </div>
    @endif
</div>
