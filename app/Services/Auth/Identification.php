<?php

namespace App\Services\Auth;

use App\Helper\Telephone;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/** Vérifie un identifiant, email ou téléphone, et son mot de passe. */
class Identification
{
    /** Empreinte d'un mot de passe inconnu de tous. */
    private static ?string $leurre = null;

    public function verifier(string $identifiant, string $motDePasse): ?User
    {
        $user = $this->trouver($identifiant);

        // Même durée que le compte existe ou non : le temps de réponse ne révèle rien.
        $correct = Hash::check($motDePasse, $user?->password ?? self::$leurre ??= Hash::make(bin2hex(random_bytes(16))));

        return $user && $correct ? $user : null;
    }

    public function trouver(string $identifiant): ?User
    {
        $identifiant = trim($identifiant);

        if (str_contains($identifiant, '@')) {
            return User::where('email', $identifiant)->first();
        }

        $numero = Telephone::normaliser($identifiant);

        // Les comptes enregistrent le numéro local ; le client tape parfois l'indicatif.
        return $numero === null ? null : User::whereIn('numero', array_unique([
            (int) preg_replace('/\D/', '', $identifiant),
            (int) preg_replace('/^226(?=\d{8}$)/', '', $numero),
        ]))->first();
    }
}
