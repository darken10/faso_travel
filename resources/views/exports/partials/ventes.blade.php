@php use App\Support\Montant; @endphp
{{-- Toujours sur sa propre page : la première se signe et se cachette. Si la liste déborde,
     le rappel se répète avec les colonnes et EditionService y ajoute « suite ». --}}
<div class="suite"></div>
@include('exports.partials.entete', ['titre' => 'Détail des ventes'])
<table class="liste">
    <thead>
        <tr><th class="rappel" colspan="6">Ventes en espèces ({{ $ventes->count() }}), {{ $origine }}</th></tr>
        <tr><th>Date</th><th>Nature</th><th>N°</th><th>Client</th><th>Détail</th><th class="droite">Montant</th></tr>
    </thead>
    <tbody>
        @forelse($ventes as $v)
            <tr>
                <td style="white-space: nowrap;">{{ $v['date']?->format('d/m H:i') }}</td>
                <td>{{ $v['nature'] }}</td>
                <td>{{ $v['reference'] }}</td>
                <td>{{ $v['client'] }}</td>
                <td>{{ $v['detail'] }}</td>
                <td class="droite">{{ Montant::fcfa($v['montant']) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="vide">Aucune vente en espèces pendant cette session.</td></tr>
        @endforelse
        {{-- Dans le corps et non en pied de tableau : un tfoot serait répété à chaque page. --}}
        @if($ventes->isNotEmpty())
            <tr class="total"><td colspan="5">Total des ventes en espèces</td><td class="droite">{{ Montant::fcfa($ventes->sum('montant')) }}</td></tr>
        @endif
        @foreach($sorties ?? [] as $s)
            <tr>
                <td style="white-space: nowrap;">{{ $s['date']?->format('d/m H:i') }}</td>
                <td>Sortie</td>
                <td>{{ $s['reference'] }}</td>
                <td>{{ $s['client'] }}</td>
                <td>{{ $s['detail'] }}</td>
                <td class="droite">-{{ Montant::fcfa($s['montant']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
