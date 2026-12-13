<?php

namespace App\DTOs\Auth;

use App\Enums\OtpChannelType;
use App\Enums\SexeUser;

/**
 * Inscription publique. Le rôle et la compagnie n'y figurent jamais : ce serait laisser
 * un inconnu choisir ses droits.
 */
readonly class RegisterDTO
{
    public function __construct(
        public string $name,
        public ?string $email,
        public string $password,
        public ?string $first_name = null,
        public ?string $last_name = null,
        public ?SexeUser $sexe = null,
        public ?int $numero = null,
        public ?string $numero_identifiant = null,
        public ?OtpChannelType $verification_method = null,
    ) {}

    public static function fromRequest(array $validated): self
    {
        return new self(
            name: $validated['name'],
            email: $validated['email'] ?? null,
            password: $validated['password'],
            first_name: $validated['first_name'] ?? null,
            last_name: $validated['last_name'] ?? null,
            sexe: isset($validated['sexe']) ? SexeUser::tryFrom($validated['sexe']) : null,
            numero: $validated['numero'] ?? null,
            numero_identifiant: $validated['numero_identifiant'] ?? null,
            verification_method: isset($validated['verification_method'])
                ? OtpChannelType::tryFrom($validated['verification_method'])
                : null,
        );
    }
}
