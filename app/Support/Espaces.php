<?php

namespace App\Support;

/**
 * Adresses des trois espaces web : app, compagnie et admin.
 *
 * Le schéma et le port viennent de la requête en cours, jamais de `APP_URL` : un réglage
 * oublié au déploiement enverrait sinon un compte connecté en https vers une page http,
 * où son cookie de session n'est pas transmis.
 */
final class Espaces
{
    public static function url(string $espace, string $chemin = '/'): string
    {
        $requete = request();
        $port = $requete->getPort();
        $portHabituel = $requete->isSecure() ? 443 : 80;

        return $requete->getScheme().'://'.$espace.'.'.config('app.domain')
            .($port && (int) $port !== $portHabituel ? ':'.$port : '')
            .'/'.ltrim($chemin, '/');
    }
}
