@php use App\Support\Montant; @endphp
{{-- Décompte des espèces remises : celui qui reçoit recompte ligne par ligne. --}}
@if($billetage !== [])
    <div style="page-break-inside: avoid;">
        <h2>Billetage</h2>
        <table class="liste">
            <thead><tr><th>Coupure</th><th class="droite">Nombre</th><th class="droite">Montant</th></tr></thead>
            <tbody>
                @foreach($billetage as $coupure => $nombre)
                    <tr><td>{{ Montant::fcfa($coupure) }}</td><td class="droite">{{ $nombre }}</td><td class="droite">{{ Montant::fcfa($coupure * $nombre) }}</td></tr>
                @endforeach
                <tr class="total"><td colspan="2">Total des espèces</td><td class="droite">{{ Montant::fcfa(\App\Models\Finance\Caisse::totalBilletage($billetage)) }}</td></tr>
            </tbody>
        </table>
    </div>
@endif
