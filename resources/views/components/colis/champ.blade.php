@props(['nom', 'libelle', 'type' => 'text', 'aide' => null])
<div>
    <label for="{{ $nom }}" class="block text-sm font-medium text-gray-700 mb-1">{{ $libelle }}</label>
    <input id="{{ $nom }}" type="{{ $type }}" autocomplete="off" {{ $attributes->merge(['class' => 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400']) }}>
    @if($aide)<p class="text-xs text-gray-500 mt-1">{{ $aide }}</p>@endif
    @error($nom) <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
</div>
