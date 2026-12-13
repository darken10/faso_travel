{{-- PDF lu dans la page. Le repère change avec le contenu : le cadre se recharge alors, et seulement alors. --}}
@props(['edition', 'repere' => ''])
<div wire:ignore wire:key="lecteur-{{ $edition->id }}-{{ $repere }}" {{ $attributes->merge(['class' => 'bg-gray-200 border border-gray-200 rounded-xl overflow-hidden']) }}>
    <iframe src="{{ route('panel.compagnie.editions.apercu', $edition, false) }}?v={{ $repere }}#toolbar=0&navpanes=0&view=FitH" title="{{ $edition->titre }} {{ $edition->reference }}" class="w-full h-[78vh] min-h-[480px] block"></iframe>
</div>
