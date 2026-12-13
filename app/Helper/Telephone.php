<?php

namespace App\Helper;

/**
 * Forme unique d'un numéro : chiffres seuls, indicatif compris.
 *
 * Un même numéro est saisi « 70 12 34 56 », « +226 70123456 » ou « 0022670123456 » :
 * sans forme commune, la recherche échoue et le SMS d'arrivée part au mauvais format.
 */
final class Telephone
{
    private const INDICATIF = '226';

    private const LONGUEUR_LOCALE = 8;

    public static function normaliser(?string $numero): ?string
    {
        $chiffres = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $numero));

        if ($chiffres === '') {
            return null;
        }

        // Un numéro local n'a jamais plus de huit chiffres au Burkina : au-delà, l'indicatif y est déjà.
        return strlen($chiffres) > self::LONGUEUR_LOCALE
            ? $chiffres
            : self::INDICATIF.$chiffres;
    }

    public static function afficher(?string $numero): string
    {
        if ($numero === null || ! str_starts_with($numero, self::INDICATIF) || strlen($numero) !== 11) {
            return $numero ? '+'.$numero : '—';
        }

        return '+226 '.trim(chunk_split(substr($numero, 3), 2, ' '));
    }
}
