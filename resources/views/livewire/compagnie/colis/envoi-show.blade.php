@php use App\Enums\StatutEnvoiColis; $enCours = $envoi->statut !== StatutEnvoiColis::Pointe; $fin = $auDepart ? 'Terminer la sortie' : 'Terminer le pointage'; @endphp
{{-- Suit en direct les scans faits au téléphone. --}}
<div @if($enCours) wire:poll.10s @endif>
    <a href="{{ route($auDepart ? 'panel.compagnie.colis.sorties' : 'panel.compagnie.colis.arrivees') }}" class="text-sm text-blue-600 hover:text-blue-800">{{ $auDepart ? 'Départs de colis' : 'Arrivées de colis' }}</a>
    <div class="mt-1">
        <x-colis.titre :titre="$envoi->numero().', '.$envoi->gareDepart?->ville?->name.' vers '.$envoi->gareArrivee?->ville?->name" :texte="$envoi->gareDepart?->name.' vers '.$envoi->gareArrivee?->name.'. '.$envoi->transport().'.'">
            <x-panel.badge :color="$envoi->statut->couleur()">{{ $envoi->statut->label() }}</x-panel.badge>
        </x-colis.titre>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse($envoi->lignes as $l)
                    <li wire:key="ligne-{{ $l->id }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                        <div class="min-w-0">
                            <a href="{{ route('panel.compagnie.colis.show', $l->colis) }}" class="font-semibold text-blue-600 hover:text-blue-800">{{ $l->colis->codeLisible() }}</a>
                            <div class="text-gray-600 truncate">{{ $l->colis->destinataire_nom }}, {{ Str::limit($l->colis->description, 60) }}</div>
                            @if($l->colis->gare_arrivee_id !== $envoi->gare_arrivee_id)<div class="text-xs text-purple-700">Continue vers {{ $l->colis->gareArrivee?->ville?->name }}, {{ $l->colis->gareArrivee?->name }}</div>@endif
                        </div>
                        <div class="flex items-center gap-3 shrink-0">
                            <x-panel.badge size="xs" :color="['recu' => 'green', 'manquant' => 'red'][$l->statut] ?? 'blue'">{{ ['recu' => 'Scanné à l\'arrivée', 'manquant' => 'Manquant'][$l->statut] ?? 'Chargé' }}</x-panel.badge>
                            @if($auDepart && $peutScanner)<button type="button" wire:click="retirer({{ $l->colis_id }})" class="text-sm text-gray-500 hover:text-red-600">Retirer</button>@endif
                        </div>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-gray-500">Aucun colis scanné. Scannez les étiquettes avec l'application agent, ou saisissez un code ici.</li>
                @endforelse
            </ul>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-5">
            <div>
                <p class="text-2xl font-semibold text-gray-900 tabular-nums">{{ $auDepart ? $envoi->lignes_count : $envoi->recus_count.' sur '.$envoi->lignes_count }}</p>
                <p class="text-sm text-gray-500">{{ $auDepart ? 'colis chargés' : 'colis scannés à l\'arrivée' }}</p>
            </div>
            @if($peutScanner)
                @if($question)
                    <div class="rounded-lg bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900 space-y-3">
                        <p>{{ $question }} Le charger quand même, pour qu'il continue depuis là-bas ?</p>
                        <div class="flex gap-2">
                            <button type="button" wire:click="scanner(true)" class="px-3 py-2 font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Charger</button>
                            <button type="button" wire:click="$set('question', '')" class="px-3 py-2 font-medium text-gray-700 bg-white border border-gray-200 rounded-lg">Laisser ici</button>
                        </div>
                    </div>
                @endif
                <form wire:submit="scanner" class="space-y-2">
                    <label for="code" class="block text-sm font-medium text-gray-700">Scanner ou saisir un code</label>
                    <input id="code" wire:model="code" type="text" autocomplete="off" autofocus placeholder="BOB 482 913" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </form>
                @if($confirmerFin)
                    <div class="rounded-lg border border-gray-200 p-4 text-sm space-y-3">
                        <p class="text-gray-700">{{ $auDepart ? 'La liste ne pourra plus changer.' : ($restants > 0 ? $restants.' colis n\'ont pas été scannés. Ils seront signalés manquants à '.$envoi->gareDepart?->name.'.' : 'Tous les colis sont là.') }}</p>
                        <div class="flex gap-2">
                            <button type="button" wire:click="terminer" wire:loading.attr="disabled" class="flex-1 px-3 py-2 font-semibold text-white {{ ! $auDepart && $restants > 0 ? 'bg-red-600 hover:bg-red-700' : 'bg-blue-600 hover:bg-blue-700' }} rounded-lg">{{ $fin }}</button>
                            <button type="button" wire:click="$set('confirmerFin', false)" class="px-3 py-2 font-medium text-gray-700 bg-gray-100 rounded-lg">Continuer</button>
                        </div>
                    </div>
                @else
                    <button type="button" wire:click="$set('confirmerFin', true)" class="w-full px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">{{ $fin }}</button>
                @endif
            @endif
            <dl class="text-sm space-y-2 border-t border-gray-100 pt-4">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Préparé par</dt><dd class="text-gray-800 text-right">{{ $envoi->ouvertPar?->name }}</dd></div>
                @if($envoi->parti_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Parti le</dt><dd class="text-gray-800">{{ $envoi->parti_at->format('d/m/Y H:i') }}</dd></div>@endif
                @if($envoi->pointe_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Pointé par</dt><dd class="text-gray-800 text-right">{{ $envoi->pointePar?->name }}<br>{{ $envoi->pointe_at->format('d/m/Y H:i') }}</dd></div>@endif
            </dl>
        </div>
    </div>
</div>
