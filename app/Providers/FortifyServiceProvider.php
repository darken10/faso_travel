<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\CustomLoginResponse;
use App\Models\User;
use App\Services\Auth\Identification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, CustomLoginResponse::class);
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::loginView(function (Request $request) {
            $host = $request->getHost();

            if (str_starts_with($host, 'admin.')) {
                return view('auth.login-admin');
            }
            if (str_starts_with($host, 'compagnie.')) {
                return view('auth.login-compagnie');
            }
            return view('auth.login-client');
        });

        // Toutes les portes acceptent tous les comptes : la session est commune aux trois
        // adresses, et `dashboard` conduit ensuite chacun vers son espace. Refuser un
        // gérant sur app.* lui affichait « identifiants incorrects » avec le bon mot de passe.
        Fortify::authenticateUsing(function (Request $request): User {
            $user = app(Identification::class)->verifier((string) $request->input('email'), (string) $request->input('password'));

            if (! $user) {
                throw ValidationException::withMessages(['email' => 'Identifiant ou mot de passe incorrect.']);
            }
            if ($user->estSuspendu()) {
                throw ValidationException::withMessages(['email' => 'Ce compte est suspendu. Contactez votre administrateur.']);
            }

            return $user;
        });

        $trop = fn () => redirect()->to('/login')->withInput(request()->only('email'))
            ->withErrors(['email' => 'Trop d\'essais. Attendez une minute avant de recommencer.']);

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->response($trop)->by(Str::transliterate(Str::lower((string) $request->input(Fortify::username()))).'|'.$request->ip()),
            // Freine aussi celui qui essaie un mot de passe courant sur de nombreux comptes.
            Limit::perMinute(30)->response($trop)->by('connexion|'.$request->ip()),
        ]);

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
