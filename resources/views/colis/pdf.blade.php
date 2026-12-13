@php use App\Helper\Telephone; @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 16px 20px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { margin: 0; color: #0f172a; font-size: 11px; }
        .suite { page-break-before: always; }
        .compagnie { font-size: 13px; font-weight: bold; }
        .petit { color: #475569; font-size: 9px; }
        .ville { font-size: 25px; font-weight: bold; line-height: 1.1; }
        .code { font-size: 24px; font-weight: bold; letter-spacing: 2px; }
        .centre { text-align: center; }
        .trait { border-top: 1px solid #cbd5e1; margin: 8px 0; }
        .nom { font-size: 15px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 3px 0; vertical-align: top; }
        .droite { text-align: right; }
        .retrait { border: 2px solid #0f172a; padding: 8px; text-align: center; margin: 8px 0; }
        .retrait .chiffres { font-size: 26px; font-weight: bold; letter-spacing: 6px; }
    </style>
</head>
<body>
    {{-- Étiquette --}}
    <div class="compagnie">{{ $colis->compagnie?->name }}</div>
    <div class="petit">De {{ $colis->gareDepart?->ville?->name }}, {{ $colis->gareDepart?->name }}</div>
    <div class="trait"></div>
    <div class="petit">Destination</div>
    <div class="ville">{{ $colis->gareArrivee?->ville?->name }}</div>
    <div>{{ $colis->gareArrivee?->name }}</div>
    <div class="centre"><img src="{{ $qr }}" width="165" height="165" alt=""></div>
    <div class="centre code">{{ $colis->codeLisible() }}</div>
    <div class="trait"></div>
    <div class="petit">Destinataire</div>
    <div class="nom">{{ $colis->destinataire_nom }}</div>
    <div>{{ Telephone::afficher($colis->destinataire_telephone) }}</div>
    <div class="petit">{{ $colis->description }}@if($colis->poids), {{ str_replace('.', ',', (string) $colis->poids) }} kg @endif</div>

    {{-- Reçu de l'expéditeur --}}
    <div class="suite">
        <div class="compagnie">{{ $colis->compagnie?->name }}</div>
        <div class="petit">Reçu d'envoi de colis, {{ $colis->created_at->format('d/m/Y à H:i') }}</div>
        <div class="trait"></div>
        <table>
            <tr><td class="petit">Colis</td><td class="droite"><strong>{{ $colis->codeLisible() }}</strong></td></tr>
            <tr><td class="petit">Trajet</td><td class="droite">{{ $colis->trajet() }}</td></tr>
            <tr><td class="petit">À retirer à</td><td class="droite">{{ $colis->gareArrivee?->name }}</td></tr>
            <tr><td class="petit">Contenu</td><td class="droite">{{ $colis->description }}</td></tr>
            @if($colis->valeur_declaree)
                <tr><td class="petit">Valeur déclarée</td><td class="droite">{{ number_format($colis->valeur_declaree, 0, ',', ' ') }} F</td></tr>
            @endif
            <tr><td class="petit">Expéditeur</td><td class="droite">{{ $colis->expediteur_nom }}<br>{{ Telephone::afficher($colis->expediteur_telephone) }}</td></tr>
            <tr><td class="petit">Destinataire</td><td class="droite">{{ $colis->destinataire_nom }}<br>{{ Telephone::afficher($colis->destinataire_telephone) }}</td></tr>
            <tr><td class="petit">Payé en espèces</td><td class="droite"><strong>{{ number_format($colis->montant, 0, ',', ' ') }} F</strong></td></tr>
        </table>
        <div class="retrait">
            <div class="petit">Code de retrait</div>
            <div class="chiffres">{{ $colis->code_retrait }}</div>
        </div>
        <div class="petit">Donnez ce code au destinataire seulement : il permet d'emporter le colis. Suivez l'envoi dans l'application LIPTRA avec le numéro {{ $colis->codeLisible() }}.</div>
        <div class="petit" style="margin-top:6px">Agent : {{ $colis->user?->name }}</div>
    </div>
</body>
</html>
