@props(['edition'])
@php
    use App\Models\Edition\Exemplaire;
    $tirages = $edition->impressions()->with('user')->orderBy('rang')->get()->keyBy('rang');
@endphp
<section class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Impressions</h2>
    <ul class="px-4 py-2 text-sm">
        @foreach(range(0, Exemplaire::DUPLICATAS_MAX) as $rang)
            @php $tirage = $tirages->get($rang); @endphp
            <li class="flex items-baseline justify-between gap-3 py-1.5">
                <span class="{{ $tirage ? 'font-medium text-gray-800' : 'text-gray-400' }}">{{ Exemplaire::mentionPour($rang) }}</span>
                <span class="text-xs text-right {{ $tirage ? 'text-gray-600' : 'text-gray-400' }}">{{ $tirage ? $tirage->user?->name.', '.$tirage->created_at->format('d/m/Y à H:i') : 'Pas encore imprimé' }}</span>
            </li>
        @endforeach
    </ul>
</section>
