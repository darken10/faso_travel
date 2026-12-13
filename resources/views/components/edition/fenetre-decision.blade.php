{{-- Fenêtre de décision : valider un montant, rejeter avec un motif, ou corriger. --}}
@props(['titre', 'avecMontant' => true, 'libelleMontant' => 'Montant compté (F CFA)', 'libelleNote' => 'Note', 'aideNote' => '', 'bouton' => 'Confirmer', 'danger' => false])
<div class="fixed inset-0 z-50 flex items-start justify-center p-4 overflow-y-auto" x-data x-on:keydown.escape.window="$wire.annulerAction()">
    <div class="absolute inset-0 bg-gray-900/60" wire:click="annulerAction"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg my-10" role="dialog" aria-modal="true" aria-labelledby="decision-titre">
        <h2 id="decision-titre" class="px-6 py-4 border-b border-gray-100 text-base font-semibold text-gray-800">{{ $titre }}</h2>
        <form wire:submit="confirmerAction" class="px-6 py-5 space-y-4">
            {{ $slot }}
            @if($avecMontant)
                <div>
                    <label for="decision-montant" class="block text-sm font-medium text-gray-700 mb-1">{{ $libelleMontant }}</label>
                    <input id="decision-montant" wire:model="montant" type="number" inputmode="numeric" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                    @error('montant') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            @endif
            {{ $apresMontant ?? '' }}
            <div>
                <label for="decision-note" class="block text-sm font-medium text-gray-700 mb-1">{{ $libelleNote }}</label>
                <textarea id="decision-note" wire:model="note" rows="3" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none"></textarea>
                @if($aideNote)<p class="text-xs text-gray-500 mt-1">{{ $aideNote }}</p>@endif
                @error('note') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                @error('action') <p class="text-red-600 text-sm mt-2" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="flex gap-3">
                <button type="button" wire:click="annulerAction" class="flex-1 px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Annuler</button>
                <button type="submit" wire:loading.attr="disabled" class="flex-1 px-4 py-2 text-sm font-semibold text-white rounded-lg disabled:opacity-60 {{ $danger ? 'bg-red-600 hover:bg-red-700' : 'bg-blue-600 hover:bg-blue-700' }}">{{ $bouton }}</button>
            </div>
        </form>
    </div>
</div>
