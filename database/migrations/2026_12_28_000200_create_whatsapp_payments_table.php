<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // preuves de paiement reçues par le robot WhatsApp : activation automatique, à vérifier sur BaridiMob
        Schema::create('whatsapp_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('message_id')->nullable()->unique()->constrained('whatsapp_messages')->nullOnDelete(); // photo du reçu
            $table->string('plan', 20);
            $table->unsignedInteger('amount');
            $table->string('status', 12);                  // activated | pending | cancelled
            $table->string('reason')->nullable();          // pourquoi pas activé automatiquement
            $table->string('previous_plan', 20)->nullable();
            $table->date('previous_expires_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_payments');
    }
};
