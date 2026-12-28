<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Preuve de paiement reçue par le robot WhatsApp (activée automatiquement ou à vérifier). */
class WhatsAppPayment extends Model
{
    protected $table = 'whatsapp_payments';

    protected $fillable = ['conversation_id', 'shop_id', 'message_id', 'plan', 'amount', 'status', 'reason', 'previous_plan', 'previous_expires_at', 'expires_at'];

    protected function casts(): array
    {
        return ['previous_expires_at' => 'date', 'expires_at' => 'date'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
