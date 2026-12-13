@php use App\Enums\TypeIncident; @endphp
<div>
    <x-colis.titre titre="Incidents en route" texte="Pannes, retards et accidents signalés par les chauffeurs depuis leur téléphone.">
        <div class="inline-flex rounded-lg border border-gray-200 bg-white p-1 text-sm font-medium">
            @foreach([[0, 'En cours'], [1, 'Clos']] as [$v, $nom])
                <button type="button" wire:click="$set('clos', {{ $v ? 'true' : 'false' }})" aria-pressed="{{ (bool) $v === $clos ? 'true' : 'false' }}" class="px-4 py-1.5 rounded-md {{ (bool) $v === $clos ? 'bg-blue-600 text-white' : 'text-gray-700 hover:bg-gray-50' }}">{{ $nom }}</button>
            @endforeach
        </div>
    </x-colis.titre>

    <div class="space-y-4">
        @forelse($incidents as $i)
            @php $d = $i->voyageInstance; $gere = auth()->user()->peutOuObserve('voyage.incident.manage', $d); @endphp
            <article wire:key="i-{{ $i->id }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="text-sm space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-panel.badge :color="$i->type === TypeIncident::Retard ? 'amber' : 'red'">{{ $i->titre() }}</x-panel.badge>
                            <span class="text-gray-500">{{ $i->created_at->locale('fr')->diffForHumans() }}</span>
                        </div>
                        <p class="text-base font-semibold text-gray-900">{{ $service->trajet($d) }}</p>
                        <p class="text-gray-600">Départ du {{ $d->date->format('d/m/Y') }} à {{ $d->heure->format('H:i') }}, car {{ $i->care?->immatrculation ?? 'non affecté' }}</p>
                        @if($d->chauffer)<p class="text-gray-600">{{ $d->chauffer->fullName() }}@if($d->chauffer->telephone), <a href="tel:{{ preg_replace('/[^+\d]/', '', $d->chauffer->telephone) }}" class="text-blue-600 hover:text-blue-800">{{ $d->chauffer->telephone }}</a>@endif</p>@endif
                        @if($i->lieu)<p class="text-gray-800">Lieu : {{ $i->lieu }}</p>@endif
                        @if($i->description)<p class="text-gray-800">{{ $i->description }}</p>@endif
                        <p class="{{ $i->voyageurs_prevenus_at ? 'text-gray-500' : 'text-amber-700' }}">{{ $i->voyageurs_prevenus_at ? 'Voyageurs prévenus à '.$i->voyageurs_prevenus_at->format('H:i') : 'Les voyageurs n\'ont pas encore été prévenus' }}</p>
                        @if($i->resolu_at)<p class="text-gray-600">Clos le {{ $i->resolu_at->format('d/m/Y à H:i') }} par {{ $i->resoluPar?->name ?? 'un compte supprimé' }}{{ $i->resolution ? ' : '.$i->resolution : '' }}</p>@endif
                    </div>
                    @if(! $i->resolu_at && $gere)
                        <div class="flex flex-wrap gap-2">
                            <button type="button" wire:click="ouvrir('message', {{ $i->id }})" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 rounded-lg">Écrire aux voyageurs</button>
                            <button type="button" wire:click="ouvrir('cloture', {{ $i->id }})" class="px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Clore</button>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-14 text-center text-sm text-gray-600">{{ $clos ? 'Aucun incident clos.' : 'Aucun incident en cours.' }}</div>
        @endforelse
    </div>
    @if($incidents->hasPages())<div class="mt-6">{{ $incidents->links() }}</div>@endif

    @if($formulaire === 'message' && $choisi)
        <x-panel.fenetre titre="Écrire aux voyageurs" fermer="fermer" action="envoyer" bouton="Envoyer">
            <div><label for="texte" class="block text-sm font-medium text-gray-700 mb-1">Message</label>
                <textarea id="texte" wire:model="texte" rows="5" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" placeholder="Un car de remplacement arrive à 11 h."></textarea>
                @error('texte') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                <p class="text-xs text-gray-600 mt-1">Envoyé dans l'application et par e-mail à ceux qui ont acheté un billet pour ce départ.</p></div>
        </x-panel.fenetre>
    @elseif($formulaire === 'cloture' && $choisi)
        <x-panel.fenetre titre="Clore l'incident" fermer="fermer" action="clore" bouton="Clore">
            <div><label for="texte" class="block text-sm font-medium text-gray-700 mb-1">Comment ça s'est terminé (facultatif)</label>
                <textarea id="texte" wire:model="texte" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"></textarea></div>
            @if($enPanne)<label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="enService" class="mt-0.5 rounded border-gray-300 text-blue-600"> Le car {{ $choisi->care->immatrculation }} est réparé, le remettre en service</label>@endif
        </x-panel.fenetre>
    @endif
</div>
