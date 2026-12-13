@php use App\Helper\Telephone; @endphp
<div>
    <x-colis.titre titre="Colis à retirer" texte="Prévenez les clients en une fois après le pointage, puis remettez chaque colis contre son code de retrait."/>

    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        <form wire:submit="chercher" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <label for="recherche" class="block text-sm font-semibold text-gray-800 mb-2">Un client est au guichet</label>
            <div class="flex gap-2">
                <input id="recherche" wire:model.live.debounce.400ms="search" type="text" autocomplete="off" autofocus placeholder="Code de retrait, numéro du colis ou nom" class="flex-1 min-w-0 px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <button type="submit" class="px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Ouvrir le colis</button>
            </div>
        </form>

        @if($peutPrevenir)
            <form wire:submit="prevenir" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <p class="text-sm font-semibold text-gray-800 mb-2">Annoncer l'arrivée par message</p>
                @if($messagerieActive)
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                        @foreach(['destinataires' => ['Destinataires', 'destinataire'], 'expediteurs' => ['Expéditeurs', 'expediteur']] as $cle => [$libelle, $role])
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="{{ $cle }}" class="rounded border-gray-300 text-blue-600"> {{ $libelle }} <span class="text-gray-500">({{ $aPrevenir[$role] }} à prévenir)</span></label>
                        @endforeach
                        <button type="submit" wire:loading.attr="disabled" wire:target="prevenir" @disabled($aPrevenir['destinataire'] + $aPrevenir['expediteur'] === 0) class="ml-auto px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">Envoyer à tous</button>
                    </div>
                @else
                    <p class="text-sm text-gray-600">Les SMS et WhatsApp ne sont pas actifs. Activez-les dans les paramètres de la compagnie ; la passerelle Nexora doit aussi être configurée.</p>
                @endif
            </form>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200"><tr>
                    @foreach(['Colis', 'Destinataire', 'Arrivé le', 'Messages', ''] as $t)<th class="text-left px-4 py-3 font-semibold text-gray-600">{{ $t }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($colis as $c)
                        @php $etats = $c->messages->where('evenement', 'arrivee'); $echec = $etats->contains('statut', 'echec'); $prevenu = fn ($role) => $etats->where('role', $role)->isNotEmpty(); @endphp
                        <tr wire:key="retrait-{{ $c->id }}" class="hover:bg-gray-50">
                            <td class="px-4 py-3"><a href="{{ route('panel.compagnie.colis.show', $c) }}" class="font-semibold text-blue-600 hover:text-blue-800">{{ $c->codeLisible() }}</a><div class="text-xs text-gray-500">{{ Str::limit($c->description, 50) }}</div></td>
                            <td class="px-4 py-3 text-gray-800">{{ $c->destinataire_nom }}<div class="text-xs text-gray-500 whitespace-nowrap">{{ Telephone::afficher($c->destinataire_telephone) }}</div></td>
                            <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $c->evenements->last(fn ($e) => $e->statut === \App\Enums\StatutColis::Arrive)?->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3">
                                <x-panel.badge size="xs" :color="$echec ? 'red' : ($prevenu('destinataire') ? 'green' : 'gray')">{{ $echec ? 'Échec d\'envoi' : match(true) { $prevenu('destinataire') && $prevenu('expediteur') => 'Les deux prévenus', $prevenu('destinataire') => 'Destinataire prévenu', $prevenu('expediteur') => 'Expéditeur prévenu', default => 'Pas encore prévenu' } }}</x-panel.badge>
                            </td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('panel.compagnie.colis.show', $c) }}" class="text-sm font-semibold text-blue-600 hover:text-blue-800">Remettre</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">{{ $search !== '' ? 'Aucun colis ne correspond. Pour un code de retrait, appuyez sur Entrée.' : 'Aucun colis à retirer dans votre gare.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($colis->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $colis->links() }}</div>@endif
    </div>
</div>
