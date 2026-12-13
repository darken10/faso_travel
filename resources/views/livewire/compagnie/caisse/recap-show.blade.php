@php use App\Enums\StatutBordereauRecap; use App\Support\Montant; @endphp
<div>
    <div class="flex flex-wrap items-center gap-3 mb-5">
        <a href="{{ route('panel.compagnie.bordereaux-recap') }}" aria-label="Retour aux récapitulatifs" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-xl font-semibold text-gray-800">{{ $recap->numero }}</h1>
                <x-panel.badge :color="$recap->statut->color()">{{ $recap->statut->label($recap->circuit) }}</x-panel.badge>
            </div>
            <p class="text-sm text-gray-500">{{ $recap->emetteur?->name }}, le {{ $recap->emitted_at->format('d/m/Y à H:i') }}</p>
        </div>
        <div class="ml-auto flex flex-wrap items-center gap-2">
            @if($peutDecider)
                <button wire:click="ouvrirAction('validation')" class="px-3 py-1.5 text-sm font-semibold rounded-lg text-white bg-blue-600 hover:bg-blue-700">Valider</button>
                <button wire:click="ouvrirAction('rejet')" class="px-3 py-1.5 text-sm font-semibold rounded-lg text-red-700 bg-white border border-red-200 hover:bg-red-50">Rejeter</button>
            @endif
            @if($peutRefaire)
                <a href="{{ route('panel.compagnie.bordereaux-recap', ['remplace' => $recap->id]) }}" class="px-3 py-1.5 text-sm font-semibold rounded-lg text-white bg-blue-600 hover:bg-blue-700">Refaire le récapitulatif</a>
            @endif
            @if(auth()->user()->peutOuObserve('caisse.bordereau.export', $recap))
                <x-edition.actions type="recapitulatif" :parametres="['id' => $recap->id]" :voir="false" />
            @endif
        </div>
    </div>

    @if($recap->statut === StatutBordereauRecap::Rejete)
        <div class="mb-5 px-4 py-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-800">
            <p class="font-semibold">Rejeté par {{ $recap->rejeteur?->name }} le {{ $recap->rejected_at?->format('d/m/Y à H:i') }}</p>
            <p>{{ $recap->motif_rejet }}</p>
        </div>
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        <x-edition.lecteur :edition="$edition" :repere="$recap->updated_at->timestamp" />

        <div class="space-y-5">
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm">
                <h2 class="px-4 py-3 text-sm font-semibold text-gray-800 border-b border-gray-100">Versements</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($recap->lignes as $ligne)
                        <li class="px-4 py-2.5">
                            <a href="{{ route('panel.compagnie.bordereaux-versement.show', $ligne->bordereau_id) }}" class="flex justify-between gap-3 hover:text-blue-700">
                                <span class="font-medium">{{ $ligne->bordereau->emetteur?->name }}</span><span class="font-semibold whitespace-nowrap">{{ Montant::fcfa($ligne->montant_recu) }}</span>
                            </a>
                            @if($ligne->ecart() !== 0)<p class="text-red-700">Déclaré {{ Montant::fcfa($ligne->montant_declare) }}, écart {{ Montant::ecart($ligne->ecart()) }}</p>@endif
                            @if($ligne->note)<p class="text-gray-600">{{ $ligne->note }}</p>@endif
                        </li>
                    @endforeach
                    <li class="flex justify-between gap-3 px-4 py-2.5 font-semibold"><span>Total compté</span><span>{{ Montant::fcfa($recap->montant_recu) }}</span></li>
                    @if($recap->montant_comptabilise !== null)<li class="flex justify-between gap-3 px-4 py-2.5 font-semibold"><span>{{ $recap->circuit->finitEnFinance() ? 'Clôturé' : 'Comptabilisé' }}</span><span>{{ Montant::fcfa($recap->montant_comptabilise) }}</span></li>@endif
                </ul>
            </section>
            <x-edition.exemplaires :edition="$edition" />
            <x-edition.historique :traces="$traces" />
        </div>
    </div>

    @if($actionEnCours === 'rejet')
        <x-edition.fenetre-decision titre="Rejeter le récapitulatif" :avec-montant="false" libelle-note="Ce qu'il faut corriger" aide-note="Les bordereaux sont rendus à {{ $recap->emetteur?->name }} pour correction." bouton="Rejeter" danger />
    @elseif($actionEnCours === 'validation')
        <x-edition.fenetre-decision titre="Valider le récapitulatif" aide-note="Obligatoire si le montant compté est différent." bouton="Valider" />
    @endif
</div>
