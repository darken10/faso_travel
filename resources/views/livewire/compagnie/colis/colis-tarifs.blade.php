@php $fcfa = fn (int $n): string => number_format($n, 0, ',', ' ').' F'; @endphp
<div>
    <x-colis.titre titre="Tarifs des colis" texte="Le guichetier choisit une catégorie, l'application calcule le prix."/>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200"><tr>
                    <th class="text-left px-5 py-3 font-semibold text-gray-600">Catégorie</th><th class="text-right px-5 py-3 font-semibold text-gray-600">Prix</th><th class="text-left px-5 py-3 font-semibold text-gray-600">Objet de valeur</th><th></th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tarifs as $t)
                        <tr wire:key="tarif-{{ $t->id }}" class="{{ $t->actif ? '' : 'text-gray-400' }}">
                            <td class="px-5 py-3 font-medium">{{ $t->nom }}@unless($t->actif) <x-panel.badge size="xs">Retiré</x-panel.badge>@endunless</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ $fcfa($t->prix) }}</td>
                            <td class="px-5 py-3">{{ $t->pourcentage_applicable ? 'Passe au pourcentage' : 'Garde ce prix' }}</td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="modifier({{ $t->id }})" class="font-medium text-blue-600 hover:text-blue-800">Modifier</button>
                                <button type="button" wire:click="basculer({{ $t->id }})" class="ml-3 text-gray-500 hover:text-gray-800">{{ $t->actif ? 'Retirer' : 'Remettre' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-10 text-center text-gray-500">Aucune catégorie. Ajoutez par exemple « Téléphone », « Sac ou bagage », « Carton » et « Moto ».</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="space-y-6">
            <form wire:submit="enregistrer" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-800">{{ $edite ? 'Modifier la catégorie' : 'Ajouter une catégorie' }}</h2>
                <x-colis.champ nom="nom" libelle="Catégorie" placeholder="Téléphone" wire:model="nom"/>
                <x-colis.champ nom="prix" libelle="Prix en F" type="number" min="1" wire:model="prix"/>
                <label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="pourcentage_applicable" class="mt-0.5 rounded border-gray-300 text-blue-600"> Passer au pourcentage si l'objet a beaucoup de valeur</label>
                <div class="flex gap-3">
                    @if($edite)<button type="button" wire:click="annulerEdition" class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg">Annuler</button>@endif
                    <button type="submit" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">{{ $edite ? 'Enregistrer' : 'Ajouter' }}</button>
                </div>
            </form>

            <form wire:submit="enregistrerRegle" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-800">Objets de valeur</h2>
                <x-colis.champ nom="seuil" libelle="Valeur déclarée à partir de laquelle le pourcentage s'applique, en F" type="number" min="0" aide="0 : jamais de pourcentage." wire:model="seuil"/>
                <x-colis.champ nom="pourcentage" libelle="Pourcentage de la valeur" type="number" step="0.1" min="0.1" max="100" wire:model="pourcentage"/>
                <label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="prixLibre" class="mt-0.5 rounded border-gray-300 text-blue-600"> Le guichetier peut changer le prix calculé</label>
                <button type="submit" class="w-full px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Enregistrer la règle</button>
            </form>
        </div>
    </div>
</div>
