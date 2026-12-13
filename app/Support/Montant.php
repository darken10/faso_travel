<?php

namespace App\Support;

use NumberFormatter;

/** Écriture des sommes sur les documents comptables. */
final class Montant
{
    public static function fcfa(int|float|null $montant): string
    {
        return $montant === null ? '–' : number_format((float) $montant, 0, ',', ' ').' F CFA';
    }

    /** Écart toujours signé : « 0 » ne doit pas se confondre avec une somme. */
    public static function ecart(?int $ecart): string
    {
        return match (true) {
            $ecart === null => '–',
            $ecart === 0 => 'Aucun',
            default => ($ecart > 0 ? '+' : '-').self::fcfa(abs($ecart)),
        };
    }

    /** Somme en toutes lettres, ou null si l'extension intl manque sur le serveur. */
    public static function enLettres(int $montant): ?string
    {
        if (! class_exists(NumberFormatter::class)) {
            return null;
        }

        $texte = (new NumberFormatter('fr', NumberFormatter::SPELLOUT))->format($montant);

        // L'apostrophe et le trait d'union typographiques n'existent pas dans les polices du PDF.
        return $texte === false ? null : mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr(strtr($texte, ["\u{2010}" => '-', "\u{00AD}" => '']), 1).' francs CFA';
    }
}
