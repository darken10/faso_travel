@extends('exports.layout')
@php
    use App\Enums\StatutTicket; use App\Helper\Telephone; use Carbon\Carbon;
    $places = (int) $instance->nb_place;
    $chauffeur = $instance->chauffer ? trim($instance->chauffer->first_name.' '.$instance->chauffer->last_name) : 'Non affecté';
@endphp

@section('contenu')
    <table class="faits">
        <tr>
            <td><div class="l">Départ de</div><div class="v">{{ $instance->villeDepart()?->name ?? '–' }}</div></td>
            <td><div class="l">Arrivée à</div><div class="v">{{ $instance->villeArrive()?->name ?? '–' }}</div></td>
            <td><div class="l">Date</div><div class="v">{{ Carbon::parse($instance->date)->format('d/m/Y') }}</div></td>
            <td><div class="l">Heure</div><div class="v">{{ Carbon::parse($instance->heure)->format('H\hi') }}</div></td>
        </tr>
        <tr>
            <td><div class="l">Véhicule</div><div class="v">{{ $instance->care?->immatrculation ?? 'Non affecté' }}</div></td>
            <td><div class="l">Chauffeur</div><div class="v">{{ $chauffeur }}</div></td>
            <td><div class="l">Passagers</div><div class="v">{{ $passengers->count() }}</div></td>
            <td><div class="l">Places restantes</div><div class="v">{{ max(0, $places - $passengers->count()) }} sur {{ $places }}</div></td>
        </tr>
    </table>

    <h2>Passagers</h2>
    <table class="liste">
        <thead><tr><th style="width: 40px;">Siège</th><th>Passager</th><th>Téléphone</th><th>N° de ticket</th><th>Statut</th>@if($bagages->isNotEmpty())<th>Bagages</th>@endif<th style="width: 60px;" class="centre">Présent</th></tr></thead>
        <tbody>
            @forelse($passengers as $t)
                @php $personne = $t->is_my_ticket ? $t->user : ($t->autre_personne ?? $t->user); @endphp
                <tr>
                    <td class="gras">{{ $t->numero_chaise }}</td>
                    <td>{{ $personne?->name ?? '–' }}</td>
                    <td>{{ $personne?->numero ? Telephone::afficher(Telephone::normaliser($personne->numero)) : '–' }}</td>
                    <td>{{ $t->numero_ticket }}</td>
                    <td>{{ $t->statut === StatutTicket::Payer ? 'Payé' : $t->statut?->value }}</td>
                    @if($bagages->isNotEmpty())@php $lot = $bagages->where('ticket_id', $t->id); @endphp<td>{{ $lot->isEmpty() ? '' : $lot->sum(fn ($b) => $b->pieces->count()).' ('.str_replace('.', ',', (string) $lot->sum('poids')).' kg)' }}</td>@endif
                    <td class="centre"><span style="display: inline-block; width: 11px; height: 11px; border: 1px solid #475569;"></span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="vide">Aucun passager.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if($bagages->isNotEmpty())
        <p class="note"><strong>En soute :</strong> {{ $bagages->sum(fn ($b) => $b->pieces->count()) }} bagages, {{ str_replace('.', ',', (string) $bagages->sum('poids')) }} kg au total, {{ $bagages->sum(fn ($b) => $b->pieces->whereNotNull('charge_at')->count()) }} scannés au chargement.</p>
    @endif

    <table class="visas"><tr>
        <td><div class="role">Le chauffeur</div>{{ $instance->chauffer ? $chauffeur : '' }}</td>
        <td><div class="role">L'agent d'embarquement</div></td>
        <td><div class="role">Le chef de gare</div></td>
    </tr></table>
@endsection
