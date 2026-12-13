@php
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
        @if($peutEnregistrer)
            <a href="{{ route('panel.compagnie.colis.enregistrer') }}" class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg shadow-sm transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Enregistrer un colis
            </a>
        @endif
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
                                <div class="text-xs text-gray-500">{{ Str::limit($c->description, 60) }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $c->trajet() }}<div class="text-xs text-gray-500">{{ $c->gareArrivee?->name }}, {{ $c->created_at->format('d/m/Y H:i') }}</div></td>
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
</div>
