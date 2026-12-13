@php
    $fcfa = fn (int $n): string => number_format($n, 0, ',', ' ').' F';
    $kg = fn (float $n): string => str_replace('.', ',', (string) round($n, 1)).' kg';
@endphp
<div x-data="{
        imprimer(url) {
            const cadre = document.createElement('iframe');
            cadre.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
            cadre.onload = () => setTimeout(() => { try { cadre.contentWindow.focus(); cadre.contentWindow.print(); } catch (e) { window.open(cadre.src, '_blank'); } }, 300);
            cadre.src = url;
            document.body.appendChild(cadre);
        }
    }" @if($id = session('imprimer_bagage')) x-init="imprimer(@js(route('panel.compagnie.bagages.print', $id, false)))" @endif>
    <x-colis.titre titre="Bagages des passagers" texte="Ce qui est à quai, en soute ou rendu, départ par départ.">
        @if($peutEnregistrer)
            <a href="{{ route('panel.compagnie.bagages.enregistrer') }}" class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2.5 rounded-lg shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Enregistrer des bagages
            </a>
        @endif
    </x-colis.titre>

    @if(session('success'))<div class="mb-4 bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg text-sm">{{ session('success') }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6">
        <label for="jour" class="block text-sm font-medium text-gray-700 mb-1">Départs du</label>
        <input id="jour" type="date" wire:model.live="jour" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4">
            @forelse($departs as $d)
                @php $lot = $parDepart->get((string) $d->id, collect()); $pieces = $lot->flatMap->pieces; $soute = $pieces->filter(fn ($p) => $p->charge_at)->count(); $rendus = $pieces->filter(fn ($p) => $p->remis_at)->count(); @endphp
                <button type="button" wire:key="car-{{ $d->id }}" wire:click="filtrerCar('{{ $d->id }}')" aria-pressed="{{ $car === (string) $d->id ? 'true' : 'false' }}" class="text-left rounded-lg border p-4 text-sm {{ $car === (string) $d->id ? 'border-blue-600 bg-blue-50' : 'border-gray-200 hover:bg-gray-50' }}">
                    <span class="block font-semibold text-gray-900">{{ $d->getHeureDepart()->format('H:i') }}, {{ $d->villeArrive()?->name }}</span>
                    <span class="block text-gray-500">{{ $d->villeDepart()?->name }}{{ $d->care ? ', car '.$d->care->immatrculation : '' }}</span>
                    <span class="block mt-2 text-gray-800 tabular-nums">{{ $pieces->count() }} bagage{{ $pieces->count() > 1 ? 's' : '' }}, {{ $kg((float) $lot->sum('poids')) }}</span>
                    <span class="block tabular-nums {{ $soute < $pieces->count() ? 'text-amber-700' : 'text-green-700' }}">{{ $soute }} en soute{{ $rendus ? ', '.$rendus.' rendu'.($rendus > 1 ? 's' : '') : '' }}</span>
                </button>
            @empty
                <p class="text-sm text-gray-500 sm:col-span-2 lg:col-span-3">Aucun bagage enregistré pour les départs de ce jour.</p>
            @endforelse
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="px-4 py-3 border-b border-gray-100">
            <input wire:model.live.debounce.300ms="search" type="text" aria-label="Rechercher un bagage" placeholder="Code de l'étiquette, passager ou n° de ticket, tous jours confondus" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200"><tr>
                    @foreach(['Passager', 'Départ', 'Bagages', 'Poids', 'Supplément', ''] as $t)<th class="text-left px-4 py-3 font-semibold text-gray-600">{{ $t }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($bagages as $b)
                        <tr wire:key="bagage-{{ $b->id }}" class="align-top {{ $b->annule_at ? 'text-gray-400' : '' }}">
                            <td class="px-4 py-3"><span class="font-medium text-gray-800">{{ $b->passager() }}</span><div class="text-xs text-gray-500">{{ $b->numero() }}, ticket {{ $b->ticket?->numero_ticket }}</div></td>
                            <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $b->ticket?->voyageInstance?->villeArrive()?->name }}<div class="text-xs text-gray-500">{{ $b->ticket?->voyageInstance?->getHeureDepart()->format('d/m/Y H:i') }}</div></td>
                            <td class="px-4 py-3">
                                @if($b->annule_at)
                                    <x-panel.badge color="red" size="xs">Annulé</x-panel.badge><div class="text-xs mt-1">{{ $b->annule_motif }}</div>
                                @else
                                    <ul class="space-y-1">@foreach($b->pieces as $p)<li class="flex items-center gap-2 whitespace-nowrap"><span class="tabular-nums text-gray-800">{{ $p->codeLisible() }}</span><x-panel.badge :color="$p->couleur()" size="xs">{{ $p->etapeLisible() }}</x-panel.badge>@if($p->description)<span class="text-xs text-gray-500">{{ Str::limit($p->description, 30) }}</span>@endif</li>@endforeach</ul>
                                @endif
                            </td>
                            <td class="px-4 py-3 tabular-nums whitespace-nowrap">{{ $kg($b->poids) }}</td>
                            <td class="px-4 py-3 tabular-nums whitespace-nowrap">{{ $b->montant ? $fcfa($b->montant) : 'Gratuit' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @unless($b->annule_at)
                                    @if($peutEnregistrer)<button type="button" @click="imprimer(@js(route('panel.compagnie.bagages.print', $b, false)))" class="text-sm font-medium text-blue-600 hover:text-blue-800">Imprimer</button>@endif
                                    @if($peutAnnuler($b) && $b->pieces->every(fn ($p) => $p->etape() === 'enregistre'))<button type="button" wire:click="demanderAnnulation({{ $b->id }})" class="ml-3 text-sm font-medium text-red-600 hover:text-red-800">Annuler</button>@endif
                                @endunless
                            </td>
                        </tr>
                        @if($aAnnuler === $b->id)
                            <tr wire:key="annuler-{{ $b->id }}"><td colspan="6" class="px-4 py-4 bg-red-50">
                                <form wire:submit="annuler" class="flex flex-wrap items-end gap-3">
                                    <div class="flex-1 min-w-[16rem]"><x-colis.champ nom="motif" libelle="Motif de l'annulation" wire:model="motif" autofocus/></div>
                                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg">{{ $b->montant ? 'Annuler et rendre '.$fcfa($b->montant) : 'Annuler la pesée' }}</button>
                                    <button type="button" wire:click="demanderAnnulation" class="px-2 py-2 text-sm font-medium text-gray-700">Fermer</button>
                                </form>
                            </td></tr>
                        @endif
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">{{ $search !== '' ? 'Aucun bagage ne correspond.' : 'Aucun bagage pour ce jour.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($bagages->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $bagages->links() }}</div>@endif
    </div>
</div>
