@php $fcfa = fn (int $n): string => number_format($n, 0, ',', ' ').' F'; @endphp
<div class="max-w-5xl">
    <x-colis.titre titre="Enregistrer un colis" texte="À la validation, le ticket du client et l'étiquette à coller sur le colis s'impriment l'un après l'autre."/>

    @unless($caisseOuverte)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
            <span>Votre caisse est fermée. Ouvrez-la pour encaisser un colis.</span>
            <a href="{{ route('panel.compagnie.caisse') }}" class="font-semibold underline">Ouvrir ma caisse</a>
        </div>
    @endunless

    <form wire:submit="enregistrer" class="grid lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6">
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 grid sm:grid-cols-2 gap-4">
                <x-colis.choix-gare nom="gare_depart_id" libelle="Gare de départ" :villes="$villes" wire:model="gare_depart_id"/>
                <x-colis.choix-gare nom="gare_arrivee_id" libelle="Gare d'arrivée exacte" :villes="$villes" wire:model="gare_arrivee_id"/>
            </section>

            <div class="grid sm:grid-cols-2 gap-6 items-start">
                <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                    <h2 class="text-sm font-semibold text-gray-800">Expéditeur</h2>
                    <x-colis.champ nom="expediteur_telephone" libelle="Téléphone" type="tel" placeholder="70 12 34 56" aide="Commencez par le numéro : un client déjà venu se remplit tout seul." wire:model.live.debounce.500ms="expediteur_telephone"/>
                    <x-colis.champ nom="expediteur_nom" libelle="Nom et prénoms" wire:model="expediteur_nom"/>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="expediteur_piece_type" class="block text-sm font-medium text-gray-700 mb-1">Pièce</label>
                            <select id="expediteur_piece_type" wire:model="expediteur_piece_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                                @foreach(\App\Enums\TypePiece::cases() as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach
                            </select>
                        </div>
                        <x-colis.champ nom="expediteur_piece_numero" :libelle="'Numéro'.($pieceObligatoire ? '' : ' (facultatif)')" placeholder="B1234567" wire:model="expediteur_piece_numero"/>
                    </div>
                </section>
                <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                    <h2 class="text-sm font-semibold text-gray-800">Destinataire</h2>
                    @if($habituels->isNotEmpty())
                        <div>
                            <p class="text-sm text-gray-600 mb-2">Cet expéditeur envoie souvent à :</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach($habituels as $h)
                                    <button type="button" wire:key="habituel-{{ $loop->index }}" wire:click="choisirDestinataire({{ $loop->index }})" class="px-3 py-2 text-sm text-left border border-gray-200 rounded-lg text-gray-800 hover:bg-blue-50 hover:border-blue-300">{{ $h['nom'] }}<span class="text-gray-500">, {{ $h['ville'] }}</span></button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <x-colis.champ nom="destinataire_telephone" libelle="Téléphone" type="tel" placeholder="70 12 34 56" aide="Il reçoit ici le message d'arrivée et son code de retrait." wire:model.live.debounce.500ms="destinataire_telephone"/>
                    <x-colis.champ nom="destinataire_nom" libelle="Nom et prénoms" wire:model="destinataire_nom"/>
                </section>
            </div>

            <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description du colis</label>
                <textarea id="description" wire:model="description" rows="3" maxlength="1000" placeholder="Ex. un carton scotché, vêtements et chaussures, fragile" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"></textarea>
                @error('description') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </section>
        </div>

        <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4 lg:sticky lg:top-0">
            <h2 class="text-sm font-semibold text-gray-800">Prix de l'envoi</h2>
            @if($tarifs->isNotEmpty())
                <div>
                    <label for="colis_tarif_id" class="block text-sm font-medium text-gray-700 mb-1">Catégorie</label>
                    <x-form.choix-cherchable>
                        <select id="colis_tarif_id" wire:model.live="colis_tarif_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                            <option value="">Choisir une catégorie</option>
                            @foreach($tarifs as $t)<option value="{{ $t->id }}">{{ $t->nom }}, {{ $fcfa($t->prix) }}</option>@endforeach
                        </select>
                    </x-form.choix-cherchable>
                    @error('colis_tarif_id') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            @endif
            <x-colis.champ nom="valeur_declaree" libelle="Valeur déclarée en F" type="number" min="1" inputmode="numeric" aide="Obligatoire : c'est la base du dédommagement en cas de perte." wire:model.live.debounce.400ms="valeur_declaree"/>
            <x-colis.champ nom="poids" libelle="Poids en kg (facultatif)" type="number" step="0.1" min="0" wire:model="poids"/>

            @if($tarifs->isEmpty())
                <x-colis.champ nom="montant" libelle="Prix en F" type="number" min="1" inputmode="numeric" aide="Votre compagnie n'a pas encore de tarif : le prix se saisit à la main." wire:model="montant"/>
            @else
                <div class="border-t border-gray-100 pt-4">
                    <p class="text-sm text-gray-600">À encaisser</p>
                    <p class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $prix !== null ? $fcfa($prixLibre && ctype_digit($montant) && (int) $montant > 0 ? (int) $montant : $prix) : 'À calculer' }}</p>
                    @if($auPourcentage)<p class="text-xs text-gray-500">{{ str_replace('.', ',', (string) $regle['pourcentage']) }} % de la valeur, au-delà de {{ $fcfa($regle['seuil']) }}.</p>@endif
                </div>
                @if($prixLibre)<x-colis.champ nom="montant" libelle="Autre prix en F (facultatif)" type="number" min="1" inputmode="numeric" wire:model.live.debounce.400ms="montant"/>@endif
            @endif

            <button type="submit" @disabled(! $caisseOuverte) wire:loading.attr="disabled" wire:target="enregistrer" class="w-full px-4 py-3 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60">Encaisser et imprimer</button>
            <p class="text-xs text-gray-500">Payé en espèces, ajouté à votre caisse.</p>
        </section>
    </form>
</div>
