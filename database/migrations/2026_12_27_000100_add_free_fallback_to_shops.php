<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // inscrits avant la fin de la formule gratuite : ils y repassent à l'échéance au lieu d'être bloqués
            $table->boolean('free_fallback')->default(false)->after('expires_at');
        });
        DB::table('shops')->update(['free_fallback' => true]);
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('free_fallback');
        });
    }
};
