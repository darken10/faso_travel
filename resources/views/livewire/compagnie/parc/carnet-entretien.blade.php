@php
    use App\Enums\NatureDepense;
    use App\Enums\TypeEntretien;
    use App\Models\Parc\EntretienPlan;
    $fcfa = fn ($n): string => number_format((int) $n, 0, ',', ' ').' F';
    $km = fn (?int $n): string => $n === null ? '–' : number_format($n, 0, ',', ' ').' km';
    $secondaire = 'px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 rounded-lg';
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
@endphp
<div class="space-y-6">
    @if($enPanne)
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-amber-900">Ce car est en panne. Il ne peut pas être affecté à un départ.</p>
            @if($peutGerer)<button type="button" wire:click="remettreEnService" class="px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Remettre en service</button>@endif
        </div>
    @endif

    <section class="bg-white border border-gray-200 rounded-xl p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-wrap gap-x-10 gap-y-4 text-sm">
                <div><p class="text-gray-500">Compteur</p><p class="text-lg font-semibold text-gray-900 tabular-nums">{{ $km($care->km_actuel) }}</p>
                    <p class="text-xs text-gray-500">{{ $care->km_releve_at ? 'relevé le '.$care->km_releve_at->format('d/m/Y') : 'jamais relevé' }}</p></div>
                <div><p class="text-gray-500">Consommation</p><p class="text-lg font-semibold text-gray-900 tabular-nums">{{ $consommation === null ? '–' : str_replace('.', ',', (string) $consommation).' L' }}</p>
                    <p class="text-xs text-gray-500">{{ $consommation === null ? 'deux pleins avec le kilométrage suffisent' : 'aux 100 km' }}</p></div>
                <div><p class="text-gray-500">Frais depuis janvier</p><p class="text-lg font-semibold text-gray-900 tabular-nums">{{ $fcfa($frais->sum()) }}</p>
                    <p class="text-xs text-gray-500">{{ $frais->map(fn ($t, $n) => (NatureDepense::tryFrom((string) $n)?->label() ?? 'Sans type').' '.$fcfa($t))->implode(', ') }}</p></div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($peutGerer)<button type="button" wire:click="ouvrir('compteur')" class="{{ $secondaire }}">Relever le compteur</button>@endif
                @if($peutDepenser)<button type="button" wire:click="ouvrir('frais')" class="{{ $secondaire }}">Ajouter un plein ou un péage</button>@endif
            </div>
        </div>
    </section>

    <section class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-800">Entretiens à échéance</h2>
            @if($peutGerer)<button type="button" wire:click="ouvrir('plan')" class="{{ $secondaire }}">Ajouter une échéance</button>@endif
        </div>
        <ul class="divide-y divide-gray-100">
            @forelse($plans as $p)
                <li wire:key="plan-{{ $p->id }}" class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <div>
                        <p class="font-medium text-gray-900">{{ $p->nom() }}</p>
                        <p class="text-gray-600">
                            Tous les {{ collect([$p->tous_les_km ? $km($p->tous_les_km) : null, $p->tous_les_mois ? $p->tous_les_mois.' mois' : null])->filter()->implode(' ou ') }},
                            fait le {{ $p->dernier_at->format('d/m/Y') }}{{ $p->dernier_km !== null ? ' à '.$km($p->dernier_km) : '' }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-panel.badge :color="match($p->niveau()) { EntretienPlan::DEPASSE => 'red', EntretienPlan::BIENTOT => 'amber', default => 'gray' }">{{ ucfirst($p->echeance()) }}</x-panel.badge>
                        @if($peutGerer)
                            <button type="button" wire:click="ouvrir('passage', {{ $p->id }})" class="py-2 font-medium text-blue-600 hover:text-blue-800">C'est fait</button>
                            <button type="button" wire:click="ouvrir('plan', {{ $p->id }})" class="py-2 text-gray-600 hover:text-gray-900">Modifier</button>
                            <button type="button" wire:click="supprimerPlan({{ $p->id }})" wire:confirm="Retirer cette échéance ?" class="py-2 text-gray-600 hover:text-red-600">Retirer</button>
                        @endif
                    </div>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-sm text-gray-600">Aucune échéance. Commencez par la vidange : l'application préviendra avant la date ou le kilométrage.</li>
            @endforelse
        </ul>
    </section>

    <section class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-800">Passages au garage</h2>
            @if($peutGerer)<button type="button" wire:click="ouvrir('passage')" class="{{ $secondaire }}">Ajouter une réparation</button>@endif
        </div>
        <ul class="divide-y divide-gray-100">
            @forelse($passages as $i)
                <li wire:key="passage-{{ $i->id }}" class="px-5 py-4 flex flex-wrap items-start justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-900">{{ $i->libelle }}</p>
                        <p class="text-gray-600">{{ collect([$i->date->format('d/m/Y'), $i->km !== null ? $km($i->km) : null, $i->garage])->filter()->implode(', ') }}</p>
                        @if($i->pieces)<p class="text-gray-600">Pièces : {{ $i->pieces }}</p>@endif
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="font-semibold text-gray-900 tabular-nums">{{ $fcfa($i->montant) }}</span>
                        @if($peutGerer)<button type="button" wire:click="annulerPassage({{ $i->id }})" wire:confirm="Annuler ce passage ? Sa dépense sera aussi effacée." class="py-2 text-gray-600 hover:text-red-600">Annuler</button>@endif
                    </div>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-sm text-gray-600">Aucun passage au garage enregistré.</li>
            @endforelse
        </ul>
        @if($passages->hasPages())<div class="px-5 py-3 border-t border-gray-100">{{ $passages->links() }}</div>@endif
    </section>

    @if($formulaire === 'plan')
        <x-panel.fenetre :titre="$planId ? 'Modifier l\'échéance' : 'Ajouter une échéance'" fermer="fermer" action="enregistrerPlan">
            <div><label for="plan-type" class="block text-sm font-medium text-gray-700 mb-1">Entretien</label>
                <x-form.choix-cherchable><select id="plan-type" wire:model="f.type" class="{{ $champ }}">@foreach(TypeEntretien::planifiables() as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach</select></x-form.choix-cherchable></div>
            <x-colis.champ nom="f.libelle" libelle="Précision (facultatif)" placeholder="Pneus avant" wire:model="f.libelle"/>
            <div class="grid grid-cols-2 gap-3">
                <x-colis.champ nom="f.tous_les_km" libelle="Tous les … km" type="number" min="100" wire:model="f.tous_les_km"/>
                <x-colis.champ nom="f.tous_les_mois" libelle="Tous les … mois" type="number" min="1" wire:model="f.tous_les_mois"/>
            </div>
            <p class="text-xs text-gray-600">Suivez le carnet du constructeur. Si vous remplissez les deux, la première échéance atteinte compte.</p>
            <div class="grid grid-cols-2 gap-3">
                <x-colis.champ nom="f.dernier_at" libelle="Fait la dernière fois le" type="date" wire:model="f.dernier_at"/>
                <x-colis.champ nom="f.dernier_km" libelle="À … km" type="number" min="0" wire:model="f.dernier_km"/>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <x-colis.champ nom="f.alerte_km" libelle="Prévenir … km avant" type="number" min="0" wire:model="f.alerte_km"/>
                <x-colis.champ nom="f.alerte_jours" libelle="Prévenir … jours avant" type="number" min="0" wire:model="f.alerte_jours"/>
            </div>
        </x-panel.fenetre>
    @elseif($formulaire === 'passage')
        <x-panel.fenetre :titre="$planId ? $f['libelle'].' : c\'est fait' : 'Ajouter une réparation'" fermer="fermer" action="enregistrerPassage">
            @unless($planId)
                <div><label for="passage-type" class="block text-sm font-medium text-gray-700 mb-1">Type</label>
                    <x-form.choix-cherchable><select id="passage-type" wire:model="f.type" class="{{ $champ }}">@foreach(TypeEntretien::cases() as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach</select></x-form.choix-cherchable></div>
            @endunless
            <x-colis.champ nom="f.libelle" libelle="Ce qui a été fait" placeholder="Remplacement de l'alternateur" wire:model="f.libelle"/>
            <div class="grid grid-cols-2 gap-3">
                <x-colis.champ nom="f.date" libelle="Date" type="date" wire:model="f.date"/>
                <x-colis.champ nom="f.km" libelle="Compteur, en km" type="number" min="0" wire:model="f.km"/>
            </div>
            <x-colis.champ nom="f.montant" libelle="Prix payé, en F" type="number" min="0" aide="Il sera ajouté aux dépenses du car. Ne le saisissez pas une seconde fois dans Dépenses." wire:model="f.montant"/>
            <x-colis.champ nom="f.garage" libelle="Garage (facultatif)" wire:model="f.garage"/>
            <x-colis.champ nom="f.pieces" libelle="Pièces changées (facultatif)" wire:model="f.pieces"/>
            @if($enPanne)<label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="f.en_service" class="mt-0.5 rounded border-gray-300 text-blue-600"> Le car est réparé, le remettre en service</label>@endif
        </x-panel.fenetre>
    @elseif($formulaire === 'frais')
        <x-panel.fenetre titre="Ajouter un plein ou un péage" fermer="fermer" action="enregistrerFrais">
            <div><label for="frais-nature" class="block text-sm font-medium text-gray-700 mb-1">Type</label>
                <select id="frais-nature" wire:model="f.nature" class="{{ $champ }}">@foreach([NatureDepense::Carburant, NatureDepense::Peage, NatureDepense::Autre] as $n)<option value="{{ $n->value }}">{{ $n->label() }}</option>@endforeach</select></div>
            <div class="grid grid-cols-2 gap-3">
                <x-colis.champ nom="f.montant" libelle="Montant, en F" type="number" min="1" wire:model="f.montant"/>
                <x-colis.champ nom="f.date" libelle="Date" type="date" wire:model="f.date"/>
            </div>
            <div class="grid grid-cols-2 gap-3" x-show="$wire.f.nature === 'carburant'">
                <x-colis.champ nom="f.litres" libelle="Litres" type="number" step="0.01" min="0" wire:model="f.litres"/>
                <x-colis.champ nom="f.km" libelle="Compteur, en km" type="number" min="0" wire:model="f.km"/>
            </div>
            <x-colis.champ nom="f.libelle" libelle="Précision (facultatif)" placeholder="Station ou poste de péage" wire:model="f.libelle"/>
        </x-panel.fenetre>
    @elseif($formulaire === 'compteur')
        <x-panel.fenetre titre="Relever le compteur" fermer="fermer" action="enregistrerCompteur">
            <x-colis.champ nom="f.km" libelle="Kilométrage affiché" type="number" min="0" aide="Vous pouvez aussi corriger un relevé faux." wire:model="f.km"/>
        </x-panel.fenetre>
    @endif
</div>
