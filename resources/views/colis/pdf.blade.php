@php use App\Helper\Telephone; use App\Support\Montant; @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Colis {{ $colis->codeLisible() }}</title>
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
    {{-- 1. Ticket du client --}}
    <div class="centre">
        @if($logo)<img class="logo" src="{{ $logo }}" alt=""><br>@endif
        <span class="compagnie">{{ $colis->compagnie?->name }}</span><br>
        <span class="petit">{{ $colis->gareDepart?->name }}@if($telephone), {{ $telephone }}@endif</span>
    </div>
    <div class="trait"></div>
    <table>
        <tr><td class="l">Colis</td><td class="droite">{{ $colis->codeLisible() }}</td></tr>
        <tr><td class="l">De</td><td class="droite">{{ $colis->gareDepart?->ville?->name }}</td></tr>
        <tr><td class="l">À retirer à</td><td class="droite">{{ $colis->gareArrivee?->ville?->name }}<br>{{ $colis->gareArrivee?->name }}</td></tr>
        <tr><td class="l">Expéditeur</td><td class="droite">{{ Str::limit($colis->expediteur_nom, 40) }}<br>{{ Telephone::afficher($colis->expediteur_telephone) }}</td></tr>
        <tr><td class="l">Destinataire</td><td class="droite">{{ Str::limit($colis->destinataire_nom, 40) }}<br>{{ Telephone::afficher($colis->destinataire_telephone) }}</td></tr>
        <tr><td class="l">Contenu</td><td class="droite">{{ $colis->nature ? $colis->nature.', ' : '' }}{{ Str::limit($colis->description, 60) }}</td></tr>
        <tr><td class="l">Valeur déclarée</td><td class="droite">{{ Montant::fcfa($colis->valeur_declaree) }}</td></tr>
    </table>
    <div class="trait"></div>
    <table><tr><td style="font-size: 14px; font-weight: bold;">Payé</td><td class="droite" style="font-size: 16px;">{{ Montant::fcfa($colis->montant) }}</td></tr></table>
    <div class="retrait">
        Code de retrait
        <div class="chiffres">{{ $colis->code_retrait }}</div>
    </div>
    <div class="petit centre">Donnez ce code au destinataire seulement : il le présente avec sa pièce d'identité pour retirer le colis.</div>
    <div class="trait"></div>
    <div class="petit centre">Enregistré le {{ $colis->created_at->format('d/m/Y à H:i') }} par {{ $colis->user?->name }}</div>

    {{-- 2. Étiquette à coller --}}
    <div class="suite">
        <div class="centre compagnie" style="font-size: 12px;">{{ $colis->compagnie?->name }}</div>
        <div class="centre petit">De {{ $colis->gareDepart?->ville?->name }}, {{ $colis->gareDepart?->name }}</div>
        <div class="trait"></div>
        <div class="centre">
            <div class="ville">{{ $colis->gareArrivee?->ville?->name }}</div>
            <div class="gare">{{ $colis->gareArrivee?->name }}</div>
            <img src="{{ $qr }}" width="178" height="178" alt="">
            <div class="code">{{ $colis->codeLisible() }}</div>
        </div>
        <div class="trait"></div>
        <div class="nom">{{ Str::limit($colis->destinataire_nom, 40) }}</div>
        <div style="font-size: 14px;">{{ Telephone::afficher($colis->destinataire_telephone) }}</div>
        <div class="petit">{{ Str::limit($colis->description, 90) }}@if($colis->poids), {{ str_replace('.', ',', (string) $colis->poids) }} kg @endif</div>
        <div class="petit">Déposé le {{ $colis->created_at->format('d/m/Y à H:i') }}</div>
    </div>
</body>
</html>
