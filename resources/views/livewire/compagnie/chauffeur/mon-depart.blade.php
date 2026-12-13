@php
    use App\Enums\StatutTicket;
    use App\Enums\StatutVoyageInstance;
    use App\Enums\TypeIncident;
    $nom = fn ($t): string => (string) (($t->is_my_ticket ? $t->user?->name : $t->autre_personne?->name) ?? $t->user?->name ?? 'Passager');
    $aBord = $passagers->where('statut', StatutTicket::Valider)->count();
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
@endphp
<div class="max-w-2xl mx-auto space-y-5">
    <a href="{{ route('panel.compagnie.mes-departs') }}" class="inline-flex items-center gap-1 py-2 text-sm font-medium text-blue-600 hover:text-blue-800">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>Mes départs</a>

    <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <h1 class="text-xl font-semibold text-gray-900">{{ $depart->villeDepart()?->name }} - {{ $depart->villeArrive()?->name }}</h1>
        <p class="text-gray-700 mt-1">{{ ucfirst($depart->date->locale('fr')->translatedFormat('l j F')) }} à {{ $depart->heure->format('H:i') }}</p>
        <dl class="grid grid-cols-2 gap-4 mt-4 text-sm">
            <div><dt class="text-gray-500">Départ</dt><dd class="font-medium text-gray-900">{{ $depart->gareDepart()?->name ?? '–' }}</dd></div>
            <div><dt class="text-gray-500">Arrivée</dt><dd class="font-medium text-gray-900">{{ $depart->gareArrive()?->name ?? '–' }}</dd></div>
            <div><dt class="text-gray-500">Car</dt><dd class="font-medium text-gray-900">{{ $depart->care?->immatrculation ?? 'Non affecté' }}</dd></div>
            <div><dt class="text-gray-500">Passagers</dt><dd class="font-medium text-gray-900">{{ $aBord }} à bord sur {{ $passagers->count() }}</dd></div>
        </dl>
        @if($depart->statut === StatutVoyageInstance::ANNULE)<p class="mt-4 text-sm font-medium text-red-600">Ce départ est annulé.</p>@endif
        <div class="grid sm:grid-cols-2 gap-3 mt-5">
            @if($peutSignaler)<button type="button" wire:click="ouvrir('signaler')" class="px-4 py-3 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Signaler une panne ou un retard</button>@endif
            @if($depart->care)<button type="button" wire:click="ouvrir('compteur')" class="px-4 py-3 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 rounded-lg">Relever le compteur</button>@endif
        </div>
    </section>

    @if($incidents->isNotEmpty())
        <section class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <h2 class="text-sm font-semibold text-gray-800 px-5 py-4 border-b border-gray-100">Signalé</h2>
            <ul class="divide-y divide-gray-100">
                @foreach($incidents as $i)
                    <li class="px-5 py-3 text-sm"><p class="font-medium text-gray-900">{{ $i->titre() }}</p>
                        <p class="text-gray-600">À {{ $i->created_at->format('H:i') }}{{ $i->lieu ? ', '.$i->lieu : '' }}. {{ $i->resolu_at ? 'Clos par la gare.' : ($i->voyageurs_prevenus_at ? 'Gare et voyageurs prévenus.' : 'Gare prévenue.') }}</p></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden" x-data="{ q: '' }">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-800">Passagers</h2>
            @if($passagers->count() > 8)
                <label for="q" class="sr-only">Rechercher un passager ou un siège</label>
                <input id="q" type="search" x-model="q" placeholder="Rechercher un passager ou un siège" class="{{ $champ }} mt-3">
            @endif
        </div>
        <ul class="divide-y divide-gray-100">
            @forelse($passagers as $t)
                <li wire:key="p-{{ $t->id }}" x-show="@js(mb_strtolower($nom($t).' '.$t->numero_chaise)).includes(q.toLowerCase().trim())" class="px-5 py-3 flex items-center gap-4 text-sm">
                    <span class="w-9 h-9 shrink-0 rounded-lg bg-gray-100 flex items-center justify-center font-semibold text-gray-800 tabular-nums" aria-label="Siège {{ $t->numero_chaise ?? 'libre' }}">{{ $t->numero_chaise ?? '–' }}</span>
                    <span class="flex-1 min-w-0 truncate text-gray-900">{{ $nom($t) }}</span>
                    <x-panel.badge :color="$t->statut === StatutTicket::Valider ? 'green' : 'gray'">{{ $t->statut === StatutTicket::Valider ? 'À bord' : 'Attendu' }}</x-panel.badge>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-sm text-gray-600">Aucun billet vendu pour ce départ.</li>
            @endforelse
        </ul>
    </section>

    @if($formulaire === 'signaler')
        <x-panel.fenetre titre="Signaler un problème" fermer="fermer" action="signaler" bouton="Signaler">
            <fieldset><legend class="block text-sm font-medium text-gray-700 mb-2">Que se passe-t-il ?</legend>
                <div class="grid grid-cols-3 gap-2">
                    @foreach(TypeIncident::cases() as $c)
                        <label class="cursor-pointer"><input type="radio" wire:model="type" value="{{ $c->value }}" class="sr-only peer"><span class="block text-center px-2 py-3 text-sm font-medium border border-gray-200 rounded-lg text-gray-700 peer-checked:bg-blue-600 peer-checked:border-blue-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-blue-400">{{ $c->label() }}</span></label>
                    @endforeach
                </div></fieldset>
            <div x-show="$wire.type !== 'accident'">
                <label for="minutes" class="block text-sm font-medium text-gray-700 mb-1"><span x-text="$wire.type === 'retard' ? 'Retard estimé' : 'Retard estimé, si vous le connaissez'"></span></label>
                <select id="minutes" wire:model="minutes" class="{{ $champ }}"><option value="" x-text="$wire.type === 'retard' ? 'Choisir une durée' : 'Je ne sais pas'">Choisir une durée</option>@foreach([15, 30, 45, 60, 90, 120, 180, 240, 360] as $m)<option value="{{ $m }}">{{ \App\Models\Parc\IncidentVoyage::duree($m) }}</option>@endforeach</select>
                @error('minutes') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <x-colis.champ nom="lieu" libelle="Où êtes-vous ? (facultatif)" placeholder="Après le péage de Boromo" wire:model="lieu"/>
            <x-colis.champ nom="description" libelle="Précision pour la gare (facultatif)" placeholder="Pneu éclaté, il faut un cric" wire:model="description"/>
            <p class="text-sm text-gray-700" x-text="$wire.type === 'accident' ? 'La gare sera prévenue tout de suite. Elle écrira elle-même aux voyageurs.' : 'La gare et les voyageurs seront prévenus tout de suite.'"></p>
        </x-panel.fenetre>
    @elseif($formulaire === 'compteur')
        <x-panel.fenetre titre="Relever le compteur" fermer="fermer" action="releverCompteur">
            <x-colis.champ nom="km" libelle="Kilométrage affiché" inputmode="numeric" wire:model="km"/>
        </x-panel.fenetre>
    @endif
</div>
