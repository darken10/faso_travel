@extends('exports.layout')
@php use App\Support\Montant; $ecart = $caisse->ecart(); @endphp

@section('contenu')
    <table class="faits"><tr>
        <td><div class="l">Guichetier</div><div class="v">{{ $caisse->user?->name }}</div></td>
        <td><div class="l">Gare</div><div class="v">{{ $caisse->nomGare() }}</div></td>
        <td><div class="l">Ouverte le</div><div class="v">{{ $caisse->opened_at?->format('d/m/Y à H:i') }}</div></td>
        <td><div class="l">Clôturée le</div><div class="v">{{ $caisse->closed_at?->format('d/m/Y à H:i') ?? 'En cours' }}</div></td>
    </tr></table>

    <h2>Situation de la caisse</h2>
    <table class="comptes">
        <tr><td>Fonds de caisse à l'ouverture</td><td class="droite">{{ Montant::fcfa($caisse->montant_ouverture) }}</td></tr>
        @foreach($ventes->groupBy('nature') as $nature => $lignes)
            <tr><td>{{ \App\Models\Finance\Caisse::NATURES[$nature] ?? $nature }} ({{ $lignes->count() }})</td><td class="droite">{{ Montant::fcfa($lignes->sum('montant')) }}</td></tr>
        @endforeach
        @if($sorties->isNotEmpty())<tr><td>Dédommagements versés ({{ $sorties->count() }})</td><td class="droite negatif">-{{ Montant::fcfa($sorties->sum('montant')) }}</td></tr>@endif
        <tr class="total"><td>Montant attendu</td><td class="droite">{{ Montant::fcfa($caisse->montant_ouverture + $ventes->sum('montant') - $sorties->sum('montant')) }}</td></tr>
        @if($caisse->montant_fermeture !== null)
            <tr><td>Montant compté à la clôture</td><td class="droite gras">{{ Montant::fcfa($caisse->montant_fermeture) }}</td></tr>
            <tr><td>Écart</td><td class="droite {{ $ecart < 0 ? 'negatif' : '' }}">{{ Montant::ecart($ecart) }}</td></tr>
            @if($ecart && $caisse->motif_ecart)<tr><td colspan="2" style="background: #fffbeb;"><strong>Motif de l'écart :</strong> {{ $caisse->motif_ecart }}</td></tr>@endif
        @endif
    </table>
    @if($caisse->note_fermeture)<p class="note"><strong>Note de clôture :</strong> {{ $caisse->note_fermeture }}</p>@endif

    @include('exports.partials.activite-colis')
    @include('exports.partials.billetage', ['billetage' => $caisse->montant_fermeture === null ? [] : $caisse->billetagePour($caisse->montant_fermeture)])

    <table class="visas"><tr>
        <td style="width: 50%;"><div class="role">Le guichetier</div>{{ $caisse->user?->name }}</td>
        <td style="width: 50%;"><div class="role">Le responsable</div></td>
    </tr></table>

    @php $origine = 'caisse de '.$caisse->user?->name.' du '.$caisse->opened_at?->format('d/m/Y'); @endphp
    @include('exports.partials.ventes')
    @include('exports.partials.operations-colis')
@endsection
