<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // textes personnalisés des rappels automatiques : {ready|one_left|absent: {fr, ar, en}}
            $table->json('push_texts')->nullable()->after('push_auto');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('push_texts');
        });
    }
};
