@php use App\Enums\StatutVoyageInstance; use App\Models\Parc\IncidentVoyage; @endphp
<div class="max-w-2xl mx-auto">
    <x-colis.titre titre="Mes départs" :texte="$chauffeur ? 'Touchez un départ pour voir les passagers ou signaler un problème.' : null"/>

    @unless($chauffeur)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-12 text-center text-sm text-gray-700">
            Votre compte n'est pas encore relié à une fiche chauffeur. Demandez à votre responsable de le faire dans Chauffeurs.
        </div>
    @endunless

    <div class="space-y-6">
        @foreach($jours as $jour => $departs)
            @php $date = \Illuminate\Support\Carbon::parse($jour); @endphp
            <section>
                <h2 class="text-sm font-semibold text-gray-700 mb-2">{{ match(true) { $date->isToday() => 'Aujourd\'hui', $date->isYesterday() => 'Hier', $date->isTomorrow() => 'Demain', default => ucfirst($date->locale('fr')->translatedFormat('l j F')) } }}</h2>
                <ul class="space-y-3">
                    @foreach($departs as $d)
                        <li><a href="{{ route('panel.compagnie.mes-departs.show', ['depart' => $d->id]) }}" class="flex items-center gap-4 bg-white rounded-xl border border-gray-200 shadow-sm p-4 hover:border-blue-300 focus:outline-none focus:ring-2 focus:ring-blue-400">
                            <span class="text-xl font-semibold text-gray-900 tabular-nums">{{ $d->heure->format('H:i') }}</span>
                            <span class="min-w-0 flex-1 text-sm">
                                <span class="block font-semibold text-gray-900">{{ $d->villeDepart()?->name }} - {{ $d->villeArrive()?->name }}</span>
                                <span class="block text-gray-600">{{ $d->gareDepart()?->name }}, car {{ $d->care?->immatrculation ?? 'non affecté' }}</span>
                                <span class="block text-gray-600">{{ $d->passagers }} passager{{ $d->passagers > 1 ? 's' : '' }}</span>
                            </span>
                            @if($d->statut === StatutVoyageInstance::ANNULE)<x-panel.badge color="red">Annulé</x-panel.badge>
                            @elseif($d->statut === StatutVoyageInstance::RETARDE)<x-panel.badge color="amber">Retard{{ $d->retard_minutes ? ' de '.IncidentVoyage::duree($d->retard_minutes) : '' }}</x-panel.badge>@endif
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        @if($chauffeur && $jours->isEmpty())
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-12 text-center text-sm text-gray-700">Aucun départ prévu dans les deux semaines.</div>
        @endif
    </div>
</div>
