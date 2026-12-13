@extends('exports.layout')
@php use App\Enums\StatutBordereauVersement; use App\Support\Montant; $ligne = null; @endphp

@section('contenu')
    @if($bordereau->statut === StatutBordereauVersement::Rejete)
        <div class="rejet"><strong>Rejeté le {{ $bordereau->rejected_at?->format('d/m/Y à H:i') }} par {{ $bordereau->rejeteur?->name }}.</strong> {{ $bordereau->motif_rejet }}</div>
    @endif

    <p class="note">Versement à remettre {{ \App\Enums\CircuitVersement::a($bordereau->circuit->premier()) }}, espèces jointes.</p>
    @include('exports.partials.bordereau-corps')

    @if($lettres = Montant::enLettres($bordereau->montant_recu ?? $bordereau->montant_declare))
        <div class="arrete">Arrêté le présent bordereau à la somme de : <strong>{{ $lettres }}</strong>.</div>
    @endif

    <table class="visas"><tr>
        <td><div class="role">Le guichetier</div>{{ $bordereau->emetteur?->name }}<br>{{ ($bordereau->corrected_at ?? $bordereau->emitted_at)?->format('d/m/Y à H:i') }}</td>
        @unless($bordereau->estDirect())
            <td><div class="role">{{ ucfirst($bordereau->circuit->receveur()) }}</div>{{ $bordereau->recepteurFinance?->name }}<br>{{ $bordereau->received_at?->format('d/m/Y à H:i') }}</td>
        @endunless
        <td><div class="role">{{ ucfirst($bordereau->circuit->valideur()) }}</div>{{ $bordereau->comptable?->name }}<br>{{ $bordereau->accounted_at?->format('d/m/Y à H:i') }}</td>
    </tr></table>

    @php $origine = 'bordereau '.$bordereau->numero.', '.$bordereau->emetteur?->name; @endphp
    @include('exports.partials.ventes')
    @include('exports.partials.operations-colis')
@endsection
