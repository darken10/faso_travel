<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Règle les cookies de session sur l'adresse réellement visitée.
 *
 * `SESSION_DOMAIN` et `SESSION_SECURE_COOKIE` ne sont plus lus ici à dessein. La
 * production a été déployée avec le domaine de développement : le navigateur refusait
 * tous les cookies et aucune connexion ne tenait, sans le moindre message d'erreur.
 */
class PreparerSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $https = $request->isSecure() || $request->headers->get('X-Forwarded-Proto') === 'https';

        if (! $https && $this->doitPasserEnHttps($request)) {
            return redirect()->to('https://'.$request->getHost().$request->getRequestUri(), 301);
        }

        $domaine = $this->domaineDesCookies($request->getHost());
        config(['session.domain' => $domaine, 'session.secure' => $https]);
        // Le cookie « Se souvenir de moi » garde sa propre copie de ces réglages.
        app('cookie')->setDefaultPathAndDomain(config('session.path'), $domaine, $https, config('session.same_site'));

        $response = $next($request);

        if ($domaine !== null) {
            $this->effacerDoublon($request, $response, $https);
        }

        return $response;
    }

    /** Commun à app, compagnie et admin. Sur une autre adresse, le cookie reste propre à l'hôte. */
    private function domaineDesCookies(string $hote): ?string
    {
        $domaine = (string) config('app.domain');

        return $domaine !== '' && str_ends_with($hote, '.'.$domaine) ? '.'.$domaine : null;
    }

    /** Un mot de passe ne circule jamais en clair hors d'une machine de développement. */
    private function doitPasserEnHttps(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->is('up', 'api/*')
            && $this->domaineDesCookies($request->getHost()) !== null
            && ! in_array(strrchr((string) config('app.domain'), '.'), ['.test', '.localhost', '.local'], true);
    }

    /**
     * Un ancien cookie du même nom, posé sur l'hôte seul, est envoyé avant le nouveau et
     * le masque : le visiteur ne pourrait plus se connecter avant d'avoir vidé son navigateur.
     */
    private function effacerDoublon(Request $request, Response $response, bool $https): void
    {
        $nom = config('session.cookie');

        if (preg_match_all('/(?:^|;\s*)'.preg_quote($nom, '/').'=/', (string) $request->headers->get('cookie')) > 1) {
            $response->headers->setCookie(new Cookie($nom, null, 1, config('session.path'), null, $https));
        }
    }
}
