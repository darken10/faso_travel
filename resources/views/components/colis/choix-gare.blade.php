@props(['nom', 'libelle', 'villes'])
{{-- La ville précède la gare : une ville peut en avoir plusieurs, et le colis va dans une seule. --}}
<div>
    <label for="{{ $nom }}" class="block text-sm font-medium text-gray-700 mb-1">{{ $libelle }}</label>
    <x-form.choix-cherchable>
        <select id="{{ $nom }}" {{ $attributes }}>
            <option value="">Choisir une gare</option>
            @foreach($villes->sortKeys() as $ville => $gares)
                @foreach($gares as $gare)<option value="{{ $gare->id }}">{{ $ville }}, {{ $gare->name }}</option>@endforeach
            @endforeach
        </select>
    </x-form.choix-cherchable>
    @error($nom) <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
</div>
