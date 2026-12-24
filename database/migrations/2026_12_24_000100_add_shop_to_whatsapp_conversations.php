<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // commerce créé par le robot pour ce prospect (une seule carte par numéro WhatsApp)
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->foreignId('shop_id')->nullable()->after('name')->constrained('shops')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shop_id');
        });
    }
};
