{{-- Voir, imprimer, envoyer : les mêmes boutons pour tous les documents. --}}
@props(['type', 'parametres' => [], 'voir' => true, 'compact' => false])
@php
    $evenement = ['type' => $type, 'parametres' => $parametres];
    $classe = $compact
        ? 'inline-flex items-center justify-center w-8 h-8 rounded-lg text-gray-500 hover:text-blue-700 hover:bg-blue-50 transition-colors'
        : 'inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium border border-gray-200 bg-white rounded-lg text-gray-700 hover:bg-gray-50 transition-colors';
    $boutons = [
        'voir' => ['Voir', 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z'],
        'imprimer' => ['Imprimer', 'M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z'],
        'envoyer' => ['Envoyer', 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'inline-flex items-center '.($compact ? 'gap-0.5' : 'gap-2')]) }}>
    @foreach($boutons as $action => [$libelle, $trace])
        @continue($action === 'voir' && ! $voir)
        @if($action === 'voir')
            <a href="{{ route('panel.compagnie.editions.ouvrir', ['type' => $type] + $parametres) }}" class="{{ $classe }}" title="{{ $libelle }}" @if($compact) aria-label="{{ $libelle }}" @endif>
        @else
            <button type="button" x-data x-on:click="$dispatch('edition-{{ $action }}', {{ \Illuminate\Support\Js::from($evenement) }})" class="{{ $classe }}" title="{{ $libelle }}" @if($compact) aria-label="{{ $libelle }}" @endif>
        @endif
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $trace }}"/></svg>
            @unless($compact){{ $libelle }}@endunless
        @if($action === 'voir')</a>@else</button>@endif
    @endforeach
</div>
