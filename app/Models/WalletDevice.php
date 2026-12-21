<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** iPhone (ou Apple Watch) qui a une carte Apple Wallet : prévenu par APNs quand la carte change. */
class WalletDevice extends Model
{
    protected $fillable = ['customer_id', 'device_id', 'push_token'];
}
