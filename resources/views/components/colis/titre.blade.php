@props(['titre', 'texte' => null])
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-xl font-semibold text-gray-800">{{ $titre }}</h1>
        @if($texte)<p class="text-sm text-gray-500 max-w-2xl">{{ $texte }}</p>@endif
    </div>
    {{ $slot }}
</div>
