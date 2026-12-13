<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;

/**
 * Protection contre les formulaires envoyés par un autre site.
 *
 * Le navigateur indique lui-même d'où part une requête, et une page tierce ne peut pas
 * falsifier cette information. Quand la requête vient de notre propre adresse, le jeton
 * n'apporte rien de plus : une page restée ouverte toute la nuit fonctionne donc encore,
 * sans erreur 419. Dans tous les autres cas, le jeton reste exigé.
 */
class VerifierOrigine extends ValidateCsrfToken
{
    protected function tokensMatch($request): bool
    {
        return $this->vientDeLaMemeAdresse($request) || parent::tokensMatch($request);
    }

    private function vientDeLaMemeAdresse(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');

        // Absent en http et sur les vieux navigateurs : l'en-tête Origin prend le relais.
        if ($site !== null && $site !== 'same-origin') {
            return false;
        }

        $origine = parse_url((string) $request->headers->get('Origin'));

        return is_array($origine) && isset($origine['host'])
            && strcasecmp($origine['host'].(isset($origine['port']) ? ':'.$origine['port'] : ''), $request->getHttpHost()) === 0;
    }
}
