@php
    $fcfa = fn (int $n): string => ($n < 0 ? '−' : '').number_format(abs($n), 0, ',', ' ').' F';
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
    $t = $r['total']; $liste = $r[$vue];
@endphp
<div>
    <x-colis.titre titre="Rentabilité" texte="Billets, colis et bagages, moins le carburant, les péages et les réparations. Tout est compté à la date du départ."/>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6 flex flex-wrap items-end gap-4">
        <div><label for="du" class="block text-sm font-medium text-gray-700 mb-1">Du</label><input id="du" type="date" wire:model.live="du" class="{{ $champ }}"></div>
        <div><label for="au" class="block text-sm font-medium text-gray-700 mb-1">Au</label><input id="au" type="date" wire:model.live="au" class="{{ $champ }}"></div>
        <div class="flex flex-wrap gap-2">
            @foreach(['mois' => 'Ce mois', 'mois_dernier' => 'Le mois dernier', 'trimestre' => '3 derniers mois', 'annee' => 'Cette année'] as $cle => $libelle)
                <button type="button" wire:click="raccourci('{{ $cle }}')" class="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 rounded-lg">{{ $libelle }}</button>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6 grid sm:grid-cols-3 gap-6">
        <div><p class="text-sm text-gray-600">Recettes</p><p class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $fcfa($t['recettes']) }}</p>
            <p class="text-xs text-gray-600 mt-1">Billets {{ $fcfa($t['billets']) }}, colis {{ $fcfa($t['colis']) }}, bagages {{ $fcfa($t['bagages']) }}</p></div>
        <div><p class="text-sm text-gray-600">Frais des cars</p><p class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $fcfa($t['frais']) }}</p>
            <p class="text-xs text-gray-600 mt-1">Carburant {{ $fcfa($t['carburant']) }}, péages {{ $fcfa($t['peage']) }}, entretien {{ $fcfa($t['entretien']) }}{{ $t['autre'] ? ', autres '.$fcfa($t['autre']) : '' }}</p></div>
        <div><p class="text-sm text-gray-600">Reste</p><p class="text-2xl font-semibold tabular-nums {{ $t['resultat'] < 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $fcfa($t['resultat']) }}</p>
            <p class="text-xs text-gray-600 mt-1">{{ $t['departs'] }} départ{{ $t['departs'] > 1 ? 's' : '' }}{{ $t['remplissage'] !== null ? ', cars remplis à '.$t['remplissage'].' %' : '' }}</p></div>
    </div>

    <section class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden mb-6">
        <div class="px-5 py-4 border-b border-gray-100"><div class="inline-flex rounded-lg border border-gray-200 p-1 text-sm font-medium">
            @foreach(['lignes' => 'Par ligne', 'cars' => 'Par car'] as $cle => $nom)
                <button type="button" wire:click="$set('vue', '{{ $cle }}')" aria-pressed="{{ $vue === $cle ? 'true' : 'false' }}" class="px-4 py-1.5 rounded-md {{ $vue === $cle ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-50' }}">{{ $nom }}</button>
            @endforeach
        </div></div>
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200 text-gray-600"><tr>
                <th class="text-left px-5 py-3 font-semibold">{{ $vue === 'cars' ? 'Car' : 'Ligne, aller et retour' }}</th>
                @foreach(['Départs', 'Remplissage', 'Recettes', 'Carburant', 'Péages', 'Entretien', 'Autres', 'Reste', 'Par départ'] as $h)<th class="text-right px-3 py-3 font-semibold whitespace-nowrap">{{ $h }}</th>@endforeach
            </tr></thead>
            <tbody class="divide-y divide-gray-100 text-gray-700">
                @forelse($liste as $l)
                    <tr class="tabular-nums">
                        <td class="px-5 py-3 font-medium text-gray-900 whitespace-nowrap">
                            @if($l['id'] ?? null)<a href="{{ route('panel.compagnie.cares.show', ['careId' => $l['id']]) }}" class="hover:text-blue-700">{{ $l['nom'] }}</a>@else{{ $l['nom'] }}@endif
                        </td>
                        <td class="px-3 py-3 text-right">{{ $l['departs'] }}</td>
                        <td class="px-3 py-3 text-right">{{ $l['remplissage'] === null ? '–' : $l['remplissage'].' %' }}</td>
                        @foreach(['recettes', 'carburant', 'peage', 'entretien', 'autre'] as $c)<td class="px-3 py-3 text-right whitespace-nowrap">{{ $l[$c] ? $fcfa($l[$c]) : '–' }}</td>@endforeach
                        <td class="px-3 py-3 text-right whitespace-nowrap font-semibold {{ $l['resultat'] < 0 ? 'text-red-600' : 'text-gray-900' }}">{{ $fcfa($l['resultat']) }}</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap">{{ $l['departs'] ? $fcfa((int) round($l['resultat'] / $l['departs'])) : '–' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-5 py-12 text-center text-gray-600">Aucun départ ni frais de car sur cette période.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="text-sm text-gray-600 max-w-3xl space-y-2">
        <h2 class="font-semibold text-gray-800">Comment lire ces chiffres</h2>
        <p>Un plein, un péage ou une réparation est réparti entre les lignes que le car a faites sur la période, {{ $r['distances_manquantes'] ? 'à parts égales quand la distance d\'un trajet manque. Renseignez les distances dans Trajets pour un partage plus juste.' : 'selon les kilomètres parcourus.' }}</p>
        <p>Un billet aller-retour est compté en entier sur le car de l'aller.</p>
        @if($r['frais_sans_depart'])<p>{{ $fcfa($r['frais_sans_depart']) }} de frais concernent des cars sans départ sur la période : ils sont dans la vue par car, pas dans celle par ligne.</p>@endif
        @if($r['colis_hors_car'])<p>{{ $fcfa($r['colis_hors_car']) }} de colis ont voyagé hors d'un départ programmé. Ils ne sont dans aucun total.</p>@endif
        @if($r['depenses_generales'])<p>{{ $fcfa($r['depenses_generales']) }} de dépenses ne sont rattachées à aucun car (salaires, loyers…). Elles ne sont pas retirées ici. Si certaines concernent un car, choisissez-le dans Dépenses.</p>@endif
    </section>
</div>
