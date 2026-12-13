@php
    $conseils = [
        'ajouter' => ['Ajouter un car', 'bg-amber-100 text-amber-800'],
        'regrouper' => ['Regrouper', 'bg-violet-100 text-violet-800'],
        'suivre' => ['Rien à faire', 'bg-gray-100 text-gray-600'],
        'inconnu' => ['Pas assez d\'historique', 'bg-gray-100 text-gray-500'],
    ];
@endphp

<div>
    <div class="flex items-center gap-3 mb-6">
        <div class="w-11 h-11 rounded-xl bg-blue-50 flex items-center justify-center">
            <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
        </div>
        <div>
            <h1 class="text-xl font-semibold text-gray-800">Prévision de remplissage</h1>
            <p class="text-sm text-gray-500">Départs des 7 prochains jours</p>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
        @foreach(['tous' => 'Tous les départs', 'ajouter' => 'Car à ajouter', 'regrouper' => 'À regrouper'] as $cle => $libelle)
            <button type="button" wire:click="$set('filtre', '{{ $cle }}')" aria-pressed="{{ $filtre === $cle ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold border transition-colors {{ $filtre === $cle ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50' }}">
                {{ $libelle }}
                <span class="tabular-nums {{ $filtre === $cle ? 'text-blue-100' : 'text-gray-400' }}">{{ $compteurs[$cle] }}</span>
            </button>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Départ</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Trajet</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 w-64">Remplissage</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Prévu au départ</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Conseil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($departs as $d)
                        @php
                            $tauxVendu = $d['capacite'] ? min(100, 100 * $d['vendus'] / $d['capacite']) : 0;
                            $tauxPrevu = min(100, $d['taux']);
                        @endphp
                        <tr wire:key="depart-{{ $d['instance']->id }}" class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <a href="{{ route('panel.compagnie.instances.show', $d['instance']->id) }}" class="font-medium text-gray-800 hover:text-blue-600">
                                    {{ ucfirst($d['depart']->locale('fr')->translatedFormat('l j F')) }}
                                </a>
                                <div class="text-gray-500">{{ $d['depart']->format('H\hi') }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ $d['instance']->villeDepart()?->name ?? '—' }} → {{ $d['instance']->villeArrive()?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="relative h-2.5 rounded-full bg-gray-100 overflow-hidden" aria-hidden="true">
                                    <div class="absolute inset-y-0 left-0 bg-blue-200" style="width: {{ $tauxPrevu }}%"></div>
                                    <div class="absolute inset-y-0 left-0 bg-blue-600" style="width: {{ $tauxVendu }}%"></div>
                                </div>
                                <div class="mt-1.5 text-xs text-gray-500">
                                    {{ $d['vendus'] }} vendu{{ $d['vendus'] > 1 ? 's' : '' }} sur {{ $d['capacite'] }} places
                                </div>
                                @if($d['attente'])
                                    <div class="text-xs font-medium text-amber-700">{{ $d['attente'] }} place{{ $d['attente'] > 1 ? 's' : '' }} demandée{{ $d['attente'] > 1 ? 's' : '' }} en liste d'alerte</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($d['fiable'])
                                    <div class="font-semibold text-gray-800">{{ $d['prevision'] }} passagers @if($d['marge'])<span class="font-normal text-gray-500">± {{ $d['marge'] }}</span>@endif</div>
                                    <div class="text-xs text-gray-500">{{ $d['taux'] }} %, d'après {{ $d['base'] }} départs passés</div>
                                @else
                                    <span class="text-gray-400">Non estimé</span>
                                    <div class="text-xs text-gray-400">{{ $d['base'] }} départ{{ $d['base'] > 1 ? 's' : '' }} passé{{ $d['base'] > 1 ? 's' : '' }}, il en faut {{ \App\Services\Voyage\PrevisionRemplissageService::DEPARTS_MINIMUM }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap {{ $conseils[$d['conseil']][1] }}">{{ $conseils[$d['conseil']][0] }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">
                            {{ $filtre === 'tous' ? 'Aucun départ programmé sur les 7 prochains jours.' : 'Aucun départ concerné.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <p class="mt-4 text-xs text-gray-500 max-w-3xl">
        Barre foncée : billets vendus. Barre claire : remplissage prévu. La prévision ajoute aux billets vendus ce que les départs
        des {{ \App\Services\Voyage\PrevisionRemplissageService::SEMAINES_HISTORIQUE }} dernières semaines ont encore vendu à partir du même délai avant le départ.
        Elle ne tient pas compte des fêtes et événements.
    </p>
</div>
