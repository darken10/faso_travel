@php use App\Support\Montant; $th = 'text-left px-4 py-3 font-semibold text-gray-600'; @endphp
@if($activite['operations']->isNotEmpty())
    <section class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden">
        <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Colis de cette session</h2>
        <div class="grid lg:grid-cols-2 gap-x-8 px-4 py-3 text-sm border-b border-gray-100">
            <dl class="divide-y divide-gray-100">
                @foreach($activite['resume'] as $l)
                    <div class="flex justify-between gap-4 py-2"><dt class="text-gray-700">{{ $l['libelle'] }}<span class="block text-xs text-gray-500">{{ $l['detail'] }}</span></dt><dd class="text-lg font-semibold text-gray-900">{{ $l['nombre'] }}</dd></div>
                @endforeach
            </dl>
            @if($activite['stocks'] !== [])
                <table class="self-start w-full">
                    <thead class="text-gray-500 text-xs"><tr><th class="text-left py-2 font-medium">À la gare, tous guichets</th><th class="text-right font-medium">Ouverture</th><th class="text-right font-medium">Entrés</th><th class="text-right font-medium">Sortis</th><th class="text-right font-medium">{{ $caisse->isOuverte() ? 'Maintenant' : 'Clôture' }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($activite['stocks'] as $s)
                            <tr><td class="py-2 text-gray-700">{{ $s['libelle'] }}</td><td class="text-right">{{ $s['debut'] }}</td><td class="text-right">{{ $s['entrees'] }}</td><td class="text-right">{{ $s['sorties'] }}</td><td class="text-right font-semibold text-gray-900">{{ $s['fin'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="overflow-x-auto max-h-[28rem] overflow-y-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 sticky top-0"><tr><th class="{{ $th }}">Opération</th><th class="{{ $th }}">Colis</th><th class="{{ $th }}">Client</th><th class="{{ $th }}">Trajet</th><th class="{{ $th }} text-right">Montant</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($activite['operations'] as $i => $o)
                        <tr wire:key="op-{{ $i }}" class="hover:bg-gray-50">
                            <td class="px-4 py-3"><x-panel.badge :color="['Dépôt' => 'blue', 'Remise' => 'green'][$o['operation']] ?? 'red'" size="xs">{{ $o['operation'] }}</x-panel.badge><span class="block text-xs text-gray-500 mt-1">{{ $o['date']?->format('d/m à H:i') }}</span></td>
                            <td class="px-4 py-3"><a href="{{ route('panel.compagnie.colis.show', $o['colis_id']) }}" class="font-semibold text-gray-800 hover:text-blue-700 whitespace-nowrap">{{ $o['reference'] }}</a><span class="block text-xs text-gray-500">{{ Str::limit($o['contenu'], 40) }}</span></td>
                            <td class="px-4 py-3 text-gray-800">{{ $o['personne'] }}@if($o['sans_code'])<span class="block text-xs text-amber-700">sur pièce d'identité, sans code</span>@endif</td>
                            <td class="px-4 py-3 text-gray-600">{{ $o['trajet'] }}</td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap {{ $o['montant'] < 0 ? 'text-red-700' : 'text-gray-800' }}">{{ $o['montant'] ? Montant::fcfa($o['montant']) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if($autresVentes->isNotEmpty() || $sorties->isNotEmpty())
    <section class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden">
        <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Garde, bagages et argent sorti</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($autresVentes as $v)
                <li class="flex justify-between gap-4 px-4 py-3"><span class="text-gray-800">{{ $v['nature'] }} {{ $v['reference'] }}, {{ $v['client'] }}<span class="block text-xs text-gray-500">{{ $v['detail'] }}</span></span><span class="font-semibold whitespace-nowrap">{{ Montant::fcfa($v['montant']) }}</span></li>
            @endforeach
            @foreach($sorties as $s)
                <li class="flex justify-between gap-4 px-4 py-3"><span class="text-gray-800">{{ $s['reference'] }}, {{ $s['client'] }}<span class="block text-xs text-gray-500">{{ $s['detail'] }}</span></span><span class="font-semibold whitespace-nowrap text-red-700">-{{ Montant::fcfa($s['montant']) }}</span></li>
            @endforeach
        </ul>
    </section>
@endif
