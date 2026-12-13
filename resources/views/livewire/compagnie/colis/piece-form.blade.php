{{-- Pièce d'identité de la personne qui retire. Les champs sont ceux de la bande MRZ : une lecture automatique n'aura qu'à les remplir. --}}
@php $details = $saisirPiece || $errors->has('piece.*'); @endphp

<div class="border-t border-gray-100 pt-4 space-y-3">
    @if($numeroExige || $details)
        <div class="grid grid-cols-5 gap-2">
            <div class="col-span-2">
                <label for="piece_type" class="block text-sm font-medium text-gray-700 mb-1">Pièce</label>
                <select id="piece_type" wire:model="piece.type" class="{{ $champ }}">
                    @foreach(\App\Enums\TypePiece::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-span-3">
                <label for="piece_numero" class="block text-sm font-medium text-gray-700 mb-1">Numéro</label>
                <input id="piece_numero" wire:model="piece.numero" type="text" autocomplete="off" placeholder="B1234567" class="{{ $champ }}">
            </div>
        </div>
        @error('piece.numero') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
    @endif

    @if($details)
        <div class="grid grid-cols-2 gap-2">
            @foreach([
                ['nom', 'Nom', 'text'], ['prenoms', 'Prénoms', 'text'],
                ['date_naissance', 'Né(e) le', 'date'], ['lieu_naissance', 'Lieu de naissance', 'text'],
                ['date_delivrance', 'Délivrée le', 'date'], ['date_expiration', 'Expire le', 'date'],
            ] as [$cle, $titre, $type])
                <div>
                    <label for="piece_{{ $cle }}" class="block text-sm font-medium text-gray-700 mb-1">{{ $titre }}</label>
                    <input id="piece_{{ $cle }}" wire:model="piece.{{ $cle }}" type="{{ $type }}" autocomplete="off" class="{{ $champ }}">
                    @error('piece.'.$cle) <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    @else
        <button type="button" wire:click="$set('saisirPiece', true)" class="text-sm text-blue-600 hover:text-blue-800">Relever les informations de la pièce (facultatif)</button>
    @endif

    @if($photoActive)
        <div>
            <p class="text-sm text-gray-700 mb-1.5">Photo de la pièce (facultatif)</p>
            <div class="flex flex-wrap gap-2">
                @foreach(['recto' => $photo_recto, 'verso' => $photo_verso] as $face => $photo)
                    @if($photo)
                        <span class="inline-flex items-center gap-2 px-3 py-1.5 text-sm rounded-lg bg-green-50 text-green-700 border border-green-200">
                            {{ ucfirst($face) }} prêt
                            <button type="button" wire:click="retirerPhoto('{{ $face }}')" class="font-medium underline" aria-label="Retirer la photo du {{ $face }}">Retirer</button>
                        </span>
                    @else
                        <label class="inline-flex items-center gap-2 px-3 py-1.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50 focus-within:ring-2 focus-within:ring-blue-400">
                            <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span wire:loading.remove wire:target="photo_{{ $face }}">{{ ucfirst($face) }}</span>
                            <span wire:loading wire:target="photo_{{ $face }}">Envoi…</span>
                            <input type="file" wire:model="photo_{{ $face }}" accept="image/*" capture="environment" class="sr-only">
                        </label>
                    @endif
                @endforeach
            </div>
            @error('photo_recto') <p class="text-red-600 text-xs mt-1">Recto : {{ $message }}</p> @enderror
            @error('photo_verso') <p class="text-red-600 text-xs mt-1">Verso : {{ $message }}</p> @enderror
        </div>
    @endif
</div>
