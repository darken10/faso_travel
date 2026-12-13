@php
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
    $filtres = ['' => 'Tous'] + collect(\App\Enums\StatutColis::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all();
@endphp

<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </div>
            <div>
                <h1 class="text-xl font-semibold text-gray-800">Colis</h1>
                <p class="text-sm text-gray-500">Envois confiés à vos cars</p>
            </div>
        </div>
        <button wire:click="openCreate" class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg shadow-sm transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Enregistrer un colis
        </button>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($filtres as $cle => $libelle)
            <button type="button" wire:click="$set('statut', '{{ $cle }}')" aria-pressed="{{ $statut === $cle ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold border transition-colors {{ $statut === $cle ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50' }}">
                {{ $libelle }}
                <span class="tabular-nums {{ $statut === $cle ? 'text-blue-100' : 'text-gray-400' }}">{{ $cle === '' ? $compteurs->sum() : ($compteurs[$cle] ?? 0) }}</span>
            </button>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="px-4 py-3 border-b border-gray-100">
            <div class="relative">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input wire:model.live.debounce.300ms="search" type="text" aria-label="Rechercher un colis" placeholder="Code, nom ou téléphone, ou scannez l'étiquette" class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Colis</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Trajet</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Expéditeur</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Destinataire</th>
                        <th class="text-right px-4 py-3 font-semibold text-gray-600">Prix</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Étape</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($colis as $c)
                        <tr wire:key="colis-{{ $c->id }}" class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3">
                                <a href="{{ route('panel.compagnie.colis.show', $c) }}" class="font-semibold text-blue-600 hover:text-blue-800">{{ $c->codeLisible() }}</a>
                                <div class="text-xs text-gray-500">{{ $c->description }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $c->trajet() }}<div class="text-xs text-gray-500">{{ $c->created_at->format('d/m/Y H:i') }}</div></td>
                            <td class="px-4 py-3 text-gray-800">{{ $c->expediteur_nom }}<div class="text-xs text-gray-500 whitespace-nowrap">{{ $telephone($c->expediteur_telephone) }}</div></td>
                            <td class="px-4 py-3 text-gray-800">{{ $c->destinataire_nom }}<div class="text-xs text-gray-500 whitespace-nowrap">{{ $telephone($c->destinataire_telephone) }}</div></td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-800 tabular-nums whitespace-nowrap">{{ number_format($c->montant, 0, ',', ' ') }} F</td>
                            <td class="px-4 py-3 whitespace-nowrap"><x-panel.badge :color="$c->statut->couleur()" size="xs">{{ $c->statut->label() }}</x-panel.badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">
                            {{ $search !== '' || $statut !== '' ? 'Aucun colis ne correspond.' : 'Aucun colis pour le moment. Enregistrez le premier au guichet.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($colis->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">{{ $colis->links() }}</div>
        @endif
    </div>

    @if($showModal)
        <div class="fixed inset-0 z-50 flex items-start justify-center p-4 overflow-y-auto" x-data x-on:keydown.escape.window="$wire.set('showModal', false)">
            <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" wire:click="$set('showModal', false)"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-4" x-trap.noscroll="true" role="dialog" aria-modal="true" aria-label="Enregistrer un colis">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                    <h3 class="text-base font-semibold text-gray-800">Enregistrer un colis</h3>
                    <button type="button" aria-label="Fermer" wire:click="$set('showModal', false)" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <form wire:submit="save" class="px-6 py-5 space-y-5">
                    <div class="grid sm:grid-cols-2 gap-4">
                        @foreach(['gare_depart_id' => 'Gare de départ', 'gare_arrivee_id' => 'Gare d\'arrivée'] as $nom => $libelle)
                            <div>
                                <label for="{{ $nom }}" class="block text-sm font-medium text-gray-700 mb-1">{{ $libelle }}</label>
                                <select id="{{ $nom }}" wire:model="{{ $nom }}" class="{{ $champ }}">
                                    <option value="">Choisir une gare</option>
                                    @foreach($gares as $gare)
                                        <option value="{{ $gare->id }}">{{ $gare->ville?->name }}, {{ $gare->name }}</option>
                                    @endforeach
                                </select>
                                @error($nom) <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                        @foreach(['expediteur' => 'l\'expéditeur', 'destinataire' => 'du destinataire'] as $cle => $qui)
                            <div class="space-y-4">
                                <div>
                                    <label for="{{ $cle }}_nom" class="block text-sm font-medium text-gray-700 mb-1">Nom {{ $cle === 'expediteur' ? 'de ' : '' }}{{ $qui }}</label>
                                    <input id="{{ $cle }}_nom" wire:model="{{ $cle }}_nom" type="text" autocomplete="off" class="{{ $champ }}">
                                    @error($cle.'_nom') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="{{ $cle }}_telephone" class="block text-sm font-medium text-gray-700 mb-1">Son téléphone</label>
                                    <input id="{{ $cle }}_telephone" wire:model="{{ $cle }}_telephone" type="tel" autocomplete="off" placeholder="70 12 34 56" class="{{ $champ }}">
                                    @error($cle.'_telephone') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div>
                        <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Contenu</label>
                        <input id="description" wire:model="description" type="text" placeholder="Carton de vêtements" class="{{ $champ }}">
                        @error('description') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid sm:grid-cols-3 gap-4">
                        <div>
                            <label for="poids" class="block text-sm font-medium text-gray-700 mb-1">Poids en kg (facultatif)</label>
                            <input id="poids" wire:model="poids" type="number" step="0.1" min="0" class="{{ $champ }}">
                            @error('poids') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="valeur_declaree" class="block text-sm font-medium text-gray-700 mb-1">Valeur en F (facultatif)</label>
                            <input id="valeur_declaree" wire:model="valeur_declaree" type="number" min="0" class="{{ $champ }}">
                            @error('valeur_declaree') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="montant" class="block text-sm font-medium text-gray-700 mb-1">Prix de l'envoi en F</label>
                            <input id="montant" wire:model="montant" type="number" min="1" class="{{ $champ }}">
                            @error('montant') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <p class="text-xs text-gray-500">Le prix est encaissé en espèces et ajouté à votre caisse ouverte.</p>
                    <div class="flex gap-3">
                        <button type="button" wire:click="$set('showModal', false)" class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Fermer</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">Encaisser et enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
