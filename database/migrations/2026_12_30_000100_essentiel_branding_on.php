<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Formule Essentiel : mention « 01Fidélité · 01Consulting » en bas de la carte (publicité), retirée en Pro.
// Les formules enregistrées en base depuis l'admin remplacent la configuration : on corrige aussi ce réglage.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $row = DB::table('settings')->where('key', 'plans')->first();
        $plans = $row ? json_decode((string) $row->value, true) : null;
        if (! is_array($plans)) {
            return;
        }
        if (isset($plans['essentiel'])) {
            $plans['essentiel']['branding'] = true;
        }
        if (isset($plans['pro'])) {
            $plans['pro']['branding'] = false;
        }
        DB::table('settings')->where('key', 'plans')->update(['value' => json_encode($plans, JSON_UNESCAPED_UNICODE)]);
        Cache::forget('platform.settings');
    }

    public function down(): void {}
};
