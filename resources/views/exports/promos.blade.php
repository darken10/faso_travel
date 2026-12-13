@extends('exports.layout')
@php use App\Support\Montant; @endphp

@section('contenu')
    <table class="faits"><tr>
        <td><div class="l">Codes promo</div><div class="v">{{ $rows->count() }}</div></td>
        <td><div class="l">Utilisations</div><div class="v">{{ $totalUtilisations }}</div></td>
        <td><div class="l">Réductions accordées</div><div class="v">{{ Montant::fcfa($totalReduction) }}</div></td>
        <td></td>
    </tr></table>

    <h2>Codes promo</h2>
    <table class="liste">
        <thead><tr><th>Code</th><th>Réduction</th><th>Validité</th><th>Statut</th><th class="droite">Utilisations</th><th class="droite">Réduction cumulée</th></tr></thead>
        <tbody>
            @forelse($rows as $r)
                <tr>
                    <td class="gras">{{ $r['code'] }}</td>
                    <td>{{ $r['type'] === 'pourcentage' ? $r['valeur'].' %' : Montant::fcfa($r['valeur']) }}</td>
                    <td>{{ $r['periode'] }}</td>
                    <td>{{ $r['active'] ? 'Actif' : 'Inactif' }}</td>
                    <td class="droite">{{ $r['utilisations'] }}{{ $r['usage_limit'] ? ' sur '.$r['usage_limit'] : '' }}</td>
                    <td class="droite">{{ Montant::fcfa($r['reduction']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="vide">Aucun code promo.</td></tr>
            @endforelse
            @if($rows->isNotEmpty())
                <tr class="total"><td colspan="4">Total</td><td class="droite">{{ $totalUtilisations }}</td><td class="droite">{{ Montant::fcfa($totalReduction) }}</td></tr>
            @endif
        </tbody>
    </table>
@endsection
