<div>
    <x-colis.titre :titre="$arrivees ? 'Arrivées de colis' : 'Départs de colis'" :texte="$arrivees
        ? 'Les envois attendus dans votre gare. L\'agent scanne chaque colis au déchargement, puis termine le pointage : ce qui manque est signalé à la gare de départ.'
        : 'Une sortie par véhicule. L\'agent scanne avec son téléphone chaque colis qu\'il charge.'">
        @if($peutScanner && ! $arrivees)
            <button type="button" wire:click="ouvrirFormulaire" class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg shadow-sm">Préparer une sortie</button>
        @elseif($peutScanner)
            <form wire:submit="pointer" class="flex gap-2">
                <input wire:model="code" type="text" aria-label="Code du colis" placeholder="Colis non annoncé : son code" class="w-64 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <button type="submit" class="px-4 py-2 text-sm font-semibold text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 rounded-lg">Pointer</button>
            </form>
        @endif
    </x-colis.titre>

    @if($enAttente->isNotEmpty())
        <section class="mb-6 bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-800 mb-3">Colis à expédier, par gare d'arrivée</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($enAttente as $a)
                    <button type="button" @if($peutScanner) wire:click="ouvrirFormulaire({{ $a['gare']->id }})" @else disabled @endif class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 text-sm text-gray-700 enabled:hover:bg-gray-50">
                        {{ $a['gare']->ville?->name }}, {{ $a['gare']->name }} <span class="font-semibold tabular-nums text-blue-600">{{ $a['total'] }}</span>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200"><tr>
                    @foreach(['Envoi', $arrivees ? 'Vient de' : 'Va à', 'Véhicule'] as $t)<th class="text-left px-4 py-3 font-semibold text-gray-600">{{ $t }}</th>@endforeach
                    <th class="text-right px-4 py-3 font-semibold text-gray-600">Colis</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">État</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($envois as $e)
                        @php $autre = $arrivees ? $e->gareDepart : $e->gareArrivee; @endphp
                        <tr wire:key="envoi-{{ $e->id }}" class="hover:bg-gray-50">
                            <td class="px-4 py-3"><a href="{{ route('panel.compagnie.colis.envoi', $e) }}" class="font-semibold text-blue-600 hover:text-blue-800">{{ $e->numero() }}</a><div class="text-xs text-gray-500">{{ ($e->parti_at ?? $e->created_at)->format('d/m/Y H:i') }}</div></td>
                            <td class="px-4 py-3 text-gray-800">{{ $autre?->ville?->name }}<div class="text-xs text-gray-500">{{ $autre?->name }}</div></td>
                            <td class="px-4 py-3 text-gray-700">{{ $e->transport() }}</td>
                            <td class="px-4 py-3 text-right tabular-nums text-gray-800">{{ $arrivees ? $e->recus_count.' sur '.$e->lignes_count : $e->lignes_count }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <x-panel.badge :color="$e->statut->couleur()" size="xs">{{ $e->statut->label() }}</x-panel.badge>
                                @if($e->manquants_count)<x-panel.badge color="red" size="xs">{{ $e->manquants_count }} {{ $e->manquants_count > 1 ? 'manquants' : 'manquant' }}</x-panel.badge>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">{{ $arrivees ? 'Aucun envoi attendu pour le moment.' : 'Aucune sortie pour le moment. Préparez la première, ou lancez-la depuis l\'application agent.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($envois->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $envois->links() }}</div>@endif
    </div>

    @if($formulaire)
        @php $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400'; @endphp
        <div class="fixed inset-0 z-50 flex items-start justify-center p-4 overflow-y-auto" x-data x-on:keydown.escape.window="$wire.set('formulaire', false)">
            <div class="fixed inset-0 bg-gray-900/60" wire:click="$set('formulaire', false)"></div>
            <form wire:submit="creerSortie" class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg my-10 p-6 space-y-4" x-trap.noscroll="true" role="dialog" aria-modal="true" aria-label="Préparer une sortie">
                <h2 class="text-base font-semibold text-gray-800">Préparer une sortie</h2>
                <x-colis.choix-gare nom="gare_depart_id" libelle="Depuis" :villes="$departsPossibles->groupBy(fn ($g) => $g->ville?->name ?? 'Sans ville')" wire:model.live="gare_depart_id"/>
                <x-colis.choix-gare nom="gare_arrivee_id" libelle="Vers" :villes="$gares->groupBy(fn ($g) => $g->ville?->name ?? 'Sans ville')" wire:model.live="gare_arrivee_id"/>
                <div>
                    <label for="transport" class="block text-sm font-medium text-gray-700 mb-1">Véhicule</label>
                    <x-form.choix-cherchable>
                        <select id="transport" wire:model.live="transport" class="{{ $champ }}">
                            <option value="">Choisir</option>
                            @foreach($cars as $c)<option value="{{ $c->id }}">Car, {{ $c->getHeureDepart()->locale('fr')->translatedFormat('D j M à H\hi') }}{{ $c->care ? ', '.$c->care->immatrculation : '' }}</option>@endforeach
                            <option value="autre">Camion ou autre véhicule</option>
                        </select>
                    </x-form.choix-cherchable>
                    @error('transport') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                @if($transport === 'autre')<x-colis.champ nom="vehicule" libelle="Immatriculation ou nom du véhicule" placeholder="Camion 11 HH 4521" wire:model="vehicule"/>@endif
                <div class="flex gap-3">
                    <button type="button" wire:click="$set('formulaire', false)" class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Fermer</button>
                    <button type="submit" wire:loading.attr="disabled" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">Commencer</button>
                </div>
            </form>
        </div>
    @endif
</div>
