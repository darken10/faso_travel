@php
    use App\Enums\StatutColis;
    use App\Helper\Telephone;
    $champ = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
    $bouton = 'w-full px-4 py-2.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-60';
@endphp

<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <a href="{{ route('panel.compagnie.colis') }}" class="text-sm text-blue-600 hover:text-blue-800">Tous les colis</a>
            <div class="flex items-center gap-3 mt-1">
                <h1 class="text-xl font-semibold text-gray-800">Colis {{ $colis->codeLisible() }}</h1>
                <x-panel.badge :color="$colis->statut->couleur()">{{ $colis->statut->label() }}</x-panel.badge>
            </div>
            <p class="text-sm text-gray-500">{{ $colis->trajet() }}, {{ $colis->gareArrivee?->name }}</p>
        </div>
        @if($peutImprimer)
            {{-- Après l'enregistrement, l'impression part toute seule : une page pour le client, une pour le colis. --}}
            <div x-data="{
                    imprimer() {
                        const cadre = document.createElement('iframe');
                        cadre.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
                        cadre.onload = () => setTimeout(() => {
                            try { cadre.contentWindow.focus(); cadre.contentWindow.print(); } catch (e) { window.open(cadre.src, '_blank'); }
                        }, 300);
                        cadre.src = @js(route('panel.compagnie.colis.print', $colis, false));
                        document.body.appendChild(cadre);
                    }
                }" @if(session('imprimer_colis')) x-init="imprimer()" @endif>
                <button type="button" @click="imprimer()" class="inline-flex items-center gap-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold px-4 py-2.5 rounded-lg shadow-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Imprimer le ticket et l'étiquette
                </button>
            </div>
        @endif
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <dl class="grid sm:grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-gray-500">Expéditeur</dt><dd class="font-medium text-gray-800">{{ $colis->expediteur_nom }}<br><span class="font-normal">{{ Telephone::afficher($colis->expediteur_telephone) }}</span>@if($colis->expediteur_piece_numero && $peutImprimer)<br><span class="font-normal">{{ $colis->expediteur_piece_type?->label() }} {{ $colis->expediteur_piece_numero }}</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Destinataire</dt><dd class="font-medium text-gray-800">{{ $colis->destinataire_nom }}<br><span class="font-normal">{{ Telephone::afficher($colis->destinataire_telephone) }}</span></dd></div>
                    <div><dt class="text-gray-500">Contenu</dt><dd class="text-gray-800 whitespace-pre-line">{{ $colis->description }}</dd>@if($colis->nature || $colis->poids)<dd class="text-gray-500">{{ collect([$colis->nature, $colis->poids ? str_replace('.', ',', (string) $colis->poids).' kg' : null])->filter()->implode(', ') }}</dd>@endif</div>
                    <div><dt class="text-gray-500">Prix encaissé</dt><dd class="font-semibold text-gray-800">{{ number_format($colis->montant, 0, ',', ' ') }} F @if($colis->valeur_declaree)<br><span class="font-normal text-gray-500">Valeur déclarée : {{ number_format($colis->valeur_declaree, 0, ',', ' ') }} F</span>@endif @if($colis->prix_calcule && $colis->prix_calcule !== $colis->montant)<br><span class="font-normal text-amber-700">Prix du tarif : {{ number_format($colis->prix_calcule, 0, ',', ' ') }} F</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Départ</dt><dd class="text-gray-800">{{ $colis->gareDepart?->name }}</dd></div>
                    <div><dt class="text-gray-500">À retirer à</dt><dd class="text-gray-800">{{ $colis->gareArrivee?->name }}</dd></div>
                    @if(in_array($colis->statut, [StatutColis::Transit, StatutColis::Manquant, StatutColis::Perdu], true))
                        <div><dt class="text-gray-500">{{ $colis->statut === StatutColis::Transit ? 'Se trouve à' : 'Vu pour la dernière fois à' }}</dt><dd class="text-gray-800">{{ $colis->gareActuelle?->name }}</dd></div>
                    @endif
                    @if($colis->envoi)
                        <div><dt class="text-gray-500">Envoi</dt><dd><a class="text-blue-600 hover:text-blue-800" href="{{ route('panel.compagnie.colis.envoi', $colis->envoi) }}">{{ $colis->envoi->numero() }}</a> <span class="text-gray-800">{{ $colis->envoi->transport() }}</span></dd></div>
                    @endif
                    @if($colis->retire_par)
                        <div><dt class="text-gray-500">Remis à</dt><dd class="text-gray-800">{{ $colis->retire_par }}@if($colis->frais_garde)<br><span class="text-gray-500">{{ number_format($colis->frais_garde, 0, ',', ' ') }} F de garde payés</span>@endif</dd></div>
                    @endif
                </dl>
            </div>

            @if($colis->piece && $peutRemettre)
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                    <h2 class="text-sm font-semibold text-gray-800 mb-4">Pièce d'identité relevée au retrait</h2>
                    <dl class="grid sm:grid-cols-2 gap-4 text-sm">
                        @foreach([
                            'Pièce' => trim($colis->piece->type->label().' '.$colis->piece->numero),
                            'Titulaire' => trim($colis->piece->prenoms.' '.$colis->piece->nom),
                            'Naissance' => collect([$colis->piece->date_naissance?->format('d/m/Y'), $colis->piece->lieu_naissance])->filter()->implode(' à '),
                            'Délivrée le' => $colis->piece->date_delivrance?->format('d/m/Y'),
                            'Expire le' => $colis->piece->date_expiration?->format('d/m/Y'),
                        ] as $titre => $valeur)
                            @if($valeur)<div><dt class="text-gray-500">{{ $titre }}</dt><dd class="text-gray-800">{{ $valeur }}</dd></div>@endif
                        @endforeach
                    </dl>
                    @if($colis->piece->photo_recto || $colis->piece->photo_verso)
                        {{-- Un lien, pas une image : l'ouvrir est un acte volontaire, inscrit au journal. --}}
                        <div class="flex gap-4 mt-4 text-sm">
                            @foreach(['recto', 'verso'] as $face)
                                @if($colis->piece->{'photo_'.$face})
                                    <a href="{{ route('panel.compagnie.colis.piece', [$colis, $face]) }}" target="_blank" rel="noopener" class="font-medium text-blue-600 hover:text-blue-800">Voir la photo du {{ $face }}</a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h2 class="text-sm font-semibold text-gray-800 mb-4">Historique</h2>
                <ol class="space-y-4">
                    @foreach($colis->evenements as $e)
                        <li class="flex gap-3 text-sm">
                            <span class="mt-1.5 w-2 h-2 rounded-full shrink-0 {{ $loop->last ? 'bg-blue-600' : 'bg-gray-300' }}"></span>
                            <div>
                                <div class="font-medium text-gray-800">{{ $e->statut->label() }}</div>
                                <div class="text-gray-500">{{ $e->created_at->format('d/m/Y à H:i') }}{{ $e->gare ? ', '.$e->gare->name : '' }}, par {{ $e->user?->name ?? 'un compte supprimé' }}</div>
                                @if($e->note)<div class="text-gray-600">{{ $e->note }}</div>@endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>

            @if(in_array($colis->statut, [StatutColis::Arrive, StatutColis::Retire], true))
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h2 class="text-sm font-semibold text-gray-800">Messages aux clients</h2>
                        @if($colis->statut === StatutColis::Arrive && $colis->messages->contains(fn ($m) => in_array($m->statut, ['echec', 'en_attente', 'en_cours'], true)))
                            <button type="button" wire:click="renvoyerMessages" wire:loading.attr="disabled" class="text-sm font-medium text-blue-600 hover:text-blue-800 disabled:opacity-60">Renvoyer ceux qui manquent</button>
                        @endif
                    </div>
                    <ul class="space-y-3 text-sm">
                        @forelse($colis->messages as $m)
                            <li class="flex items-start justify-between gap-3">
                                <div>
                                    <div class="text-gray-800">{{ $m->canal === 'whatsapp' ? 'WhatsApp' : 'SMS' }} {{ $m->role === 'destinataire' ? 'au destinataire' : 'à l\'expéditeur' }}, {{ $m->evenementLisible() }}</div>
                                    <div class="text-xs text-gray-500">{{ Telephone::afficher($m->telephone) }}</div>
                                    @if($m->erreur)<div class="text-xs text-red-600">{{ $m->erreur }}</div>@endif
                                </div>
                                <x-panel.badge :color="['soumis' => 'blue', 'envoye' => 'blue', 'remis' => 'green', 'echec' => 'red'][$m->statut] ?? 'gray'" size="xs">{{ ['soumis' => 'Transmis', 'envoye' => 'Envoyé', 'remis' => 'Reçu', 'echec' => 'Échec'][$m->statut] ?? 'En attente' }}</x-panel.badge>
                            </li>
                        @empty
                            <li class="text-gray-500">Personne n'est encore prévenu. L'envoi groupé se fait dans « Colis à retirer ».</li>
                        @endforelse
                    </ul>
                </div>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-5">
            @if($colis->statut === StatutColis::Arrive && $peutRemettre)
                <form wire:submit="remettre({{ $garde['montant'] }})" class="space-y-3">
                    <h2 class="text-sm font-semibold text-gray-800">Remettre le colis</h2>
                    <div>
                        <label for="retire_par" class="block text-sm font-medium text-gray-700 mb-1">Personne qui retire</label>
                        <input id="retire_par" wire:model="retire_par" type="text" class="{{ $champ }}">
                        @error('retire_par') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    @unless($sansCode)
                        <div>
                            <label for="code_retrait" class="block text-sm font-medium text-gray-700 mb-1">Code de retrait</label>
                            <input id="code_retrait" wire:model="code_retrait" type="text" inputmode="numeric" maxlength="6" autocomplete="off" class="{{ $champ }} tabular-nums">
                            @error('code_retrait') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    @endunless
                    <button type="button" wire:click="$toggle('sansCode')" class="text-sm text-blue-600 hover:text-blue-800">{{ $sansCode ? 'Utiliser le code de retrait' : 'Le client n\'a pas le code' }}</button>

                    @include('livewire.compagnie.colis.piece-form', ['numeroExige' => $sansCode || $pieceObligatoire])

                    @if($garde['montant'] > 0)
                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                            <p class="font-semibold">{{ number_format($garde['montant'], 0, ',', ' ') }} F de garde à encaisser</p>
                            <p>{{ $garde['jours'] }} jour{{ $garde['jours'] > 1 ? 's' : '' }} à {{ number_format($garde['prix_jour'], 0, ',', ' ') }} F, arrivé le {{ $colis->arrive_at->format('d/m/Y') }}.</p>
                            @if(! $caisseOuverte && ! $caisseRequise)<p class="mt-1">Cette somme s'encaisse dans une caisse ouverte, au guichet.</p>@endif
                        </div>
                    @endif
                    @if($caisseRequise)<p class="text-sm text-amber-800"><a href="{{ route('panel.compagnie.caisse') }}" class="font-semibold underline">Ouvrez votre caisse</a> pour remettre ce colis : la remise figure sur votre bordereau.</p>@endif
                    <button type="submit" wire:loading.attr="disabled" wire:target="remettre,photo_recto,photo_verso" @disabled($caisseRequise || ($garde['montant'] > 0 && ! $caisseOuverte)) class="{{ $bouton }}">{{ $garde['montant'] > 0 ? 'Encaisser '.number_format($garde['montant'], 0, ',', ' ').' F et remettre' : 'Remettre le colis' }}</button>
                </form>
                @if($garde['montant'] > 0 && $peutGererLitige)
                    <x-colis.litige nom="garde" :ouvert="$formulaire" action="offrirGarde" libelle="Offrir la garde" valider="Offrir la garde" question="Pourquoi la garde est-elle offerte ?"/>
                @endif
            @else
                <p class="text-sm text-gray-600">{{ match($colis->statut) {
                    StatutColis::Enregistre => 'Ce colis attend son départ. L\'agent le scanne quand il le charge.',
                    StatutColis::Embarque => 'Ce colis est en route. L\'agent de la gare d\'arrivée le scanne au déchargement.',
                    StatutColis::Transit => 'Ce colis n\'est pas à sa gare. Il doit être chargé dans une nouvelle sortie vers '.$colis->gareArrivee?->name.'.',
                    StatutColis::Manquant => 'Ce colis était chargé mais n\'a pas été scanné à l\'arrivée. Dès qu\'un agent le scanne, il reprend son parcours.',
                    StatutColis::Perdu => 'Ce colis est déclaré perdu : '.$colis->perte?->motif,
                    StatutColis::Arrive => 'Ce colis attend son destinataire à '.$colis->gareArrivee?->name.'.',
                    StatutColis::Retire => 'Ce colis a été remis, il n\'y a plus rien à faire.',
                    StatutColis::Annule => 'Cet envoi est annulé.',
                } }}</p>
            @endif

            @if($colis->statut === StatutColis::Manquant && $peutGererLitige)
                <x-colis.litige nom="perte" :ouvert="$formulaire" action="declarerPerdu" libelle="Déclarer ce colis perdu" valider="Déclarer perdu" question="Que s'est-il passé ?" danger>
                    <x-colis.champ nom="dedommagement" libelle="Dédommagement du client en F" type="number" min="0" inputmode="numeric" :aide="$plafond ? 'Au plus '.number_format($plafond, 0, ',', ' ').' F : valeur déclarée et prix de l\'envoi. 0 si rien n\'est dû.' : '0 si rien n\'est dû.'" wire:model="dedommagement"/>
                </x-colis.litige>
            @endif

            @if($colis->perte)
                <div class="border-t border-gray-100 pt-5 space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3"><span class="text-gray-600">Dédommagement</span><span class="text-lg font-semibold text-gray-900 tabular-nums">{{ number_format($colis->perte->montant, 0, ',', ' ') }} F</span></div>
                    <p class="text-gray-500">Décidé par {{ $colis->perte->decidePar?->name ?? 'un compte supprimé' }} le {{ $colis->perte->created_at->format('d/m/Y') }}.</p>
                    @if($colis->perte->paye_at)
                        <p class="text-gray-800">Versé à {{ $colis->perte->beneficiaire }} le {{ $colis->perte->paye_at->format('d/m/Y à H:i') }} par {{ $colis->perte->payePar?->name ?? 'un compte supprimé' }}.</p>
                        @if($peutVerser)<x-edition.actions type="dedommagement" :parametres="['id' => $colis->perte->id]"/>@endif
                    @elseif($colis->perte->montant > 0 && $peutVerser)
                        @if($formulaire === 'versement')
                            <form wire:submit="verserDedommagement" class="space-y-3">
                                <x-colis.champ nom="beneficiaire" libelle="Personne qui reçoit l'argent" wire:model="beneficiaire"/>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="beneficiaire_piece_type" class="block text-sm font-medium text-gray-700 mb-1">Pièce</label>
                                        <select id="beneficiaire_piece_type" wire:model="beneficiaire_piece_type" class="{{ $champ }}">@foreach(\App\Enums\TypePiece::cases() as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach</select>
                                    </div>
                                    <x-colis.champ nom="beneficiaire_piece_numero" libelle="Numéro" wire:model="beneficiaire_piece_numero"/>
                                </div>
                                @unless($caisseOuverte)<p class="text-amber-800"><a href="{{ route('panel.compagnie.caisse') }}" class="font-semibold underline">Ouvrez votre caisse</a> : l'argent en sort.</p>@endunless
                                <button type="submit" wire:loading.attr="disabled" @disabled(! $caisseOuverte) class="{{ $bouton }}">Verser {{ number_format($colis->perte->montant, 0, ',', ' ') }} F</button>
                            </form>
                        @else
                            <button type="button" wire:click="ouvrirFormulaire('versement')" class="{{ $bouton }}">Verser le dédommagement</button>
                        @endif
                    @endif
                </div>
                @if(! $colis->perte->paye_at && $peutGererLitige)
                    <x-colis.litige nom="retrouve" :ouvert="$formulaire" action="annulerPerte" libelle="Annuler la déclaration de perte" valider="Annuler la déclaration" question="Pourquoi l'annuler ?"/>
                @endif
            @endif

            @if($colis->statut === StatutColis::Enregistre)
                <div class="border-t border-gray-100 pt-5">
                    @if($showAnnulation)
                        <form wire:submit="annuler" class="space-y-3">
                            <label for="motif" class="block text-sm font-medium text-gray-700">Motif de l'annulation</label>
                            <input id="motif" wire:model="motif" type="text" class="{{ $champ }}">
                            @error('motif') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500">{{ number_format($colis->montant, 0, ',', ' ') }} F sortent de la caisse et reviennent à l'expéditeur.</p>
                            <button type="submit" class="w-full px-4 py-2.5 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg">Annuler l'envoi</button>
                        </form>
                    @else
                        <button type="button" wire:click="$set('showAnnulation', true)" class="text-sm font-medium text-red-600 hover:text-red-800">Annuler l'envoi</button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
