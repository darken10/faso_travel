{{-- Colis confiés au guichet pendant la session. N'apparaît que si la caisse a traité des colis. --}}
@if($activite['resume'] !== [])
    <div style="page-break-inside: avoid;">
        <h2>Activité colis</h2>
        <table class="comptes">
            @foreach($activite['resume'] as $l)
                <tr><td style="width: 34%;">{{ $l['libelle'] }}</td><td class="gras" style="width: 10%;">{{ $l['nombre'] }}</td><td>{{ $l['detail'] }}</td></tr>
            @endforeach
        </table>
    </div>
    @if($activite['stocks'] !== [])
        <table class="liste" style="margin-top: 8px; page-break-inside: avoid;">
            <thead><tr><th>Colis présents à la gare</th><th class="droite">À l'ouverture</th><th class="droite">Entrés</th><th class="droite">Sortis</th><th class="droite">Autres</th><th class="droite">À la clôture</th></tr></thead>
            <tbody>
                @foreach($activite['stocks'] as $s)
                    <tr><td>{{ $s['libelle'] }}</td><td class="droite">{{ $s['debut'] }}</td><td class="droite">{{ $s['entrees'] > 0 ? '+' : '' }}{{ $s['entrees'] }}</td><td class="droite">{{ $s['sorties'] > 0 ? '-' : '' }}{{ $s['sorties'] }}</td><td class="droite">{{ $s['autres'] > 0 ? '+' : '' }}{{ $s['autres'] }}</td><td class="droite gras">{{ $s['fin'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="note">Tous guichets de la gare confondus. « Autres » : colis annulés, perdus ou envoyés ailleurs.</p>
    @endif
@endif
