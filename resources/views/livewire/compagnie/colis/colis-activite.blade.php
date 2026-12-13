@php
    $fcfa = fn (int $n): string => number_format($n, 0, ',', ' ').' F';
    $duree = fn (?int $m): string => \App\Services\Colis\ColisActiviteService::duree($m);
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
@endphp
<div>
    <x-colis.titre titre="Activité des colis" texte="Ce que rapportent les envois, gare par gare, et les colis qui demandent une action."/>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6">
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
            <div><label for="du" class="block text-sm font-medium text-gray-700 mb-1">Du</label><input id="du" type="date" wire:model.live="du" class="{{ $champ }}"></div>
            <div><label for="au" class="block text-sm font-medium text-gray-700 mb-1">Au</label><input id="au" type="date" wire:model.live="au" class="{{ $champ }}"></div>
            <div class="sm:col-span-2">
                <label for="gare" class="block text-sm font-medium text-gray-700 mb-1">Gare</label>
                <x-form.choix-cherchable>
                    <select id="gare" wire:model.live="gare" class="{{ $champ }}">
                        <option value="">Toutes les gares</option>
                        @foreach($villes as $ville => $gares)<optgroup label="{{ $ville }}">@foreach($gares as $g)<option value="{{ $g->id }}">{{ $ville }}, {{ $g->name }}</option>@endforeach</optgroup>@endforeach
                    </select>
                </x-form.choix-cherchable>
            </div>
        </div>
        <div class="flex flex-wrap gap-2 mt-4">
            @foreach(['semaine' => '7 derniers jours', 'mois' => 'Ce mois', 'mois_dernier' => 'Le mois dernier', 'annee' => 'Cette année'] as $cle => $libelle)
                <button type="button" wire:click="raccourci('{{ $cle }}')" class="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 rounded-lg">{{ $libelle }}</button>
            @endforeach
        </div>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        @foreach([
            ['Colis déposés', number_format($a['deposes'], 0, ',', ' '), $a['deposes'] ? 'environ '.$fcfa(intdiv($a['recettes'], $a['deposes'])).' par colis' : null],
            ['Encaissé', $fcfa($a['recettes'] + $a['garde']), $a['garde'] ? 'dont '.$fcfa($a['garde']).' de garde' : null],
            ['Délai avant retrait', $duree($a['delai_retrait']), $a['retires'].' colis remis, '.($a['delai_trajet'] === null ? 'trajet inconnu' : $duree($a['delai_trajet']).' du dépôt à l\'arrivée')],
            ['Colis perdus', (string) $a['perdus'], $a['dedommagements'] ? $fcfa($a['dedommagements']).' de dédommagements' : null],
        ] as [$titre, $valeur, $detail])
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <p class="text-sm text-gray-600">{{ $titre }}</p>
                <p class="text-2xl font-semibold text-gray-900 tabular-nums mt-1">{{ $valeur }}</p>
                @if($detail)<p class="text-xs text-gray-500 mt-1">{{ $detail }}</p>@endif
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6">
        <h2 class="text-sm font-semibold text-gray-800 mb-3">En ce moment</h2>
        <div class="flex flex-wrap gap-x-8 gap-y-3 text-sm">
            <a href="{{ route('panel.compagnie.colis.retraits') }}" class="text-gray-800 hover:text-blue-700"><span class="font-semibold tabular-nums">{{ $a['a_retirer'] }}</span> à retirer</a>
            <a href="{{ route('panel.compagnie.colis.retraits') }}" class="{{ $a['attente_longue'] ? 'text-amber-700' : 'text-gray-800' }} hover:text-blue-700"><span class="font-semibold tabular-nums">{{ $a['attente_longue'] }}</span> depuis plus de 7 jours</a>
            <a href="{{ route('panel.compagnie.colis.manquants') }}" class="{{ $a['manquants'] ? 'text-red-600' : 'text-gray-800' }} hover:text-blue-700"><span class="font-semibold tabular-nums">{{ $a['manquants'] }}</span> manquant{{ $a['manquants'] > 1 ? 's' : '' }}</a>
        </div>
    </div>

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        @foreach([['Par gare de dépôt', $a['par_gare']], ['Par destination', $a['par_destination']]] as [$titre, $lignes])
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <h2 class="text-sm font-semibold text-gray-800 px-5 py-4 border-b border-gray-100">{{ $titre }}</h2>
                <ul class="divide-y divide-gray-100 max-h-[28rem] overflow-y-auto">
                    @forelse($lignes as $l)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex items-baseline justify-between gap-4">
                                <span class="text-gray-800">{{ $l['ville'] }}<span class="text-gray-500">, {{ $l['gare'] }}</span></span>
                                <span class="font-semibold text-gray-900 tabular-nums whitespace-nowrap">{{ $fcfa($l['montant']) }}</span>
                            </div>
                            <div class="flex items-center gap-3 mt-2">
                                <span class="flex-1 h-1.5 bg-gray-100 rounded-full overflow-hidden"><span class="block h-full bg-blue-600 rounded-full" style="width: {{ $l['part'] }}%"></span></span>
                                <span class="text-xs text-gray-500 tabular-nums whitespace-nowrap">{{ $l['nombre'] }} colis</span>
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-gray-500">Aucun colis déposé sur cette période.</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
</div>
