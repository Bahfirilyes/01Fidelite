<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Le vendeur s'appelle désormais 01Consulting (et non plus 01Solutions) : réglage déjà enregistré en base.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'vendor_name')->where('value', 'like', '%01Solutions%')
                ->update(['value' => DB::raw("REPLACE(value, '01Solutions', '01Consulting')")]);
            Cache::forget('platform.settings');
        }
    }

    public function down(): void {}
};
