@php use App\Support\Montant; @endphp
@if($activite['operations']->isNotEmpty())
    <div class="suite"></div>
    @include('exports.partials.entete', ['titre' => 'Détail des colis'])
    <table class="liste">
        <thead>
            <tr><th class="rappel" colspan="7">Colis déposés, remis et annulés ({{ $activite['operations']->count() }}), {{ $origine }}</th></tr>
            <tr><th>Date</th><th>Opération</th><th>N°</th><th>Client</th><th>Trajet</th><th>Contenu</th><th class="droite">Montant</th></tr>
        </thead>
        <tbody>
            @foreach($activite['operations'] as $o)
                <tr>
                    <td style="white-space: nowrap;">{{ $o['date']?->format('d/m H:i') }}</td>
                    <td>{{ $o['operation'] }}</td>
                    <td style="white-space: nowrap;">{{ $o['reference'] }}</td>
                    <td>{{ $o['personne'] }}{{ $o['sans_code'] ? ', sur pièce d\'identité' : '' }}</td>
                    <td>{{ $o['trajet'] }}</td>
                    <td>{{ \Illuminate\Support\Str::limit($o['contenu'], 40) }}</td>
                    <td class="droite">{{ $o['montant'] ? Montant::fcfa($o['montant']) : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
