<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppConversation;
use App\Models\WhatsAppOrder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Commande prise par le robot : « [[COMMANDE: formule | paiement | commerce | ville | téléphone]] »
 * (formule : essentiel, pro, nfc, essentiel+nfc, pro+nfc, pack-essentiel, pack-pro ; paiement : cod ou baridimob).
 * Le prix est recalculé ici ; l'admin central la reprend dans ses « Commandes ».
 */
class Orders
{
    public const MARKER = '/\[\[\s*COMMANDE\s*:([^\]]*)\]\]/iu';

    public function apply(WhatsAppConversation $conversation, string $text): string
    {
        if (! preg_match_all(self::MARKER, $text, $all)) {
            return $text;
        }
        $text = trim(preg_replace(self::MARKER, '', $text));

        foreach ($all[1] as $raw) {
            $f = array_map('trim', explode('|', $raw)) + array_fill(0, 5, '');
            $items = strtolower(str_replace(' ', '', $f[0]));
            $plan = collect(['essentiel', 'pro'])->first(fn ($p) => str_contains($items, $p));
            if ($plan && (str_contains($items, 'pack') || str_contains($items, 'salon'))) {
                $plan = "pack_$plan"; // pack 01Salon + 01Fidélité
            }
            $nfc = str_contains($items, 'nfc');
            if (! $plan && ! $nfc) {
                Log::warning('WhatsApp : commande sans formule ni affiche, ignorée', ['conversation' => $conversation->id]);

                continue;
            }
            $payment = str_contains(strtolower($f[1]), 'baridi') ? 'baridimob' : 'cod';
            $price = ($plan ? (int) config(str_starts_with($plan, 'pack_') ? "fidelite.packs.$plan.price" : "fidelite.plans.$plan.price") : 0) + ($nfc ? (int) config('fidelite.nfc_price', 1500) : 0);
            $phone = preg_replace('/[^\d+]/', '', $f[4]) ?: self::localPhone($conversation->wa_id);

            // même commande déjà notée récemment (l'IA a répété la ligne) : pas de doublon
            if (WhatsAppOrder::where('conversation_id', $conversation->id)->where('plan', $plan)->where('nfc', $nfc)
                ->where('created_at', '>=', now()->subDays(2))->exists()) {
                continue;
            }

            $order = WhatsAppOrder::create([
                'conversation_id' => $conversation->id,
                'shop_id' => Onboarding::shopFor($conversation)?->id,
                'plan' => $plan, 'nfc' => $nfc, 'payment' => $payment, 'price' => $price,
                'shop_name' => Str::limit($f[2] ?: (Onboarding::shopFor($conversation)?->name ?? $conversation->name ?? 'Commerce'), 120, ''),
                'contact' => $conversation->name ? Str::limit($conversation->name, 120, '') : null,
                'phone' => Str::limit($phone, 30, ''),
                'city' => Str::limit($f[3] ?: '?', 120, ''),
            ]);
            Log::info('WhatsApp : commande notée', ['conversation' => $conversation->id, 'commande' => $order->id, 'paiement' => $payment]);
        }

        return $text;
    }

    /** 213555… → 0555… ; identifiant Meta sans numéro → chaîne vide. */
    private static function localPhone(string $waId): string
    {
        if (Cloud::isUserId($waId)) {
            return '';
        }

        return str_starts_with($waId, '213') ? '0'.substr($waId, 3) : $waId;
    }
}
