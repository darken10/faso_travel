@props(['couleur' => 'blue'])
{{--
    Champ de choix avec recherche. S'emploie autour d'un <select> ordinaire, options et wire:model compris :

        <x-form.choix-cherchable><select wire:model="gare_id">…</select></x-form.choix-cherchable>

    À prendre dès que la liste dépend des données (gares, villes, trajets, véhicules, personnes…).
    Un <select> simple suffit pour trois ou quatre valeurs fixes.
--}}
<div x-data="choixCherchable" {{ $attributes->merge(['class' => 'relative [&>select]:sr-only']) }}
     x-on:choix-a-relire.window="relire()"
     x-on:change="relire()"
     x-on:focusin="if ($event.target === champ) $refs.bouton.focus()"
     x-on:focusout="if ($event.relatedTarget && !$root.contains($event.relatedTarget)) fermer(false)"
     x-on:pointerdown.window="if (!$root.contains($event.target)) fermer(false)"
     x-on:resize.window="placer()"
     x-on:scroll.window.capture="placer()"
     x-on:keydown.escape="if (ouvert) { $event.stopPropagation(); fermer() }">
    {{ $slot }}
    <div wire:ignore x-id="['choix']">
        <button type="button" x-ref="bouton" x-on:click="ouvert ? fermer() : ouvrir()" x-on:keydown="frappe($event)" :disabled="desactive"
                aria-haspopup="listbox" :aria-expanded="ouvert" :aria-label="nom + ' : ' + libelle"
                @class([
                    'w-full flex items-center justify-between gap-2 px-3 py-2 text-left text-sm bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 disabled:bg-gray-50 disabled:text-gray-400 disabled:cursor-not-allowed',
                    'focus:ring-blue-400' => $couleur === 'blue',
                    'focus:ring-amber-400' => $couleur === 'amber',
                ])>
            <span class="truncate" :class="valeur === '' ? 'text-gray-500' : 'text-gray-900'" x-text="libelle || ' '">&nbsp;</span>
            <svg class="w-4 h-4 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4M8 15l4 4 4-4"/></svg>
        </button>
        <div x-ref="panneau" x-show="ouvert" x-cloak popover="manual" class="fixed m-0 p-0 z-50 bg-white border border-gray-200 rounded-lg shadow-xl overflow-hidden">
            <div class="p-2 border-b border-gray-100">
                <input type="text" x-ref="saisie" x-model="recherche" x-on:input.stop="actif = 0" x-on:change.stop
                       x-on:keydown.arrow-down.prevent="deplacer(1)" x-on:keydown.arrow-up.prevent="deplacer(-1)"
                       x-on:keydown.enter.prevent="choisir(visibles[actif])" x-on:keydown.tab="fermer()"
                       role="combobox" aria-autocomplete="list" aria-expanded="true" :aria-controls="$id('choix')"
                       :aria-activedescendant="visibles.length ? $id('choix', actif) : null" :aria-label="'Rechercher, ' + nom"
                       placeholder="Rechercher…" autocomplete="off" spellcheck="false"
                       class="w-full px-3 py-2 text-sm text-gray-900 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
            <ul x-ref="liste" role="listbox" :id="$id('choix')" class="overflow-y-auto py-1">
                <template x-for="(option, i) in visibles" :key="option.valeur">
                    <li role="option" :id="$id('choix', i)" :aria-selected="i === actif" x-on:click="choisir(option)" x-on:mousemove="actif = i"
                        class="flex items-center justify-between gap-2 px-3 py-2 text-sm cursor-pointer" :class="i === actif ? 'bg-blue-50 text-blue-800' : 'text-gray-800'">
                        <span x-text="option.libelle" :class="option.valeur === '' && 'text-gray-500'"></span>
                        <svg x-show="option.valeur === valeur && valeur !== ''" class="w-4 h-4 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    </li>
                </template>
            </ul>
            <p x-show="!trouvees.length" class="px-3 py-3 text-sm text-gray-600" role="status">Aucun résultat. Vérifiez l'orthographe.</p>
            <p x-show="trouvees.length > visibles.length" class="px-3 py-2 text-xs text-gray-600 border-t border-gray-100" x-text="(trouvees.length - visibles.length) + ' autres résultats. Précisez la recherche.'"></p>
        </div>
    </div>
</div>
