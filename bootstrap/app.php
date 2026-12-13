<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(\App\Http\Middleware\PreparerSession::class);
        $middleware->web(
            append: [\App\Http\Middleware\RefuserCompteSuspendu::class],
            replace: [\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class => \App\Http\Middleware\VerifierOrigine::class],
        );
        // Changer son mot de passe ferme les sessions ouvertes sur les autres appareils.
        $middleware->authenticateSessions();
        // `connexion=1` suit une connexion réussie : revenir ici sans compte veut dire que
        // le navigateur n'a pas gardé le cookie. On le dit, au lieu de réafficher la page.
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->query('connexion') ? '/login?session=cookies' : '/login');
        $middleware->alias([
            'verified' => \App\Http\Middleware\ExigerCompteVerifie::class,
            'requires.compagnie' => \App\Http\Middleware\RequiresCompagnie::class,
            'panel.admin' => \App\Http\Middleware\EnsureIsAdmin::class,
            'panel.compagnie' => \App\Http\Middleware\EnsureHasWebCompagnie::class,
            'client' => \App\Http\Middleware\EnsureIsClient::class,
            // Contrôle une permission du catalogue RBAC. Bloque ou observe selon
            // config('rbac.enforce') — voir AuthorizeOrObserve.
            'can.rbac' => \App\Http\Middleware\AuthorizeOrObserve::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Gestion des erreurs pour les requêtes API
        $exceptions->renderable(function (\Throwable $e, $request) {
            if ($request->is('api/*')) {
                $statusCode = $e->getCode() >= 100 && $e->getCode() < 600
                    ? $e->getCode()
                    : 500;

                // abort(403), abort(429)… portent leur statut ici, jamais dans getCode().
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                    $statusCode = $e->getStatusCode();
                }

                $response = [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'status' => $statusCode,
                ];

                // Ajouter plus de détails en environnement de développement
                if (config('app.debug')) {
                    $response['debug'] = [
                        'exception' => get_class($e),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                        // Sans les arguments : un fichier envoyé n'est pas convertible en JSON.
                        'trace' => array_map(fn (array $t): array => \Illuminate\Support\Arr::except($t, ['args']), $e->getTrace()),
                    ];
                }

                // Gestion des erreurs de validation
                if ($e instanceof \Illuminate\Validation\ValidationException) {
                    $response['errors'] = $e->errors();
                    $statusCode = 422; // Unprocessable Entity
                }

                // Gestion des erreurs d'authentification
                if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                    $statusCode = 401; // Unauthorized
                    $response['message'] = 'Non authentifié';
                }

                // Gestion des erreurs 404
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                    $statusCode = 404;
                    $response['message'] = 'Ressource non trouvée';
                }

                // Gestion des erreurs d'autorisation
                if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                    $statusCode = 403;
                    $response['message'] = $e->getMessage() ?: 'Accès non autorisé';
                }

                // Gestion des erreurs de modèle non trouvé
                if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                    $statusCode = 404;
                    $response['message'] = 'Ressource demandée introuvable';
                }

                // Règles métier violées (ex. annuler un ticket déjà validé)
                if ($e instanceof \DomainException) {
                    $statusCode = 400;
                }

                // Arguments invalides (ex. siège hors limites / déjà pris)
                if ($e instanceof \InvalidArgumentException) {
                    $statusCode = 422;
                }

                $response['status'] = $statusCode;

                return response()->json($response, $statusCode);
            }
        });

        // Page de connexion restée ouverte au-delà de la durée de session : on
        // réaffiche le formulaire avec un jeton neuf plutôt qu'une page 419.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson() || ! $request->is('login', 'logout')) {
                return null;
            }

            // L'avis passe par l'URL et non par la session : si le navigateur refuse
            // nos cookies, un message flash serait perdu et la page se rechargerait
            // sans aucune explication.
            return redirect()->to('/login?session=expiree')
                ->withInput($request->only('email', 'remember'));
        });
    })->create();
