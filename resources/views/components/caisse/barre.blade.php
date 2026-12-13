{{-- État de la caisse de la personne connectée, en tête des écrans de guichet. --}}
@php
    $tientCaisse = auth()->user()->peutOuObserve('caisse.session.open');
    $caisse = $tientCaisse ? \App\Models\Finance\Caisse::sessionOuverte() : null;
@endphp
@if($caisse)
    <div class="mb-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 rounded-xl border border-gray-200 bg-white shadow-sm px-5 py-3 text-sm">
        <span class="text-gray-700"><x-panel.badge color="green" size="xs" class="mr-2">Caisse ouverte</x-panel.badge>depuis le {{ $caisse->opened_at?->format('d/m à H:i') }}, <strong class="text-gray-900 whitespace-nowrap">{{ \App\Support\Montant::fcfa($caisse->calculerMontantAttendu()) }}</strong> en caisse</span>
        <span class="flex items-center gap-4">
            <a href="{{ route('panel.compagnie.caisse.detail', $caisse) }}" class="font-medium text-blue-700 hover:underline">Opérations de la session</a>
            <a href="{{ route('panel.compagnie.caisse') }}" class="font-medium text-blue-700 hover:underline">Fermer la caisse</a>
        </span>
    </div>
@elseif($tientCaisse)
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
        <span>Votre caisse est fermée. Ouvrez-la pour enregistrer ou remettre un colis, et encaisser.</span>
        <a href="{{ route('panel.compagnie.caisse') }}" class="px-4 py-2 font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Ouvrir ma caisse</a>
    </div>
@endif
