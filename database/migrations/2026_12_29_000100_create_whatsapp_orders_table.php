<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // commandes prises par le robot WhatsApp (paiement à la livraison, affiche NFC), reprises par l'admin central
        Schema::create('whatsapp_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan', 20)->nullable();        // essentiel | pro | null (affiche NFC seule)
            $table->boolean('nfc')->default(false);
            $table->string('payment', 12);                 // cod | baridimob
            $table->unsignedInteger('price');              // total en DA, calculé ici
            $table->string('shop_name', 120);
            $table->string('contact', 120)->nullable();
            $table->string('phone', 30);
            $table->string('city', 120);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_orders');
    }
};
