<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Offre spéciale annuelle (config fidelite.annual_offer) : active jusqu'à sa date de fin incluse. */
class AnnualOffer
{
    public static function active(): bool
    {
        $until = config('fidelite.annual_offer.until');

        return filled($until) && today()->lte(Carbon::parse($until))
            && (int) config('fidelite.annual_offer.price') < (int) config('fidelite.annual_offer.regular');
    }

    public static function until(): ?Carbon
    {
        return self::active() ? Carbon::parse(config('fidelite.annual_offer.until')) : null;
    }

    /** Résumé pour l'admin central (null si pas d'offre en cours). */
    public static function summary(): ?array
    {
        if (! self::active()) {
            return null;
        }
        $o = config('fidelite.annual_offer');

        return [
            'plan' => $o['plan'],
            'plan_name' => config('fidelite.plans.'.$o['plan'].'.name', $o['plan']),
            'price' => (int) $o['price'],
            'regular' => (int) $o['regular'],
            'until' => self::until()->toDateString(),
        ];
    }

    /** Paragraphe inséré dans la consigne du robot WhatsApp. */
    public static function prompt(): string
    {
        if (! ($o = self::summary())) {
            return "Aucune offre spéciale en cours : n'en propose pas.";
        }
        $f = fn ($n) => number_format($n, 0, ',', "\u{00A0}");
        $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $until = self::until();
        $date = $until->day.' '.$months[$until->month - 1].' '.$until->year;

        return "**Offre spéciale jusqu'au {$date} inclus : 1 an de {$o['plan_name']} pour {$f($o['price'])} DA au lieu de {$f($o['regular'])} DA** "
            .'(le prix de l\'Essentiel à l\'année, tout le Pro compris : clients illimités, relance WhatsApp en un clic). '
            ."Paiement en une fois pour l'année. Parle-en quand le client demande les prix, hésite entre les formules ou s'intéresse au Pro, "
            ."en rappelant la date de fin, sans insister. Pour en profiter : demande le nom du commerce, l'équipe finalise ici même. "
            ."N'invente aucune autre remise et ne prolonge jamais la date.";
    }
}
