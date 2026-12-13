<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"></head>
<body style="font-family: Arial, sans-serif; background:#f3f4f6; padding:24px; margin:0; color:#1f2937;">
    <div style="max-width:560px; margin:0 auto; background:#fff; border-radius:8px; padding:28px;">
        <p style="margin:0 0 4px; font-size:13px; color:#6b7280;">{{ $compagnie->name }}</p>
        <h1 style="margin:0 0 18px; font-size:19px;">{{ $edition->titre }} {{ $edition->reference }}</h1>
        <p style="font-size:14px; line-height:1.5;">Bonjour {{ $destinataire }},</p>
        <p style="font-size:14px; line-height:1.5;">{{ $auteur ? $auteur.' vous transmet' : 'Voici' }} ce document. Il est joint à ce message au format PDF.</p>
        <table style="width:100%; border-collapse:collapse; margin:18px 0; font-size:14px;">
            @foreach($resume as $libelle => $valeur)
                <tr>
                    <td style="padding:7px 0; border-bottom:1px solid #e5e7eb; color:#6b7280;">{{ $libelle }}</td>
                    <td style="padding:7px 0; border-bottom:1px solid #e5e7eb; text-align:right; font-weight:bold;">{{ $valeur }}</td>
                </tr>
            @endforeach
        </table>
        <a href="{{ $lien }}" style="display:inline-block; background:#1d4ed8; color:#fff; text-decoration:none; padding:10px 18px; border-radius:6px; font-size:14px;">Ouvrir dans l'application</a>
    </div>
</body>
</html>
