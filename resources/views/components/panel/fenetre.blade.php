@props(['titre', 'fermer', 'action', 'bouton' => 'Enregistrer', 'danger' => false])
{{-- Fenêtre de saisie d'un panneau : `fermer` et `action` sont des méthodes du composant Livewire. --}}
<div class="fixed inset-0 z-50 flex items-start justify-center p-4 overflow-y-auto" x-data x-on:keydown.escape.window="$wire.{{ $fermer }}()">
    <div class="fixed inset-0 bg-gray-900/60" wire:click="{{ $fermer }}"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg my-4" x-trap.noscroll="true" role="dialog" aria-modal="true" aria-label="{{ $titre }}">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="text-base font-semibold text-gray-800">{{ $titre }}</h3>
            <button type="button" wire:click="{{ $fermer }}" aria-label="Fermer" class="text-gray-500 hover:text-gray-700 p-2 rounded-lg hover:bg-gray-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form wire:submit="{{ $action }}" class="px-6 py-5 space-y-4">
            {{ $slot }}
            @error('geste') <p class="text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
            <div class="flex gap-3 pt-2">
                <button type="button" wire:click="{{ $fermer }}" class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Annuler</button>
                <button type="submit" wire:loading.attr="disabled" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white rounded-lg disabled:opacity-60 {{ $danger ? 'bg-red-600 hover:bg-red-700' : 'bg-blue-600 hover:bg-blue-700' }}">{{ $bouton }}</button>
            </div>
        </form>
    </div>
</div>
