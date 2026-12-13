<?php

namespace App\Helper;

/**
 * Forme unique d'un numéro : chiffres seuls, indicatif compris.
 *
 * Un même numéro est saisi « 70 12 34 56 », « +226 70123456 » ou « 0022670123456 » :
 * sans forme commune, un colis ne retrouverait jamais le compte de son destinataire.
 */
final class Telephone
{
    private const INDICATIF = '226';

    private const LONGUEUR_LOCALE = 8;

    /** Pays voisins dont les numéros n'ont pas huit chiffres. */
    private const LONGUEURS = ['225' => 10, '233' => 9];

    public static function normaliser(string|int|null $numero, ?string $indicatif = null): ?string
    {
        $chiffres = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $numero));

        if ($chiffres === '') {
            return null;
        }

        $indicatif = preg_replace('/\D/', '', (string) $indicatif) ?: self::INDICATIF;
        $longueur = self::LONGUEURS[$indicatif] ?? self::LONGUEUR_LOCALE;

        // `users.numero` est un entier : un numéro commençant par 0 y a perdu son zéro.
        return strlen($chiffres) > $longueur
            ? $chiffres
            : $indicatif.str_pad($chiffres, $longueur, '0', STR_PAD_LEFT);
    }

    public static function afficher(?string $numero): string
    {
        if ($numero === null || ! str_starts_with($numero, self::INDICATIF) || strlen($numero) !== 11) {
            return $numero ? '+'.$numero : '—';
        }

        return '+226 '.trim(chunk_split(substr($numero, 3), 2, ' '));
    }
}
