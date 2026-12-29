<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Compte du même commerçant dans une autre appli 01Consulting (account_id = id du compte là-bas). */
class AppLink extends Model
{
    protected $fillable = ['user_id', 'app', 'account_id', 'name'];

    protected function casts(): array
    {
        return ['sync_pending' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
