@if($actionEnCours === 'rejet')
    <x-edition.fenetre-decision titre="Rejeter le bordereau" :avec-montant="false" libelle-note="Ce que le guichetier doit corriger" aide-note="Il reçoit ce message et présente un bordereau corrigé." bouton="Rejeter" danger />
@elseif($actionEnCours === 'correction')
    <x-edition.fenetre-decision titre="Corriger le bordereau" libelle-montant="Montant déclaré (F CFA)" libelle-note="Ce que vous avez corrigé" bouton="Présenter de nouveau">
        <x-slot:apres-montant>
            <div>
                <label for="decision-ecart" class="block text-sm font-medium text-gray-700 mb-1">Motif de l'écart</label>
                <textarea id="decision-ecart" wire:model="motifEcart" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none"></textarea>
                <p class="text-xs text-gray-500 mt-1">Obligatoire si ce montant n'est pas celui attendu. Il est imprimé sur le bordereau.</p>
            </div>
        </x-slot:apres-montant>
    </x-edition.fenetre-decision>
@elseif($actionEnCours === 'comptabilisation')
    <x-edition.fenetre-decision titre="Valider en comptabilité" aide-note="Obligatoire si le montant compté est différent." bouton="Valider" />
@elseif($actionEnCours === 'reception')
    <x-edition.fenetre-decision titre="Valider le versement" aide-note="Obligatoire si le montant compté est différent du montant déclaré." bouton="Valider" />
@endif
