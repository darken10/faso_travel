@php
    use App\Models\Parc\EntretienPlan;
    use App\Services\Parc\EntretienService;
    $fiche = fn (int $id): string => route('panel.compagnie.cares.show', ['careId' => $id]);
@endphp
<div>
    <x-colis.titre titre="Entretien des cars" texte="Vidanges, pneus, révisions et papiers à prévoir, le plus pressé d'abord."/>

    @if($enPanne->isNotEmpty())
        <section class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-4 mb-6 text-sm text-amber-900">
            <h2 class="font-semibold">{{ $enPanne->count() > 1 ? $enPanne->count().' cars en panne' : 'Un car en panne' }}</h2>
            <p class="mt-1">@foreach($enPanne as $c)<a href="{{ $fiche($c->id) }}" class="underline hover:no-underline">{{ $c->immatrculation }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>
        </section>
    @endif

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <section class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-center gap-4">
                <label for="recherche" class="sr-only">Rechercher un car ou un entretien</label>
                <input id="recherche" type="search" wire:model.live.debounce.300ms="recherche" placeholder="Rechercher un car ou un entretien" class="flex-1 min-w-[12rem] px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model.live="tout" class="rounded border-gray-300 text-blue-600"> Voir aussi ce qui est à jour</label>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($echeances as $p)
                    <li wire:key="e-{{ $p->id }}"><a href="{{ $fiche($p->care_id) }}" class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 text-sm hover:bg-gray-50">
                        <span><span class="block font-medium text-gray-900">{{ $p->nom() }}</span><span class="text-gray-600">Car {{ $p->care?->immatrculation }}{{ $p->care?->numero ? ', n° '.$p->care->numero : '' }}</span></span>
                        <x-panel.badge :color="match($p->niveau()) { EntretienPlan::DEPASSE => 'red', EntretienPlan::BIENTOT => 'amber', default => 'gray' }">{{ ucfirst($p->echeance()) }}</x-panel.badge>
                    </a></li>
                @empty
                    <li class="px-5 py-12 text-center text-sm text-gray-600">
                        {{ $recherche !== '' ? 'Aucun entretien ne correspond.' : ($nombre ? 'Rien à prévoir pour le moment.' : 'Aucune échéance enregistrée. Ouvrez la fiche d\'un car pour ajouter la première.') }}
                    </li>
                @endforelse
            </ul>
        </section>

        <div class="space-y-6">
            <section class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <h2 class="text-sm font-semibold text-gray-800 px-5 py-4 border-b border-gray-100">Papiers à renouveler</h2>
                <ul class="divide-y divide-gray-100">
                    @forelse($documents as $d)
                        @php $car = $d->documentable instanceof \App\Models\Compagnie\Care; $expire = EntretienService::niveauDocument($d) === EntretienPlan::DEPASSE; @endphp
                        <li class="px-5 py-3 text-sm">
                            <a href="{{ $car ? $fiche($d->documentable->id) : route('panel.compagnie.chauffeurs.show', ['chauffeurId' => $d->documentable->id]) }}" class="font-medium text-gray-900 hover:text-blue-700">{{ $d->titre }}</a>
                            <p class="text-gray-600">{{ $car ? 'Car '.$d->documentable->immatrculation : $d->documentable->fullName() }}</p>
                            <p class="{{ $expire ? 'text-red-600' : 'text-amber-700' }}">{{ $expire ? 'Expiré depuis le' : 'Valable jusqu\'au' }} {{ $d->date_expiration->format('d/m/Y') }}</p>
                        </li>
                    @empty
                        <li class="px-5 py-8 text-center text-sm text-gray-600">Aucun papier à renouveler. Ajoutez l'assurance, la visite technique et les permis dans Documents, avec leur date d'expiration.</li>
                    @endforelse
                </ul>
            </section>
            @foreach([['Cars sans échéance', $sansSuivi], ['Compteur jamais relevé', $sansCompteur]] as [$titre, $cars])
                @if($cars->isNotEmpty())
                    <section class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm">
                        <h2 class="font-semibold text-gray-800 mb-2">{{ $titre }}</h2>
                        <p class="text-gray-600">@foreach($cars as $c)<a href="{{ $fiche($c->id) }}" class="text-blue-600 hover:text-blue-800">{{ $c->immatrculation }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>
                    </section>
                @endif
            @endforeach
        </div>
    </div>
</div>
