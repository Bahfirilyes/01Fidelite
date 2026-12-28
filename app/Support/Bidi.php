<?php

namespace App\Support;

/**
 * Chiffres dans un texte arabe (de droite à gauche) : un espace entre deux nombres les fait permuter
 * (« 20 000 » devient « 000 20 », « 3 / 10 » devient « 10 / 3 »). On les colle pour qu'ils restent un seul nombre.
 */
class Bidi
{
    public static function numbers(string $text): string
    {
        return preg_replace([
            '/(\d)[ \x{202F}](?=\d{3}\b)/u', // séparateur de milliers → espace insécable
            '/(\d)\s*\/\s*(?=\d)/u',          // 3 / 10 → 3/10
            '/(\d) %/u',                      // 10 % → 10%
        ], ["$1\u{00A0}", '$1/', '$1%'], $text);
    }

    /** Texte à afficher dans cette langue : corrigé seulement pour l'arabe. */
    public static function forLocale(string $text, ?string $locale): string
    {
        return $locale === 'ar' ? self::numbers($text) : $text;
    }

    /** Texte libre (message du commerçant) : corrigé s'il contient de l'arabe. */
    public static function auto(string $text): string
    {
        return preg_match('/\p{Arabic}/u', $text) ? self::numbers($text) : $text;
    }
}
