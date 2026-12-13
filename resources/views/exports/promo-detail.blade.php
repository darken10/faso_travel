@extends('exports.layout')
@php use App\Support\Montant; @endphp

@section('contenu')
    <table class="faits"><tr>
        <td><div class="l">Réduction</div><div class="v">{{ $promo->type === 'pourcentage' ? $promo->valeur.' %' : Montant::fcfa($promo->valeur) }}</div></td>
        <td><div class="l">Validité</div><div class="v">Du {{ $promo->date_debut?->format('d/m/Y') ?? '–' }} au {{ $promo->date_fin?->format('d/m/Y') ?? '–' }}</div></td>
        <td><div class="l">Utilisations</div><div class="v">{{ $totalUtilisations }}{{ $promo->usage_limit ? ' sur '.$promo->usage_limit : '' }}</div></td>
        <td><div class="l">Réductions accordées</div><div class="v">{{ Montant::fcfa($totalReduction) }}</div></td>
    </tr></table>

    <h2>Tickets bénéficiaires</h2>
    <table class="liste">
        <thead><tr><th>N° de ticket</th><th>Bénéficiaire</th><th>Trajet</th><th>Date</th><th class="droite">Réduction</th><th class="droite">Payé</th></tr></thead>
        <tbody>
            @forelse($tickets as $t)
                @php $trajet = $t->voyageInstance?->voyage?->trajet; @endphp
                <tr>
                    <td>{{ $t->numero_ticket }}</td>
                    <td>{{ ($t->is_my_ticket ? $t->user?->name : $t->autre_personne?->name) ?? $t->user?->name ?? '–' }}</td>
                    <td>{{ $trajet?->depart?->name }} - {{ $trajet?->arriver?->name }}</td>
                    <td>{{ $t->created_at?->format('d/m/Y') }}</td>
                    <td class="droite">{{ Montant::fcfa($t->reduction ?? 0) }}</td>
                    <td class="droite">{{ Montant::fcfa($t->payements->sum('montant')) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="vide">Aucun ticket n'a utilisé ce code.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
