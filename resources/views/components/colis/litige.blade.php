{{-- Décision d'un responsable, repliée derrière un lien, toujours motivée. Le contenu ajoute des champs. --}}
@props(['nom', 'ouvert' => '', 'action', 'libelle', 'valider', 'question', 'danger' => false])
<div class="border-t border-gray-100 pt-5">
    @if($ouvert === $nom)
        <form wire:submit="{{ $action }}" class="space-y-3">
            <div>
                <label for="litigeMotif" class="block text-sm font-medium text-gray-700 mb-1">{{ $question }}</label>
                <textarea id="litigeMotif" wire:model="litigeMotif" rows="3" maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"></textarea>
                @error('litigeMotif') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            {{ $slot }}
            <div class="flex items-center gap-4">
                <button type="submit" wire:loading.attr="disabled" class="px-4 py-2.5 text-sm font-semibold text-white rounded-lg disabled:opacity-60 {{ $danger ? 'bg-red-600 hover:bg-red-700' : 'bg-blue-600 hover:bg-blue-700' }}">{{ $valider }}</button>
                <button type="button" wire:click="$set('formulaire', '')" class="text-sm font-medium text-gray-600 hover:text-gray-800">Fermer</button>
            </div>
        </form>
    @else
        <button type="button" wire:click="ouvrirFormulaire('{{ $nom }}')" class="text-sm font-medium {{ $danger ? 'text-red-600 hover:text-red-800' : 'text-blue-600 hover:text-blue-800' }}">{{ $libelle }}</button>
    @endif
</div>
