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
            return ['error', 'Indiquez le montant de l\'achat, en DA.'];
        }
        if (! $shop->pointsFor($amount)) {
            return ['error', 'Montant trop faible : il faut au moins '.self::da($shop->point_step).' pour gagner des points.'];
        }
        $points = $customer->addPurchase($amount, $method);

        return ['status', $customer->rewardReady()
            ? "Achat de ".self::da($amount)." enregistré : +{$points} points. {$customer->name} a atteint {$shop->goal()} points, son cadeau est prêt !"
            : "Achat de ".self::da($amount)." enregistré : +{$points} points pour {$customer->name} ({$customer->points}/{$shop->goal()}). Encore ".self::da($customer->amountLeft()).' avant le cadeau.'];
    }

    public static function da(int $n): string
    {
        return number_format($n, 0, ',', ' ').' DA';
    }
}
