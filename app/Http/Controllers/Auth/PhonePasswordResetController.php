<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OtpChannelType;
use App\Http\Controllers\Controller;
use App\Services\Auth\AuthService;
use App\Services\Auth\Identification;
use App\Support\Espaces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Throwable;

/** Mot de passe oublié : un code part par SMS ou WhatsApp, puis le client en choisit un nouveau. */
class PhonePasswordResetController extends Controller
{
    public function __construct(private readonly AuthService $auth, private readonly Identification $identification) {}

    public function showPhoneForm(): View
    {
        return view('auth.forgot-password-phone');
    }

    public function sendOtp(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'phone' => ['required', 'string', 'max:25', 'regex:/^\+?[0-9 ]{8,}$/'],
            'channel' => ['required', 'in:sms,whatsapp'],
        ], [
            'phone.required' => 'Le numéro de téléphone est requis.',
            'phone.regex' => 'Ce numéro n\'est pas valide.',
            'channel.in' => 'Canal invalide.',
        ]);

        $cle = 'reset-tel:'.$request->ip();
        if (RateLimiter::tooManyAttempts($cle, 3)) {
            return back()->withInput()->withErrors(['phone' => 'Trop de demandes. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.']);
        }
        RateLimiter::hit($cle, 300);

        $user = $this->identification->trouver($donnees['phone']);
        if ($user && ! $user->estSuspendu()) {
            try {
                $this->auth->sendPasswordResetOtp($user, OtpChannelType::from($donnees['channel']));
            } catch (Throwable $e) {
                Log::error('Code de réinitialisation non envoyé', ['user_id' => $user->id, 'erreur' => $e->getMessage()]);

                return back()->withInput()->withErrors(['phone' => 'Le code n\'a pas pu être envoyé. Essayez l\'autre canal ou réessayez plus tard.']);
            }
        }

        $request->session()->put(['reset_telephone' => $donnees['phone'], 'reset_canal' => $donnees['channel']]);

        // Même réponse que le compte existe ou non : la page ne sert pas à tester des numéros.
        return redirect()->route('password.phone.verify-form')
            ->with('status', 'Si un compte utilise ce numéro, un code vient d\'y être envoyé.');
    }

    public function showResetForm(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('reset_telephone')) {
            return redirect()->route('password.phone.form');
        }

        return view('auth.reset-password-phone', [
            'phone' => $request->session()->get('reset_telephone'),
            'channel' => $request->session()->get('reset_canal'),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'code.required' => 'Saisissez le code reçu.',
            'code.digits' => 'Le code a six chiffres.',
            'password.required' => 'Le nouveau mot de passe est requis.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'Les mots de passe ne correspondent pas.',
        ]);

        $telephone = $request->session()->get('reset_telephone');
        if (! $telephone) {
            return redirect()->route('password.phone.form');
        }

        $user = $this->identification->trouver($telephone);
        if (! $user || ! $this->auth->resetPasswordWithOtp($user, $donnees['code'], $donnees['password'])) {
            return back()->withErrors(['code' => 'Code incorrect ou expiré. Après cinq erreurs, demandez un nouveau code.']);
        }

        $request->session()->forget(['reset_telephone', 'reset_canal']);

        return redirect(Espaces::url('app', '/login'))
            ->with('status', 'Mot de passe réinitialisé. Vous pouvez vous connecter.');
    }
}
