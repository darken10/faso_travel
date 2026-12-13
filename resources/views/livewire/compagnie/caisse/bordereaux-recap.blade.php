@php use App\Support\Montant; @endphp
<div x-data="{ choisis: @entangle('choisis'), montants: @js($prets->pluck('montant_recu', 'id')), get total() { return this.choisis.reduce((t, id) => t + (this.montants[id] || 0), 0) } }">
    <div class="mb-6">
        <h1 class="text-xl font-semibold text-gray-800">Récapitulatifs</h1>
        <p class="text-sm text-gray-500 mt-0.5">Réunissez les versements que vous avez comptés et transmettez-les à l'étape suivante en un seul document.</p>
    </div>

    @if($prets->isNotEmpty())
        <form wire:submit="transmettre" class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden">
            <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Versements prêts à transmettre</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-600">
                        <tr><th class="w-12 px-4 py-2"></th><th class="text-left px-4 py-2 font-semibold">Guichetier</th><th class="text-left px-4 py-2 font-semibold">Bordereau</th><th class="text-right px-4 py-2 font-semibold">Déclaré</th><th class="text-right px-4 py-2 font-semibold">Compté</th><th class="text-right px-4 py-2 font-semibold">Écart</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($prets as $b)
                            <tr wire:key="pret-{{ $b->id }}">
                                <td class="px-4 py-2.5"><input type="checkbox" x-model="choisis" value="{{ $b->id }}" aria-label="Joindre le bordereau {{ $b->numero }}" class="rounded border-gray-300 text-blue-600"></td>
                                <td class="px-4 py-2.5 font-medium text-gray-800">{{ $b->emetteur?->name }}</td>
                                <td class="px-4 py-2.5"><a href="{{ route('panel.compagnie.bordereaux-versement.show', $b) }}" class="text-blue-700 hover:underline whitespace-nowrap">{{ $b->numero }}</a></td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">{{ Montant::fcfa($b->montant_declare) }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold whitespace-nowrap">{{ Montant::fcfa($b->montant_recu) }}</td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap {{ $b->ecartReception() < 0 ? 'text-red-700 font-semibold' : 'text-gray-600' }}">{{ Montant::ecart($b->ecartReception()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="grid sm:grid-cols-2 gap-4 px-4 py-4 border-t border-gray-100">
                <div>
                    <label for="recap-reference" class="block text-sm font-medium text-gray-700 mb-1">Référence comptable (facultative)</label>
                    <input id="recap-reference" wire:model="reference" type="text" maxlength="100" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <div>
                    <label for="recap-note" class="block text-sm font-medium text-gray-700 mb-1">Note pour le destinataire (facultative)</label>
                    <input id="recap-note" wire:model="note" type="text" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
            </div>
            @error('transmission')<p class="px-4 pb-3 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-gray-50 border-t border-gray-100">
                <p class="text-sm text-gray-600"><span x-text="choisis.length"></span> bordereau(x), total compté : <strong class="text-gray-900" x-text="new Intl.NumberFormat('fr-FR').format(total) + ' F CFA'"></strong></p>
                <button type="submit" x-bind:disabled="choisis.length === 0" wire:loading.attr="disabled" class="px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-50">Transmettre{{ $destinataire ? ' '.$destinataire : '' }}</button>
            </div>
        </form>
    @elseif(auth()->user()->peutOuObserve('caisse.bordereau.transfer'))
        <p class="mb-6 px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm text-gray-600">Aucun versement à transmettre. Validez d'abord des <a href="{{ route('panel.compagnie.bordereaux-versement') }}" class="text-blue-700 hover:underline">bordereaux de guichetiers</a>.</p>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200 text-gray-600">
                <tr><th class="text-left px-4 py-3 font-semibold">Récapitulatif</th><th class="text-left px-4 py-3 font-semibold">Établi par</th><th class="text-right px-4 py-3 font-semibold">Bordereaux</th><th class="text-right px-4 py-3 font-semibold">Total compté</th><th class="text-left px-4 py-3 font-semibold">Statut</th><th class="text-right px-4 py-3 font-semibold">Actions</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($recaps as $r)
                    <tr class="hover:bg-gray-50" wire:key="recap-{{ $r->id }}">
                        <td class="px-4 py-3"><a href="{{ route('panel.compagnie.bordereaux-recap.show', $r) }}" class="font-semibold text-gray-800 hover:text-blue-700 whitespace-nowrap">{{ $r->numero }}</a><p class="text-xs text-gray-500">{{ $r->emitted_at->format('d/m/Y à H:i') }}</p></td>
                        <td class="px-4 py-3 text-gray-800">{{ $r->emetteur?->name }}</td>
                        <td class="px-4 py-3 text-right">{{ $r->lignes_count }}</td>
                        <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ Montant::fcfa($r->montant_recu) }}</td>
                        <td class="px-4 py-3"><x-panel.badge :color="$r->statut->color()" size="xs" class="whitespace-nowrap">{{ $r->statut->label($r->circuit) }}</x-panel.badge></td>
                        <td class="px-4 py-3 text-right">@if(auth()->user()->peutOuObserve('caisse.bordereau.export', $r))<x-edition.actions type="recapitulatif" :parametres="['id' => $r->id]" compact />@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">Aucun récapitulatif transmis.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($recaps->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $recaps->links() }}</div>@endif
    </div>
</div>
