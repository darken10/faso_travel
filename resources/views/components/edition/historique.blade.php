@props(['traces'])
@php use App\Support\ActionsAudit; @endphp
<section class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Qui a fait quoi</h2>
    <ol class="divide-y divide-gray-100 max-h-96 overflow-y-auto">
        @forelse($traces as $trace)
            <li class="px-4 py-2.5 text-sm">
                <p class="text-gray-800">{{ ActionsAudit::phrase($trace) }}</p>
                @if($detail = ActionsAudit::detail($trace))<p class="text-gray-600">{{ $detail }}</p>@endif
                @if($trace->motif)<p class="text-gray-600">« {{ $trace->motif }} »</p>@endif
                <p class="text-xs text-gray-500 mt-0.5">{{ $trace->created_at->format('d/m/Y à H:i') }}</p>
            </li>
        @empty
            <li class="px-4 py-6 text-sm text-center text-gray-500">Aucune action enregistrée.</li>
        @endforelse
    </ol>
</section>
