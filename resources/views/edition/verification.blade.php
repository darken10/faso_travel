@php
    $edition = $resultat['edition'] ?? null;
    $exemplaire = $resultat['exemplaire'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Vérification d'un document</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-800">
    <main class="max-w-lg mx-auto px-4 py-10">
        @if(! $edition)
            <div class="bg-white border border-red-200 rounded-xl p-6">
                <h1 class="text-xl font-semibold text-red-700">Document inconnu</h1>
                <p class="mt-2 text-sm text-gray-600">Aucun document ne correspond à ce code. Ne vous fiez pas à ce papier et contactez la compagnie.</p>
            </div>
        @else
            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                <div class="px-6 py-5 bg-green-50 border-b border-green-100">
                    <h1 class="text-xl font-semibold text-green-800">Document authentique</h1>
                    <p class="mt-1 text-sm text-green-900">Il a bien été édité par {{ $edition->compagnie->name }}.</p>
                </div>
                <div class="px-6 py-5">
                    <p class="font-semibold text-gray-900">{{ $edition->titre }}</p>
                    <p class="text-sm text-gray-600">N° {{ $edition->reference }}</p>
                    <p class="mt-3 text-sm text-gray-700">
                        @if(! $exemplaire)
                            Copie de consultation affichée à l'écran. Elle ne vaut pas original.
                        @elseif($exemplaire->rang === null)
                            Copie transmise le {{ $exemplaire->created_at->format('d/m/Y à H:i') }}.
                        @else
                            {{ $exemplaire->mention() }}, imprimé le {{ $exemplaire->created_at->format('d/m/Y à H:i') }}.
                        @endif
                    </p>
                    @if($resultat['remplace'])
                        <p class="mt-3 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">Les chiffres ont changé depuis l'édition de ce papier. Demandez la version actuelle à la compagnie.</p>
                    @endif

                    <h2 class="mt-5 text-sm font-semibold text-gray-900">Comparez avec votre papier</h2>
                    <dl class="mt-2 divide-y divide-gray-100 text-sm">
                        @foreach($resultat['resume'] as $libelle => $valeur)
                            <div class="flex justify-between gap-4 py-2"><dt class="text-gray-500">{{ $libelle }}</dt><dd class="text-right font-medium">{{ $valeur }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="mt-4 text-sm text-gray-600">Si un montant est différent, le papier a été modifié.</p>
                </div>
            </div>
        @endif
    </main>
</body>
</html>
