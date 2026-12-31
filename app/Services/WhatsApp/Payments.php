<?php

namespace App\Services\WhatsApp;

use App\Models\Shop;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppPayment;
use App\Support\FlashOffer;
use Illuminate\Support\Facades\Log;

/**
 * Preuve de paiement envoyée par le client (photo du reçu BaridiMob) : l'IA la lit et écrit
 * « [[PAIEMENT: formule | montant]] ». On vérifie le montant, que la photo n'a pas déjà servi et qu'il n'y a pas
 * eu d'activation automatique récente, puis on active la formule pour un an. Chaque preuve est enregistrée :
 * le propriétaire la vérifie sur son compte et peut l'annuler depuis l'admin central.
 */
class Payments
{
    public const MARKER = '/\[\[\s*PAIEMENT\s*:\s*([^|\]]+?)\s*\|\s*([^\]]*?)\s*\]\]/iu';

    public const PLANS = ['essentiel', 'pro'];

    /** Une seule activation automatique par commerce sur cette période (jours) : au-delà, vérification humaine. */
    public const COOLDOWN_DAYS = 300;

    public function apply(WhatsAppConversation $conversation, string $text): string
    {
        if (preg_match(self::MARKER, $text, $m) !== 1) {
            return $text;
        }
        $text = trim(preg_replace(self::MARKER, '', $text));
        $plan = strtolower(trim($m[1]));
        $amount = (int) preg_replace('/\D/', '', $m[2]);

        $proof = $conversation->messages()->where('direction', 'in')->whereNotNull('media_id')->latest('id')->first();
        if ($proof && WhatsAppPayment::where('message_id', $proof->id)->exists()) {
            return $text; // reçu déjà traité
        }

        $shop = Onboarding::shopFor($conversation);
        $payment = new WhatsAppPayment([
            'conversation_id' => $conversation->id, 'shop_id' => $shop?->id, 'message_id' => $proof?->id,
            'plan' => mb_substr($plan, 0, 20), 'amount' => $amount,
            'previous_plan' => $shop?->plan, 'previous_expires_at' => $shop?->expires_at,
        ]);

        $reason = $this->refusal($shop, $plan, $amount, $proof !== null);
        if ($reason !== null) {
            $payment->fill(['status' => 'pending', 'reason' => $reason])->save();
            Log::info('WhatsApp : preuve de paiement à vérifier', ['conversation' => $conversation->id, 'raison' => $reason]);

            return $text."\n\n".'شكراً، وصلنا إثبات الدفع. سيتحقق الفريق منه ويفعّل اشتراكك في أقرب وقت.';
        }

        $flash = $plan === 'pro' && $amount < (int) config('fidelite.plans.pro.price') && FlashOffer::active();
        $from = $shop->plan === $plan && $shop->expires_at?->isFuture() && ! self::onTrial($shop) ? $shop->expires_at->copy() : now();
        $shop->forceFill(['plan' => $plan, 'expires_at' => $from->addMonths(12)->toDateString(), 'is_active' => true, 'last_reminder' => null])->save();
        if ($flash) {
            FlashOffer::take();
        }
        $payment->fill(['status' => 'activated', 'expires_at' => $shop->expires_at])->save();
        Log::info('WhatsApp : abonnement activé sur preuve de paiement', ['conversation' => $conversation->id, 'shop' => $shop->id, 'plan' => $plan, 'montant' => $amount]);

        $name = config("fidelite.plans.$plan.name", $plan);

        return $text."\n\n"."تم تفعيل اشتراكك في باقة {$name} حتى {$shop->expires_at->format('d/m/Y')}. شكراً لثقتك.";
    }

    /** Raison de ne pas activer automatiquement, ou null si tout est bon. */
    private function refusal(?Shop $shop, string $plan, int $amount, bool $hasProof): ?string
    {
        if (! $hasProof) {
            return 'pas de photo de reçu';
        }
        if (! $shop) {
            return 'aucune carte à ce numéro';
        }
        if (str_contains($plan, 'pack') || str_contains($plan, 'salon')) {
            return 'pack 01Salon + 01Fidélité : à activer par l\'équipe';
        }
        if (! in_array($plan, self::PLANS, true)) {
            return 'formule inconnue';
        }
        $price = (int) config("fidelite.plans.$plan.price");
        $flashPrice = $plan === 'pro' && FlashOffer::active() ? (int) (FlashOffer::summary()['price'] ?? 0) : 0;
        if ($amount < $price && ($flashPrice === 0 || $amount < $flashPrice)) {
            return "montant insuffisant ($amount DA pour $price DA)";
        }
        if (WhatsAppPayment::where('shop_id', $shop->id)->where('status', 'activated')
            ->where('created_at', '>=', now()->subDays(self::COOLDOWN_DAYS))->exists()) {
            return 'déjà activé automatiquement récemment';
        }

        return null;
    }

    private static function onTrial(Shop $shop): bool
    {
        return $shop->created_at && $shop->created_at->gt(now()->subDays((int) config('fidelite.trial_days') + 1));
    }

    /** Annulation depuis l'admin (reçu faux ou paiement non reçu) : le commerce retrouve sa formule et son échéance. */
    public static function cancel(WhatsAppPayment $payment): void
    {
        if ($payment->status === 'activated' && $payment->shop) {
            $payment->shop->forceFill(['plan' => $payment->previous_plan ?? $payment->shop->plan, 'expires_at' => $payment->previous_expires_at])->save();
        }
        $payment->update(['status' => 'cancelled']);
    }
}
