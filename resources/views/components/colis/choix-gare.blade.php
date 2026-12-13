@props(['nom', 'libelle', 'villes'])
{{-- Regroupées par ville : une ville peut avoir plusieurs gares, et le colis va dans une seule. --}}
<div>
    <label for="{{ $nom }}" class="block text-sm font-medium text-gray-700 mb-1">{{ $libelle }}</label>
    <select id="{{ $nom }}" {{ $attributes->merge(['class' => 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400']) }}>
        <option value="">Choisir une gare</option>
        @foreach($villes as $ville => $gares)
            <optgroup label="{{ $ville }}">
                @foreach($gares as $gare)<option value="{{ $gare->id }}">{{ $ville }}, {{ $gare->name }}</option>@endforeach
            </optgroup>
        @endforeach
    </select>
    @error($nom) <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
</div>
