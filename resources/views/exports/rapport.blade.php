@extends('exports.layout')
@php use App\Support\Montant; $n = fn ($v): string => number_format((int) $v, 0, ',', ' '); @endphp

@section('contenu')
    <table class="faits"><tr>
        <td><div class="l">Période</div><div class="v">Du {{ $data['start']->format('d/m/Y') }} au {{ $data['end']->format('d/m/Y') }}</div></td>
        <td><div class="l">Tickets vendus</div><div class="v">{{ $n($data['ticketsCount']) }}</div></td>
        <td><div class="l">Passagers embarqués</div><div class="v">{{ $n($data['embarquesCount']) }}</div></td>
        <td><div class="l">Absents au départ</div><div class="v">{{ $n($data['pausesAutoCount']) }}</div></td>
    </tr></table>

    <h2>Résultat de la période</h2>
    <table class="comptes">
        @if(($data['reductionsPromo'] ?? 0) > 0)
            <tr><td>Billetterie avant remise</td><td class="droite">{{ Montant::fcfa($data['revenueBrut']) }}</td></tr>
            <tr><td>Réductions promo ({{ $data['ticketsAvecPromo'] }} ticket{{ $data['ticketsAvecPromo'] > 1 ? 's' : '' }})</td><td class="droite">-{{ Montant::fcfa($data['reductionsPromo']) }}</td></tr>
        @endif
        <tr><td>Billetterie nette</td><td class="droite">{{ Montant::fcfa($data['revenueBilletterie']) }}</td></tr>
        <tr><td>Colis</td><td class="droite">{{ Montant::fcfa($data['revenueColis']) }}</td></tr>
        @foreach(['revenueBagages' => 'Suppléments bagages', 'revenueGarde' => 'Garde de colis', 'autresRecettes' => 'Autres recettes'] as $cle => $libelle)
            @if($data[$cle] > 0)<tr><td>{{ $libelle }}</td><td class="droite">{{ Montant::fcfa($data[$cle]) }}</td></tr>@endif
        @endforeach
        <tr><td class="gras">Total des recettes</td><td class="droite gras">{{ Montant::fcfa($data['totalRecettes']) }}</td></tr>
        <tr><td>Dépenses</td><td class="droite">{{ Montant::fcfa($data['totalDepenses']) }}</td></tr>
        <tr class="total"><td>Bénéfice net</td><td class="droite {{ $data['benefice'] >= 0 ? 'positif' : 'negatif' }}">{{ Montant::fcfa($data['benefice']) }}</td></tr>
    </table>

    @if($data['versements'] > 0)
        <p class="note">Versements de caisse comptabilisés sur la période : {{ Montant::fcfa($data['versements']) }}. Ils viennent des ventes ci-dessus et ne s'y ajoutent pas.</p>
    @endif

    {{-- ── Top trajets ──────────────────────────────────────────────── --}}
    <h2>Top trajets</h2>
    <table class="liste">
        <thead><tr><th>Trajet</th><th class="droite">Tickets</th><th class="droite">Recette</th></tr></thead>
        <tbody>
            @forelse(array_slice($data['topTrajets'], 0, 10) as $r)
                <tr>
                    <td>{{ $r['trajet'] }}</td>
                    <td class="droite">{{ $r['tickets'] }}</td>
                    <td class="droite">{{ Montant::fcfa($r['recette']) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="vide">Aucune vente sur la période.</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- ── Ventes par agent ─────────────────────────────────────────── --}}
    <h2>Ventes par agent</h2>
    <table class="liste">
        <thead><tr><th>Agent</th><th class="droite">Tickets</th><th class="droite">Colis</th><th class="droite">Bagages</th><th class="droite">Montant encaissé</th></tr></thead>
        <tbody>
            @forelse($data['parAgent'] as $r)
                <tr>
                    <td>{{ $r['agent'] }}</td>
                    <td class="droite">{{ $r['tickets'] }}</td>
                    <td class="droite">{{ $r['colis'] }}</td>
                    <td class="droite">{{ $r['bagages'] }}</td>
                    <td class="droite">{{ Montant::fcfa($r['montant']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="vide">Aucune vente sur la période.</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- ── Embarquements ────────────────────────────────────────────── --}}
    <h2>Tickets embarqués <span style="font-weight: normal; color: #64748b;">({{ $data['embarquesCount'] }})</span></h2>
    <table class="liste">
        <thead>
            <tr>
                <th>N&deg; ticket</th><th>Passager</th><th>Trajet</th>
                <th>Embarqué le</th><th>Validé par</th><th class="droite">Montant</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['embarques'] as $r)
                <tr>
                    <td>{{ $r['numero'] }}</td>
                    <td>{{ $r['passager'] }}</td>
                    <td>{{ $r['trajet'] }}</td>
                    <td>{{ $r['embarque_le'] }}</td>
                    <td>{{ $r['valide_par'] }}</td>
                    <td class="droite">{{ Montant::fcfa($r['montant']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="vide">Aucun embarquement sur la période.</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- ── Absents au départ ────────────────────────────────────────── --}}
    <h2>Tickets mis en pause automatiquement <span style="font-weight: normal; color: #64748b;">({{ $data['pausesAutoCount'] }})</span></h2>
    <p class="note">
        Billets payés dont le voyage est parti sans qu'ils soient scannés. Ils restent
        utilisables : le voyageur peut les reporter sur un autre départ.
    </p>
    <table class="liste">
        <thead>
            <tr>
                <th>N&deg; ticket</th><th>Passager</th><th>Trajet</th>
                <th>Départ prévu</th><th>Mis en pause le</th><th class="droite">Montant</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['pausesAuto'] as $r)
                <tr>
                    <td>{{ $r['numero'] }}</td>
                    <td>{{ $r['passager'] }}</td>
                    <td>{{ $r['trajet'] }}</td>
                    <td>{{ $r['depart_le'] }}</td>
                    <td>{{ $r['pause_le'] }}</td>
                    <td class="droite">{{ Montant::fcfa($r['montant']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="vide">Aucun ticket en attente de report.</td></tr>
            @endforelse
            @if($data['pausesAutoCount'] > 0)
                <tr class="total">
                    <td colspan="5" class="droite">Montant immobilisé</td>
                    <td class="droite attention">{{ Montant::fcfa($data['pausesAutoMontant']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    {{-- ── Dépenses ─────────────────────────────────────────────────── --}}
    <h2>Dépenses par catégorie</h2>
    <table class="liste">
        <thead><tr><th>Catégorie</th><th class="droite">Montant</th></tr></thead>
        <tbody>
            @forelse($data['depensesParCategorie'] as $r)
                <tr>
                    <td>{{ $r['categorie'] }}</td>
                    <td class="droite">{{ Montant::fcfa($r['montant']) }}</td>
                </tr>
            @empty
                <tr><td colspan="2" class="vide">Aucune dépense sur la période.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
