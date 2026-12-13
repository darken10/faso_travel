@php use App\Enums\StatutBordereauVersement; use App\Support\Montant; @endphp
<div>
    <div class="flex flex-wrap items-center gap-3 mb-5">
        <a href="{{ route('panel.compagnie.bordereaux-versement') }}" aria-label="Retour aux bordereaux" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-xl font-semibold text-gray-800">{{ $bordereau->numero }}</h1>
                <x-panel.badge :color="$bordereau->statut->color()">{{ $bordereau->statut->label($bordereau->circuit) }}</x-panel.badge>
            </div>
            <p class="text-sm text-gray-500">{{ $bordereau->emetteur?->name }}, le {{ $bordereau->emitted_at?->format('d/m/Y à H:i') }}</p>
        </div>
        <div class="ml-auto flex flex-wrap items-center gap-2">
            @foreach($this->actionsPossibles($bordereau) as $action => $libelle)
                <button wire:click="ouvrirAction('{{ $action }}', {{ $bordereau->id }})" class="px-3 py-1.5 text-sm font-semibold rounded-lg {{ match(true) { $action === 'rejet' => 'text-red-700 bg-white border border-red-200 hover:bg-red-50', $libelle === 'Corriger le compte' => 'text-gray-700 bg-white border border-gray-200 hover:bg-gray-50', default => 'text-white bg-blue-600 hover:bg-blue-700' } }}">{{ $libelle }}</button>
            @endforeach
            @if(auth()->user()->peutOuObserve('caisse.bordereau.export', $bordereau))
                <x-edition.actions type="bordereau" :parametres="['id' => $bordereau->id]" :voir="false" />
            @endif
        </div>
    </div>

    @if($bordereau->statut === StatutBordereauVersement::Rejete)
        <div class="mb-5 px-4 py-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-800">
            <p class="font-semibold">Rejeté par {{ $bordereau->rejeteur?->name }} le {{ $bordereau->rejected_at?->format('d/m/Y à H:i') }}</p>
            <p>{{ $bordereau->motif_rejet }}</p>
        </div>
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        <x-edition.lecteur :edition="$edition" :repere="$bordereau->updated_at->timestamp" />

        <div class="space-y-5">
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm">
                <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Montants</h2>
                <p class="px-4 pt-3 text-sm text-gray-600">{{ $bordereau->circuit->label() }}.</p>
                <dl class="px-4 py-2 text-sm divide-y divide-gray-100">
                    @foreach([
                        'Attendu' => Montant::fcfa($bordereau->montant_attendu),
                        'Déclaré par le guichetier' => Montant::fcfa($bordereau->montant_declare),
                        'Compté par '.$bordereau->circuit->receveur() => $bordereau->estDirect() ? null : Montant::fcfa($bordereau->montant_recu),
                        'Écart à la remise' => $bordereau->montant_recu === null ? null : Montant::ecart($bordereau->ecartReception()),
                        ($bordereau->circuit->finitEnFinance() ? 'Clôturé' : 'Comptabilisé') => $bordereau->montant_comptabilise === null ? null : Montant::fcfa($bordereau->montant_comptabilise),
                    ] as $libelle => $valeur)
                        @continue($valeur === null)
                        <div class="flex justify-between gap-3 py-2"><dt class="text-gray-500">{{ $libelle }}</dt><dd class="font-semibold text-gray-800 text-right">{{ $valeur }}</dd></div>
                    @endforeach
                    @if($bordereau->motif_ecart)
                        <div class="py-2"><dt class="text-gray-500">Motif de l'écart, donné par le guichetier</dt><dd class="text-gray-800 mt-0.5">{{ $bordereau->motif_ecart }}</dd></div>
                    @endif
                </dl>
                @if($bordereau->recap_id)
                    <a href="{{ route('panel.compagnie.bordereaux-recap.show', $bordereau->recap_id) }}" class="block px-4 py-3 border-t border-gray-100 text-sm font-medium text-blue-700 hover:bg-blue-50">Voir le récapitulatif transmis</a>
                @endif
            </section>
            <x-edition.exemplaires :edition="$edition" />
            <x-edition.historique :traces="$traces" />
        </div>
    </div>

    @include('livewire.compagnie.caisse.decision-bordereau')
</div>
