<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Commande prise par le robot WhatsApp (abonnement à la livraison, affiche NFC). */
class WhatsAppOrder extends Model
{
    protected $table = 'whatsapp_orders';

    protected $fillable = ['conversation_id', 'shop_id', 'plan', 'nfc', 'payment', 'price', 'shop_name', 'contact', 'phone', 'city'];

    protected function casts(): array
    {
        return ['nfc' => 'boolean', 'price' => 'integer'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }

    /** Libellé lisible : « Essentiel · 1 an + affiche NFC ». */
    public function label(): string
    {
        $parts = [];
        if ($this->plan) {
            $parts[] = config("fidelite.packs.{$this->plan}.name") ?? config("fidelite.plans.{$this->plan}.name", $this->plan);
            $parts[array_key_last($parts)] .= ' · 1 an';
        }
        if ($this->nfc) {
            $parts[] = 'affiche NFC';
        }

        return implode(' + ', $parts);
    }
}
