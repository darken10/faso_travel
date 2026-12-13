@extends('exports.layout')
@php use App\Support\Montant; @endphp

@section('contenu')
    <table class="faits"><tr>
        <td><div class="l">Colis</div><div class="v">{{ $colis->codeLisible() }}</div></td>
        <td><div class="l">Déposé le</div><div class="v">{{ $colis->created_at?->format('d/m/Y') }}</div></td>
        <td><div class="l">Trajet</div><div class="v">{{ $colis->gareDepart?->ville?->name }} - {{ $colis->gareArrivee?->ville?->name }}</div></td>
        <td><div class="l">Versé le</div><div class="v">{{ $perte->paye_at?->format('d/m/Y à H:i') }}</div></td>
    </tr></table>

    <h2>Colis perdu</h2>
    <table class="comptes">
        <tr><td>Contenu déclaré</td><td class="droite">{{ $colis->description }}</td></tr>
        <tr><td>Valeur déclarée au dépôt</td><td class="droite">{{ Montant::fcfa($colis->valeur_declaree) }}</td></tr>
        <tr><td>Prix de l'envoi</td><td class="droite">{{ Montant::fcfa($colis->montant) }}</td></tr>
        <tr><td>Circonstances</td><td class="droite">{{ $perte->motif }}</td></tr>
        <tr class="total"><td>Dédommagement versé en espèces</td><td class="droite">{{ Montant::fcfa($perte->montant) }}</td></tr>
    </table>
    @if($lettres = Montant::enLettres($perte->montant))
        <div class="arrete">Soit la somme de : <strong>{{ $lettres }}</strong>.</div>
    @endif

    <p>Je soussigné(e) {{ $perte->beneficiaire }}, {{ $perte->piece_type?->label() }} n° {{ $perte->piece_numero }}, reconnais avoir reçu cette somme de {{ $colis->compagnie->name }} en dédommagement du colis désigné ci-dessus.</p>

    <table class="visas"><tr>
        <td style="width: 34%;"><div class="role">Le bénéficiaire</div>{{ $perte->beneficiaire }}</td>
        <td style="width: 33%;"><div class="role">Versé par</div>{{ $perte->payePar?->name }}</td>
        <td style="width: 33%;"><div class="role">Décidé par</div>{{ $perte->decidePar?->name }}</td>
    </tr></table>
@endsection
