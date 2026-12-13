@php use App\Support\ActionsAudit; @endphp
<div>
    <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
            <h1 class="text-xl font-semibold text-gray-800">Journal d'audit</h1>
            <p class="text-sm text-gray-500 mt-0.5">Qui a ouvert, imprimé, envoyé ou validé quoi. Rien ne peut y être modifié ni effacé.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <select wire:model.live="famille" aria-label="Type d'action" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach(\App\Livewire\Compagnie\Edition\JournalAudit::FILTRES as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
            </select>
            <x-form.choix-cherchable class="w-56">
                <select wire:model.live="personne" aria-label="Personne" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Toute l'équipe</option>
                    @foreach($personnes as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select>
            </x-form.choix-cherchable>
            <input type="date" wire:model.live="jour" aria-label="Jour" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200 text-gray-600">
                <tr><th class="text-left px-4 py-3 font-semibold">Date</th><th class="text-left px-4 py-3 font-semibold">Action</th><th class="text-left px-4 py-3 font-semibold">Concerne</th><th class="text-left px-4 py-3 font-semibold">Précisions</th><th class="text-left px-4 py-3 font-semibold">Adresse IP</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($traces as $trace)
                    @php $apres = $trace->apres ?? []; @endphp
                    <tr wire:key="trace-{{ $trace->id }}">
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $trace->created_at->format('d/m/Y à H:i:s') }}</td>
                        <td class="px-4 py-3 text-gray-800">{{ ActionsAudit::phrase($trace) }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ trim(($apres['document'] ?? '').' '.($apres['reference'] ?? $apres['numero'] ?? $trace->auditable?->getAttribute('numero') ?? '')) ?: ($trace->auditable_id ? class_basename($trace->auditable_type).' '.$trace->auditable_id : '') }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ ActionsAudit::detail($trace) }}@if($trace->motif) <span class="text-gray-600">« {{ $trace->motif }} »</span>@endif</td>
                        <td class="px-4 py-3 text-gray-500">{{ $trace->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">Aucune action pour ces critères.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($traces->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $traces->links() }}</div>@endif
    </div>
</div>
