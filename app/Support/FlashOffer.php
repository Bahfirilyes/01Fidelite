<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Offre limitée réglée depuis l'admin central (réglage en base « flash_offer ») :
 * 1 an de Pro à un prix réduit pour les N premiers acheteurs, jusqu'à une date.
 * Le compteur est réel : chaque offre appliquée dans l'admin prend une place ; à 0 place, l'offre s'arrête.
 */
class FlashOffer
{
    public const PLAN = 'pro';

    public const MONTHS = 12;

    private const KEY = 'flash_offer';

    public static function raw(): ?array
    {
        $o = Settings::get(self::KEY);

        return is_array($o) && ! empty($o['price']) && ! empty($o['seats']) ? $o : null;
    }

    public static function left(): int
    {
        $o = self::raw();

        return $o ? max(0, (int) $o['seats'] - (int) ($o['sold'] ?? 0)) : 0;
    }

    public static function active(): bool
    {
        $o = self::raw();

        return $o !== null && self::left() > 0
            && (empty($o['until']) || today()->lte(Carbon::parse($o['until'])));
    }

    /** Résumé pour l'admin central : réglage, places prises et restantes (null si aucune offre réglée). */
    public static function summary(): ?array
    {
        if (! ($o = self::raw())) {
            return null;
        }

        return [
            'plan' => self::PLAN,
            'plan_name' => config('fidelite.plans.'.self::PLAN.'.name', 'Pro'),
            'months' => self::MONTHS,
            'price' => (int) $o['price'],
            'regular' => (int) config('fidelite.plans.pro.price', 5900),
            'seats' => (int) $o['seats'],
            'sold' => (int) ($o['sold'] ?? 0),
            'left' => self::left(),
            'until' => $o['until'] ?? null,
            'active' => self::active(),
        ];
    }

    /** Règle une nouvelle offre (le compteur repart de 0) ; null l'arrête. */
    public static function set(?array $offer): void
    {
        Settings::put([self::KEY => $offer ? [
            'price' => (int) $offer['price'],
            'seats' => (int) $offer['seats'],
            'until' => $offer['until'] ?? null,
            'sold' => 0,
        ] : null]);
    }

    /** Une place vendue (offre appliquée à un commerce). */
    public static function take(): void
    {
        $o = self::raw();
        $o['sold'] = (int) ($o['sold'] ?? 0) + 1;
        Settings::put([self::KEY => $o]);
    }

    /** Paragraphe inséré dans la consigne du robot WhatsApp. */
    public static function prompt(): string
    {
        if (! self::active() || ! ($o = self::summary())) {
            return "Aucune offre limitée en cours : n'en invente pas.";
        }
        $f = fn ($n) => number_format($n, 0, ',', "\u{00A0}");
        $date = '';
        if ($o['until']) {
            $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
            $d = Carbon::parse($o['until']);
            $date = ", jusqu'au {$d->day} {$months[$d->month - 1]} {$d->year} au plus tard";
        }

        return "**Offre limitée : 1 an de {$o['plan_name']} pour {$f($o['price'])} DA au lieu de {$f($o['regular'])} DA, "
            ."réservée aux {$o['seats']} premiers acheteurs. Il reste exactement {$o['left']} place(s){$date}.** "
            .'Donne toujours ce nombre exact de places, ne l\'arrondis pas, n\'invente pas d\'urgence. '
            .'Pour en profiter : demande le nom du commerce, l\'équipe finalise le paiement ici même.';
    }
}
