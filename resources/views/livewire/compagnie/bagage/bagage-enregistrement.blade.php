@php
    $fcfa = fn (int $n): string => number_format($n, 0, ',', ' ').' F';
    $kg = fn (float $n): string => str_replace('.', ',', (string) round($n, 1)).' kg';
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
    $personne = fn ($t) => ($t->is_my_ticket ? $t->user : $t->autre_personne) ?? $t->user;
    $trajet = fn ($t) => $t->voyageInstance->villeDepart()?->name.' → '.$t->voyageInstance->villeArrive()?->name.', '.$t->voyageInstance->getHeureDepart()->translatedFormat('D j M à H:i');
@endphp
<div class="max-w-5xl">
    <x-colis.titre titre="Enregistrer des bagages" texte="Cherchez le passager, pesez ses bagages ensemble, puis collez une étiquette sur chacun."/>

    <x-caisse.barre/>

    @unless($ticket)
        <form wire:submit="chercher" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 max-w-2xl">
            <label for="recherche" class="block text-sm font-semibold text-gray-800 mb-2">Passager</label>
            <input id="recherche" wire:model.live.debounce.400ms="recherche" type="text" autocomplete="off" autofocus placeholder="N° de ticket, nom ou téléphone" class="{{ $champ }} py-2.5">
            <ul class="mt-3 divide-y divide-gray-100">
                @forelse($resultats as $t)
                    <li wire:key="billet-{{ $t->id }}">
                        <button type="button" wire:click="choisir({{ $t->id }})" class="w-full flex items-center justify-between gap-4 px-2 py-3 text-left text-sm hover:bg-gray-50 rounded-lg">
                            <span class="text-gray-800 font-medium">{{ $personne($t)?->name }}<span class="block text-xs font-normal text-gray-500">{{ $t->numero_ticket }}{{ $t->numero_chaise ? ', siège '.$t->numero_chaise : '' }}</span></span>
                            <span class="text-gray-600 text-right">{{ $trajet($t) }}</span>
                        </button>
                    </li>
                @empty
                    @if(mb_strlen(trim($recherche)) >= 3)<li class="px-2 py-6 text-center text-sm text-gray-500">Aucun billet payé ne correspond pour un départ de votre gare.</li>@endif
                @endforelse
            </ul>
        </form>
    @else
        <form wire:submit="enregistrer({{ $tarif['montant'] }})" class="grid lg:grid-cols-3 gap-6 items-start">
            <div class="lg:col-span-2 space-y-6">
                <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm"><p class="font-semibold text-gray-900">{{ $personne($ticket)?->name }}</p><p class="text-gray-600">{{ $trajet($ticket) }}</p><p class="text-gray-500">{{ $ticket->numero_ticket }}{{ $ticket->numero_chaise ? ', siège '.$ticket->numero_chaise : '' }}</p></div>
                    <button type="button" wire:click="changer" class="text-sm font-medium text-blue-600 hover:text-blue-800">Changer de passager</button>
                </section>

                <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3">
                    <h2 class="text-sm font-semibold text-gray-800">{{ count($descriptions) }} bagage{{ count($descriptions) > 1 ? 's' : '' }}</h2>
                    @foreach($descriptions as $i => $d)
                        <div wire:key="piece-{{ $i }}" class="flex items-center gap-3">
                            <span class="w-6 text-sm text-gray-500 tabular-nums text-right">{{ $i + 1 }}</span>
                            <input type="text" wire:model="descriptions.{{ $i }}" maxlength="120" aria-label="Bagage {{ $i + 1 }}" placeholder="Ex. valise noire (facultatif)" class="{{ $champ }}">
                            @if(count($descriptions) > 1)<button type="button" wire:click="enlever({{ $i }})" aria-label="Enlever le bagage {{ $i + 1 }}" class="p-2 text-gray-400 hover:text-red-600"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>@endif
                        </div>
                    @endforeach
                    <button type="button" wire:click="ajouter" class="text-sm font-medium text-blue-600 hover:text-blue-800">Ajouter un bagage</button>
                </section>
            </div>

            <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4 lg:sticky lg:top-0">
                <x-colis.champ nom="poids" libelle="Poids total en kg" inputmode="decimal" placeholder="23,5" autofocus wire:model.live.debounce.400ms="poids"/>
                <dl class="space-y-1 text-sm text-gray-600">
                    <div class="flex justify-between"><dt>Franchise du billet</dt><dd class="tabular-nums">{{ $kg($tarif['franchise']) }}</dd></div>
                    @if($tarif['deja'] > 0)<div class="flex justify-between"><dt>Déjà enregistré</dt><dd class="tabular-nums">{{ $kg($tarif['deja']) }}</dd></div>@endif
                    @if($tarif['facture'] > 0)<div class="flex justify-between"><dt>En plus, à {{ $fcfa($tarif['prix_kg']) }} le kg</dt><dd class="tabular-nums">{{ $kg($tarif['facture']) }}</dd></div>@endif
                </dl>
                <div class="border-t border-gray-100 pt-4">
                    <p class="text-sm text-gray-600">Supplément à encaisser</p>
                    <p class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $pese ? $fcfa($tarif['montant']) : 'À calculer' }}</p>
                </div>
                @if($tarif['montant'] > 0 && ! $caisseOuverte)
                    <p class="text-sm text-amber-800"><a href="{{ route('panel.compagnie.caisse') }}" class="font-semibold underline">Ouvrez votre caisse</a> pour encaisser.</p>
                @endif
                <button type="submit" @disabled($tarif['montant'] > 0 && ! $caisseOuverte) wire:loading.attr="disabled" wire:target="enregistrer,poids" class="w-full px-4 py-3 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">{{ $tarif['montant'] > 0 ? 'Encaisser et imprimer' : 'Enregistrer et imprimer' }}</button>
            </section>
        </form>
    @endunless
</div>
