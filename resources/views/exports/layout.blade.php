@php
    /**
     * Mise en page commune de tous les documents.
     *
     * Helvetica n'est jamais embarquée dans le fichier : le document pèse quelques
     * kilo-octets. Elle se limite au jeu Windows-1252, donc ni flèche ni signe moins typographique.
     */
    $c = $entete['compagnie'];
    $coordonnees = array_filter([$entete['adresse'], $entete['telephone'], $entete['email']]);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $entete['titre'] }} {{ $entete['reference'] }}</title>
    <style>
        @page { margin: 40px 42px 92px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 12px; color: #1e293b; margin: 0; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }

        .mention { position: fixed; top: -24px; right: 0; font-size: 9.5px; color: #64748b; }
        .pied { position: fixed; bottom: -76px; left: 0; right: 0; height: 64px; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 9.5px; color: #64748b; }
        .pied .qr { width: 62px; }
        .pied .qr img { width: 54px; height: 54px; }
        .pied strong { color: #334155; }

        .tete .logo { width: 70px; }
        .tete .logo img { max-width: 58px; max-height: 58px; }
        .tete .nom { font-size: 19px; font-weight: bold; color: #0f172a; line-height: 1.15; }
        .tete .petit { font-size: 10px; color: #64748b; }
        .tete .doc { width: 46%; text-align: right; }
        .tete .doc .titre { font-size: 15px; font-weight: bold; color: {{ $entete['couleur'] }}; line-height: 1.2; }
        .tete .doc .ref { font-size: 12px; font-weight: bold; color: #0f172a; margin-top: 3px; }
        .filet { height: 3px; background: {{ $entete['couleur'] }}; margin: 10px 0 16px; font-size: 0; line-height: 0; }

        h2 { font-size: 13px; color: #0f172a; margin: 20px 0 7px; }
        .note { font-size: 10.5px; color: #64748b; margin: 4px 0; }
        .droite { text-align: right; }
        .centre { text-align: center; }
        .gras { font-weight: bold; }
        .positif { color: #15803d; } .negatif { color: #b91c1c; } .attention { color: #b45309; }
        .suite { page-break-before: always; }

        .faits td { padding: 3px 12px 3px 0; width: 25%; }
        .faits .l { font-size: 10px; color: #64748b; }
        .faits .v { font-weight: bold; }

        .comptes td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; }
        .comptes .total td { border-top: 1.5px solid #334155; border-bottom: 1.5px solid #334155; font-weight: bold; font-size: 13.5px; }

        .liste th { background: #f1f5f9; color: #334155; font-size: 10.5px; padding: 6px 7px; border-bottom: 1px solid #94a3b8; }
        .liste td { padding: 5px 7px; font-size: 11px; border-bottom: 1px solid #e2e8f0; }
        .liste tr { page-break-inside: avoid; }
        .liste tfoot td, .liste .total td { border-top: 1.5px solid #334155; border-bottom: none; font-weight: bold; }
        .liste .vide { text-align: center; color: #94a3b8; padding: 14px; }
        .liste .droite, .comptes .droite { text-align: right; white-space: nowrap; }

        .arrete { margin: 14px 0 0; padding: 9px 11px; background: #f8fafc; border: 1px solid #e2e8f0; }
        .rejet { margin: 0 0 12px; padding: 9px 11px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }

        .visas { margin-top: 18px; page-break-inside: avoid; }
        .visas td { width: 33.33%; border: 1px solid #cbd5e1; padding: 8px 9px 44px; font-size: 10.5px; color: #475569; }
        .visas .role { font-weight: bold; color: #0f172a; font-size: 11px; }
    </style>
</head>
<body>
    <div class="mention">{{ $entete['mention'] }}</div>
    <div class="pied">
        <table><tr>
            <td class="qr"><img src="{{ $entete['qr'] }}" alt=""></td>
            <td style="padding-top: 5px;">
                <strong>{{ $entete['titre'] }} {{ $entete['reference'] }}</strong><br>
                Généré le {{ now()->format('d/m/Y à H:i') }}@if($entete['auteur']) par {{ $entete['auteur'] }}@endif<br>
                Scannez ce code pour vérifier que ce document est authentique.
            </td>
        </tr></table>
    </div>

    <table class="tete"><tr>
        @if($entete['logo'])<td class="logo"><img src="{{ $entete['logo'] }}" alt=""></td>@endif
        <td>
            <div class="nom">{{ $c->name }}</div>
            @if($c->slogant)<div class="petit">{{ $c->slogant }}</div>@endif
            @if($coordonnees)<div class="petit">{{ implode(', ', $coordonnees) }}</div>@endif
        </td>
        <td class="doc">
            <div class="titre">{{ $entete['titre'] }}</div>
            <div class="ref">N° {{ $entete['reference'] }}</div>
        </td>
    </tr></table>
    <div class="filet"></div>

    @yield('contenu')
</body>
</html>
