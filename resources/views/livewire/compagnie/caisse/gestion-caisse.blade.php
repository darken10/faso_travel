<div>
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3000)"
             class="mb-4 bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg flex items-center gap-2 text-sm">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg text-sm">{{ session('error') }}</div>
    @endif

    <div class="mb-6 flex items-center justify-between">
        <h2 class="text-xl font-bold text-gray-800">Ma Caisse</h2>
        <a href="{{ route('panel.compagnie.caisses-historique') }}" class="text-sm text-blue-600 hover:underline flex items-center gap-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            Historique
        </a>
    </div>

    @if($caisse)
        {{-- Caisse ouverte --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                <p class="text-xs text-gray-500 mb-1">Fond initial</p>
                <p class="text-2xl font-bold text-gray-800">{{ number_format($stats['montant_ouverture'] ?? 0, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">F</span></p>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                <p class="text-xs text-gray-500 mb-1">Total ventes</p>
                <p class="text-2xl font-bold text-blue-600">{{ number_format($stats['total_ventes'] ?? 0, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">F</span></p>
                @foreach($stats['par_nature'] as $nature => $total)
                    <p class="text-xs text-gray-500 mt-1">dont {{ Str::lower($nature) }} : {{ number_format($total, 0, ',', ' ') }} F</p>
                @endforeach
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                <p class="text-xs text-gray-500 mb-1">Montant en caisse</p>
                <p class="text-2xl font-bold text-green-600">{{ number_format($stats['montant_courant'] ?? 0, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">F</span></p>
                @if($stats['total_sorties'])<p class="text-xs text-gray-500 mt-1">après {{ number_format($stats['total_sorties'], 0, ',', ' ') }} F de dédommagements versés</p>@endif
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
                <p class="text-xs text-gray-500 mb-1">Opérations</p>
                <dl class="text-sm text-gray-700 space-y-0.5">
                    @foreach(['Billets vendus' => $stats['nombre_tickets'], 'Colis déposés' => $stats['colis']['enregistre'] ?? 0, 'Colis remis' => $stats['colis']['retire'] ?? 0] as $libelle => $nombre)
                        <div class="flex justify-between gap-3"><dt>{{ $libelle }}</dt><dd class="font-semibold text-gray-900">{{ $nombre }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Info caisse --}}
            <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div>
                        <p class="font-semibold text-gray-800">Caisse ouverte</p>
                        <p class="text-xs text-gray-500">Depuis {{ $caisse->opened_at?->format('d/m/Y à H:i') }}</p>
                    </div>
                    <x-panel.badge color="green" size="xs" class="ml-auto">Active</x-panel.badge>
                </div>
                @if($caisse->note_ouverture)
                    <div class="bg-gray-50 rounded-lg p-3 text-sm text-gray-600">
                        <p class="text-xs text-gray-400 mb-1">Note d'ouverture</p>
                        {{ $caisse->note_ouverture }}
                    </div>
                @endif
                <div class="grid sm:grid-cols-2 gap-2">
                    @foreach([
                        ['guichet.ticket.sell', 'panel.compagnie.vente-ticket', 'Vendre un billet'],
                        ['colis.envoi.register', 'panel.compagnie.colis.enregistrer', 'Enregistrer un colis'],
                        ['colis.envoi.deliver', 'panel.compagnie.colis.retraits', 'Remettre un colis'],
                        ['embarquement.bagage.register', 'panel.compagnie.bagages.enregistrer', 'Enregistrer des bagages'],
                    ] as [$droit, $route, $libelle])
                        @if(auth()->user()->peutOuObserve($droit))<a href="{{ route($route) }}" class="px-3 py-2.5 text-center text-sm font-medium text-gray-800 border border-gray-200 rounded-lg hover:bg-gray-50">{{ $libelle }}</a>@endif
                    @endforeach
                </div>
                <a href="{{ route('panel.compagnie.caisse.detail', $caisse) }}" class="mt-4 block text-center text-sm text-blue-600 hover:underline">
                    Voir les opérations de cette session
                </a>
            </div>

            {{-- Fermeture form --}}
            <div class="bg-white rounded-xl border border-red-100 p-5 shadow-sm">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <svg class="w-4 h-4 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Fermer la caisse
                </h3>
                <form wire:submit="fermerCaisse" class="space-y-3"
                      x-data="{ attendu: {{ (int) ($stats['montant_courant'] ?? 0) }}, get ecart() { return Number($wire.montant_fermeture || 0) - this.attendu },
                                compter() { $wire.montant_fermeture = Object.entries($wire.billetage).reduce((t, [c, n]) => t + c * (Number(n) || 0), 0) } }">
                    <details class="rounded-lg border border-gray-200" @if($errors->has('billetage.*') || array_filter($billetage)) open @endif>
                        <summary class="px-3 py-2.5 text-sm font-medium text-gray-800 cursor-pointer">Compter par coupure (billetage)</summary>
                        <div class="grid grid-cols-2 gap-x-6 gap-y-2 px-3 pb-3">
                            @foreach(\App\Models\Finance\Caisse::COUPURES as $coupure)
                                <label class="flex items-center justify-between gap-2 text-sm text-gray-700"><span class="whitespace-nowrap">{{ number_format($coupure, 0, ',', ' ') }} F</span>
                                    <input type="number" min="0" inputmode="numeric" wire:model="billetage.{{ $coupure }}" x-on:input="$nextTick(() => compter())" class="w-20 px-2 py-1.5 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-400"></label>
                            @endforeach
                        </div>
                        <p class="px-3 pb-3 text-xs text-gray-600">Le total se remplit tout seul. Le billetage est imprimé sur le bordereau.</p>
                    </details>
                    @error('billetage.*') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Montant en caisse *</label>
                        <input wire:model="montant_fermeture" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-300" placeholder="Comptez l'argent en caisse...">
                        @error('montant_fermeture') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    {{-- L'écart s'explique dans les deux sens : il manque de l'argent, ou il y en a trop. --}}
                    <div x-show="! [null, ''].includes($wire.montant_fermeture) && ecart !== 0" x-cloak>
                        <label for="motif_ecart" class="block text-sm font-medium text-gray-700 mb-1">Motif de l'écart *</label>
                        <p class="text-xs text-gray-600 mb-1"><span x-text="ecart > 0 ? 'Il y a ' + ecart.toLocaleString('fr-FR') + ' F en trop.' : 'Il manque ' + (-ecart).toLocaleString('fr-FR') + ' F.'"></span> Votre explication sera imprimée sur le bordereau.</p>
                        <textarea id="motif_ecart" wire:model="motif_ecart" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-300 resize-none"></textarea>
                        @error('motif_ecart') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Note (facultatif)</label>
                        <textarea wire:model="note_fermeture" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-300 resize-none" placeholder="Ex: RAS, tout est en ordre..."></textarea>
                    </div>
                    <button type="submit" class="w-full px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-sm rounded-lg transition-colors">
                        Confirmer la fermeture
                    </button>
                </form>
            </div>
        </div>
    @else
        {{-- Aucune caisse ouverte --}}
        @if($aVerser && auth()->user()->peutOuObserve('caisse.bordereau.emit', $aVerser))
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                <span>La caisse fermée le {{ $aVerser->closed_at->format('d/m à H:i') }} n'a pas encore son bordereau de versement.</span>
                <a href="{{ route('panel.compagnie.caisse.detail', $aVerser) }}" class="px-4 py-2 font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Voir cette caisse</a>
            </div>
        @endif
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                <div class="flex items-center gap-3 mb-5">
                    <div class="w-10 h-10 bg-amber-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    </div>
                    <div>
                        <p class="font-semibold text-gray-800">Aucune caisse ouverte</p>
                        <p class="text-xs text-gray-500">Ouvrez votre caisse pour vendre, enregistrer ou remettre</p>
                    </div>
                </div>
                <form wire:submit="ouvrirCaisse" class="space-y-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Fond de caisse (F CFA) *</label>
                        <input wire:model="montant_ouverture" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" placeholder="0">
                        @error('montant_ouverture') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    @if($gares->count() > 1)
                        <div>
                            <label for="gare_id" class="block text-sm font-medium text-gray-700 mb-1">Gare où vous tenez la caisse *</label>
                            <x-form.choix-cherchable>
                                <select id="gare_id" wire:model="gare_id">
                                    <option value="">Choisir une gare</option>
                                    @foreach($gares as $g)<option value="{{ $g->id }}">{{ implode(', ', array_filter([$g->ville?->name, $g->name])) }}</option>@endforeach
                                </select>
                            </x-form.choix-cherchable>
                            @error('gare_id') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Note (facultatif)</label>
                        <textarea wire:model="note_ouverture" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none" placeholder="Ex: Fond de caisse du matin..."></textarea>
                    </div>
                    <button type="submit" class="w-full px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm rounded-lg transition-colors">
                        Ouvrir la caisse
                    </button>
                </form>
            </div>
            <div class="bg-gray-50 rounded-xl border border-dashed border-gray-300 p-6 flex flex-col items-center justify-center text-center gap-3">
                <svg class="w-12 h-12 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <p class="text-sm text-gray-400">Billets, colis et bagages passent par votre caisse. À la fermeture, le bordereau rend compte de toute la session.</p>
            </div>
        </div>
    @endif
</div>
