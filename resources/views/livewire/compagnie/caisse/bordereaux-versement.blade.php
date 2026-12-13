@php use App\Enums\StatutBordereauVersement; use App\Support\Montant; @endphp
<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-xl font-semibold text-gray-800">Bordereaux de versement</h1>
            <p class="text-sm text-gray-500 mt-0.5">Chaque caisse clôturée, de la remise des espèces à leur validation finale.</p>
        </div>
        <div class="flex items-center gap-2">
            <label for="filtre-statut" class="sr-only">Statut</label>
            <select id="filtre-statut" wire:model.live="statut" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">Tous les statuts</option>
                @foreach(StatutBordereauVersement::cases() as $cas)<option value="{{ $cas->value }}">{{ $cas->label() }}</option>@endforeach
            </select>
            @if(auth()->user()->peutOuObserve('caisse.bordereau.transfer'))
                <a href="{{ route('panel.compagnie.bordereaux-recap') }}" class="px-3 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Établir un récapitulatif</a>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Bordereau</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Guichetier</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-600">Déclaré</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-600">Compté</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Statut</th>
                    <th class="text-right px-4 py-3 font-semibold text-gray-600">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($bordereaux as $bordereau)
                    <tr class="hover:bg-gray-50 transition-colors" wire:key="bordereau-{{ $bordereau->id }}-{{ $bordereau->statut->value }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('panel.compagnie.bordereaux-versement.show', $bordereau) }}" class="font-semibold text-gray-800 hover:text-blue-700 whitespace-nowrap">{{ $bordereau->numero }}</a>
                            <p class="text-xs text-gray-500">{{ $bordereau->emitted_at?->format('d/m/Y à H:i') }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-800">{{ $bordereau->emetteur?->name }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-800 whitespace-nowrap">{{ Montant::fcfa($bordereau->montant_declare) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap {{ ($bordereau->ecartReception() ?? 0) < 0 ? 'text-red-700 font-semibold' : 'text-gray-700' }}">{{ Montant::fcfa($bordereau->montant_recu) }}</td>
                        <td class="px-4 py-3"><x-panel.badge :color="$bordereau->statut->color()" size="xs" class="whitespace-nowrap">{{ $bordereau->statut->label($bordereau->circuit) }}</x-panel.badge></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-2">
                                @foreach($this->actionsPossibles($bordereau) as $action => $libelle)
                                    <button wire:click="ouvrirAction('{{ $action }}', {{ $bordereau->id }})" class="px-2.5 py-1 text-xs font-semibold rounded-lg whitespace-nowrap {{ match(true) { $action === 'rejet' => 'text-red-700 border border-red-200 hover:bg-red-50', $libelle === 'Corriger le compte' => 'text-gray-700 border border-gray-200 hover:bg-gray-50', default => 'text-white bg-blue-600 hover:bg-blue-700' } }}">{{ $libelle }}</button>
                                @endforeach
                                @if(auth()->user()->peutOuObserve('caisse.bordereau.export', $bordereau))
                                    <x-edition.actions type="bordereau" :parametres="['id' => $bordereau->id]" compact />
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">{{ $statut ? 'Aucun bordereau avec ce statut.' : 'Aucun bordereau. Il s\'émet depuis une caisse clôturée.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($bordereaux->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $bordereaux->links() }}</div>@endif
    </div>

    @include('livewire.compagnie.caisse.decision-bordereau')
</div>
