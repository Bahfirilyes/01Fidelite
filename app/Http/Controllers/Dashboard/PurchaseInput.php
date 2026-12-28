<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\Customer;
use Illuminate\Http\Request;

/** Carte à points, côté commerçant (scan ou liste des clients) : enregistre le montant d'un achat. */
final class PurchaseInput
{
    /** Renvoie [clé du message flash, message] pour back()->with(...). */
    public static function apply(Request $request, Customer $customer, string $method): array
    {
        $shop = $customer->shop;
        $amount = (int) preg_replace('/\D/', '', (string) $request->input('amount'));
        if ($amount < 1 || $amount > 10_000_000) {
            return ['error', __('Indiquez le montant de l\'achat, en DA.')];
        }
        if (! $shop->pointsFor($amount)) {
            return ['error', __('Montant trop faible : il faut au moins :a pour gagner des points.', ['a' => self::da($shop->point_step)])];
        }
        $points = $customer->addPurchase($amount, $method);

        return ['status', $customer->rewardReady()
            ? __('Achat de :a enregistré : +:p points. :name a atteint :goal points, son cadeau est prêt !', ['a' => self::da($amount), 'p' => $points, 'name' => $customer->name, 'goal' => $shop->goal()])
            : __('Achat de :a enregistré : +:p points pour :name (:n/:goal). Encore :left avant le cadeau.', ['a' => self::da($amount), 'p' => $points, 'name' => $customer->name, 'n' => $customer->points, 'goal' => $shop->goal(), 'left' => self::da($customer->amountLeft())])];
    }

    public static function da(int $n): string
    {
        return number_format($n, 0, ',', "\u{00A0}").' '.__('DA');
    }
}
