@php
    use App\Support\Montant;
    /** @var \App\Models\Finance\BordereauVersement $bordereau */
    $caisse = $bordereau->caisse;
    // Dans un récapitulatif, les montants sont ceux présentés ce jour-là.
    $declare = $ligne->montant_declare ?? $bordereau->montant_declare;
    $recu = $ligne->montant_recu ?? $bordereau->montant_recu;
    $attendu = $ligne->montant_attendu ?? $bordereau->montant_attendu;
    $parNature = $ventes->groupBy('nature');
@endphp
<table class="faits"><tr>
    <td><div class="l">Guichetier</div><div class="v">{{ $bordereau->emetteur?->name }}</div></td>
    <td><div class="l">Gare</div><div class="v">{{ $bordereau->emetteur?->gares->pluck('name')->implode(', ') ?: 'Non précisée' }}</div></td>
    <td><div class="l">Caisse ouverte le</div><div class="v">{{ $caisse?->opened_at?->format('d/m/Y à H:i') }}</div></td>
    <td><div class="l">Caisse clôturée le</div><div class="v">{{ $caisse?->closed_at?->format('d/m/Y à H:i') }}</div></td>
</tr></table>

<h2>Versement</h2>
<table class="comptes">
    <tr><td>Fonds de caisse à l'ouverture</td><td class="droite">{{ Montant::fcfa($caisse?->montant_ouverture) }}</td></tr>
    <tr><td>Billets vendus en espèces ({{ $parNature->get('Billet', collect())->count() }})</td><td class="droite">{{ Montant::fcfa($parNature->get('Billet', collect())->sum('montant')) }}</td></tr>
    @foreach($parNature->except('Billet') as $nature => $lignes)
        <tr><td>{{ \App\Models\Finance\Caisse::NATURES[$nature] ?? $nature }} ({{ $lignes->count() }})</td><td class="droite">{{ Montant::fcfa($lignes->sum('montant')) }}</td></tr>
    @endforeach
    @if($sorties->isNotEmpty())
        <tr><td>Dédommagements versés ({{ $sorties->count() }})</td><td class="droite negatif">-{{ Montant::fcfa($sorties->sum('montant')) }}</td></tr>
    @endif
    <tr><td>Montant attendu</td><td class="droite gras">{{ Montant::fcfa($attendu) }}</td></tr>
    <tr class="total"><td>Montant déclaré par le guichetier</td><td class="droite">{{ Montant::fcfa($declare) }}</td></tr>
    <tr><td>Écart entre l'attendu et le déclaré</td><td class="droite {{ $declare < $attendu ? 'negatif' : '' }}">{{ Montant::ecart($declare - $attendu) }}</td></tr>
    @if($declare !== $attendu && $bordereau->motif_ecart)
        <tr><td colspan="2" style="background: #fffbeb;"><strong>Motif de l'écart :</strong> {{ $bordereau->motif_ecart }}</td></tr>
    @endif
    @if($recu !== null)
        <tr><td>Montant compté par l'agent financier</td><td class="droite gras">{{ Montant::fcfa($recu) }}</td></tr>
        <tr><td>Écart entre le déclaré et le compté</td><td class="droite {{ $recu < $declare ? 'negatif' : '' }}">{{ Montant::ecart($recu - $declare) }}</td></tr>
    @endif
    @if($bordereau->montant_comptabilise !== null)
        <tr><td>Montant comptabilisé</td><td class="droite gras">{{ Montant::fcfa($bordereau->montant_comptabilise) }}</td></tr>
    @endif
</table>
@foreach(array_filter([
    'Note du guichetier' => $bordereau->note_emission,
    'Note de l\'agent financier' => $ligne->note ?? $bordereau->note_reception,
    'Note de la comptabilité' => $bordereau->note_comptabilite,
]) as $libelle => $note)
    <p class="note"><strong>{{ $libelle }} :</strong> {{ $note }}</p>
@endforeach
