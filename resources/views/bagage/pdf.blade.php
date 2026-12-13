@php
    use App\Support\Montant;
    $kg = fn (float $n): string => str_replace('.', ',', (string) round($n, 1)).' kg';
    $ville = $instance?->villeArrive()?->name; $gare = $instance?->voyage?->gareArrive?->name; $depart = $instance?->getHeureDepart();
    $total = $bagage->pieces->count();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Bagages {{ $bagage->numero() }}</title>
    <style>
        {{-- 4 mm de marge : la tête d'impression ne couvre que 72 mm. Noir seul, sans gris : le thermique ne connaît que lui. --}}
        @page { margin: 12px 15px 8px; }
        body { margin: 0; font-family: Helvetica, Arial, sans-serif; font-size: 11.5px; line-height: 1.25; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2.5px 0; vertical-align: top; }
        .centre { text-align: center; }
        .droite { text-align: right; font-weight: bold; }
        .logo { max-height: 42px; max-width: 120px; }
        .compagnie { font-size: 15px; font-weight: bold; }
        .petit { font-size: 10px; }
        .trait { border-top: 1px dashed #000; margin: 6px 0; }
        .l { width: 34%; }
        .retrait { border: 2px solid #000; padding: 6px 4px; margin: 8px 0 6px; text-align: center; }
        .retrait .chiffres { font-size: 27px; font-weight: bold; letter-spacing: 5px; line-height: 1.15; }
        .ville { font-size: 25px; font-weight: bold; line-height: 1.05; }
        .gare { font-size: 15px; font-weight: bold; }
        .code { font-size: 24px; font-weight: bold; letter-spacing: 2px; }
        .nom { font-size: 16px; font-weight: bold; }
        .suite { page-break-before: always; }
    </style>
</head>
<body>
    {{-- 1. Reçu du passager : il le montre pour reprendre ses bagages. --}}
    <div class="centre">
        @if($logo)<img class="logo" src="{{ $logo }}" alt=""><br>@endif
        <span class="compagnie">{{ $bagage->compagnie?->name }}</span><br>
        <span class="petit">{{ $bagage->gare?->name }}@if($telephone), {{ $telephone }}@endif</span>
    </div>
    <div class="trait"></div>
    <table>
        <tr><td class="l">Bagages</td><td class="droite">{{ $bagage->numero() }}</td></tr>
        <tr><td class="l">Passager</td><td class="droite">{{ Str::limit($bagage->passager(), 40) }}</td></tr>
        <tr><td class="l">Ticket</td><td class="droite">{{ $bagage->ticket->numero_ticket }}{{ $bagage->ticket->numero_chaise ? ', siège '.$bagage->ticket->numero_chaise : '' }}</td></tr>
        <tr><td class="l">Départ</td><td class="droite">{{ $instance?->villeDepart()?->name }} - {{ $ville }}<br>{{ $depart?->format('d/m/Y à H:i') }}</td></tr>
        <tr><td class="l">Poids</td><td class="droite">{{ $kg($bagage->poids) }}</td></tr>
    </table>
    <div class="trait"></div>
    <table>
        @foreach($bagage->pieces->take(12) as $p)
            <tr><td>{{ Str::limit($p->description ?: 'Bagage '.$p->rang, 24) }}</td><td class="droite">{{ $p->codeLisible() }}</td></tr>
        @endforeach
        @if($total > 12)<tr><td colspan="2" class="petit">et {{ $total - 12 }} autres</td></tr>@endif
    </table>
    <div class="trait"></div>
    @if($bagage->montant)<div class="petit">{{ $kg($bagage->poids_facture) }} en plus de la franchise, à {{ Montant::fcfa($bagage->prix_kg) }} le kg</div>@endif
    <table><tr><td style="font-size: 14px; font-weight: bold;">{{ $bagage->montant ? 'Payé' : 'Supplément' }}</td><td class="droite" style="font-size: 16px;">{{ $bagage->montant ? Montant::fcfa($bagage->montant) : 'Aucun' }}</td></tr></table>
    <div class="trait"></div>
    <div class="petit centre">Gardez ce reçu : il est demandé pour reprendre vos bagages.</div>
    <div class="petit centre">Enregistré le {{ $bagage->created_at->format('d/m/Y à H:i') }} par {{ $bagage->user?->name }}</div>

    {{-- 2. Une étiquette par bagage --}}
    @foreach($bagage->pieces as $p)
        <div class="suite">
            <div class="centre compagnie" style="font-size: 12px;">{{ $bagage->compagnie?->name }}</div>
            <div class="centre petit">De {{ $instance?->villeDepart()?->name }}, {{ $depart?->format('d/m à H:i') }}</div>
            <div class="trait"></div>
            <div class="centre">
                <div class="ville">{{ $ville }}</div>
                <div class="gare">{{ $gare }}</div>
                <img src="{{ $qr[$p->id] }}" width="178" height="178" alt="">
                <div class="code">{{ $p->codeLisible() }}</div>
            </div>
            <div class="trait"></div>
            <table><tr><td class="nom">{{ Str::limit($bagage->passager(), 34) }}</td><td class="droite" style="font-size: 16px;">{{ $p->rang }}/{{ $total }}</td></tr></table>
            <div class="petit">{{ $bagage->numero() }}, ticket {{ $bagage->ticket->numero_ticket }}</div>
            @if($p->description)<div class="petit">{{ $p->description }}</div>@endif
        </div>
    @endforeach
</body>
</html>
