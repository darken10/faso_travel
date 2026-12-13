@extends('exports.layout')
@php use App\Enums\StatutBordereauRecap; use App\Support\Montant; @endphp

@section('contenu')
    @if($recap->statut === StatutBordereauRecap::Rejete)
        <div class="rejet"><strong>Rejeté le {{ $recap->rejected_at?->format('d/m/Y à H:i') }} par {{ $recap->rejeteur?->name }}.</strong> {{ $recap->motif_rejet }}</div>
    @endif

    <table class="faits"><tr>
        <td><div class="l">Établi par</div><div class="v">{{ $recap->emetteur?->name }}</div></td>
        <td><div class="l">Transmis le</div><div class="v">{{ $recap->emitted_at->format('d/m/Y à H:i') }}</div></td>
        <td><div class="l">Bordereaux joints</div><div class="v">{{ $recap->lignes->count() }}</div></td>
        <td><div class="l">Référence comptable</div><div class="v">{{ $recap->reference_comptable ?: 'Aucune' }}</div></td>
    </tr></table>
    @if($recap->remplace)<p class="note">Remplace le récapitulatif {{ $recap->remplace->numero }}, rejeté par {{ $recap->circuit->valideur() }}.</p>@endif

    <h2>Versements des guichetiers</h2>
    <table class="liste">
        <thead><tr><th>Guichetier</th><th>Bordereau</th><th>Caisse du</th><th class="droite">Attendu</th><th class="droite">Déclaré</th><th class="droite">Compté</th><th class="droite">Écart</th></tr></thead>
        <tbody>
            @foreach($recap->lignes as $ligne)
                <tr>
                    <td class="gras">{{ $ligne->bordereau->emetteur?->name }}</td>
                    <td>{{ $ligne->bordereau->numero }}</td>
                    <td>{{ $ligne->bordereau->caisse?->opened_at?->format('d/m/Y') }}</td>
                    <td class="droite">{{ Montant::fcfa($ligne->montant_attendu) }}</td>
                    <td class="droite">{{ Montant::fcfa($ligne->montant_declare) }}</td>
                    <td class="droite gras">{{ Montant::fcfa($ligne->montant_recu) }}</td>
                    <td class="droite {{ $ligne->ecart() < 0 ? 'negatif' : '' }}">{{ Montant::ecart($ligne->ecart()) }}</td>
                </tr>
                @if($ligne->note)<tr><td colspan="7" class="note">{{ $ligne->note }}</td></tr>@endif
            @endforeach
            <tr class="total">
                <td colspan="3">Total</td>
                <td class="droite">{{ Montant::fcfa($recap->lignes->sum('montant_attendu')) }}</td>
                <td class="droite">{{ Montant::fcfa($recap->montant_declare) }}</td>
                <td class="droite">{{ Montant::fcfa($recap->montant_recu) }}</td>
                <td class="droite {{ $recap->ecart() < 0 ? 'negatif' : '' }}">{{ Montant::ecart($recap->ecart()) }}</td>
            </tr>
        </tbody>
    </table>

    @if($lettres = Montant::enLettres($recap->montant_recu))
        <div class="arrete">Arrêté le présent récapitulatif à la somme de : <strong>{{ $lettres }}</strong>.</div>
    @endif
    @if($recap->montant_comptabilise !== null)
        <p class="note"><strong>{{ $recap->circuit->finitEnFinance() ? 'Montant clôturé' : 'Montant comptabilisé' }} :</strong> {{ Montant::fcfa($recap->montant_comptabilise) }}</p>
    @endif
    @if($recap->note)<p class="note"><strong>Note de {{ $recap->emetteur?->name }} :</strong> {{ $recap->note }}</p>@endif
    @if($recap->note_comptabilite)<p class="note"><strong>Note à la clôture :</strong> {{ $recap->note_comptabilite }}</p>@endif

    <table class="visas"><tr>
        <td style="width: 50%;"><div class="role">{{ ucfirst($recap->circuit->receveur()) }}</div>{{ $recap->emetteur?->name }}<br>{{ $recap->emitted_at->format('d/m/Y à H:i') }}</td>
        <td style="width: 50%;"><div class="role">{{ ucfirst($recap->circuit->valideur()) }}</div>{{ $recap->comptable?->name }}<br>{{ $recap->accounted_at?->format('d/m/Y à H:i') }}</td>
    </tr></table>

    @foreach($recap->lignes as $ligne)
        <div class="suite">
            @include('exports.partials.entete', ['titre' => 'Pièce jointe '.$loop->iteration.' sur '.$loop->count])
            <h2 style="font-size: 15px; margin-top: 0;">Bordereau {{ $ligne->bordereau->numero }}</h2>
            @include('exports.partials.bordereau-corps', ['bordereau' => $ligne->bordereau, 'ventes' => $ventes[$ligne->bordereau_id], 'sorties' => $sorties[$ligne->bordereau_id], 'activite' => $activites[$ligne->bordereau_id]])
        </div>
        @php $origine = 'bordereau '.$ligne->bordereau->numero.', '.$ligne->bordereau->emetteur?->name; @endphp
        @include('exports.partials.ventes', ['ventes' => $ventes[$ligne->bordereau_id], 'sorties' => $sorties[$ligne->bordereau_id]])
        @include('exports.partials.operations-colis', ['activite' => $activites[$ligne->bordereau_id]])
    @endforeach
@endsection
