<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushMessage extends Model
{
    public const KINDS = [
        'all' => 'Tous les clients',
        'one' => 'Un client',
        'absent' => 'Automatique · client absent',
        'one_left' => 'Automatique · plus qu\'un tampon',
        'ready' => 'Automatique · cadeau prêt',
    ];

    protected $fillable = ['shop_id', 'customer_id', 'kind', 'title', 'body', 'sent'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
