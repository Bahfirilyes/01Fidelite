<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cartes Apple Wallet / Google Wallet et alerte de proximité :
 * position du commerce, texte de l'alerte, suivi des cartes ajoutées, appareils Apple à prévenir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('wilaya');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->json('wallet_text')->nullable()->after('push_texts');   // {fr, ar, en} : texte de l'alerte de proximité
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->char('wallet_auth', 32)->nullable()->after('token');     // jeton du service Apple Wallet
            $table->timestamp('wallet_google_at')->nullable();               // carte ajoutée à Google Wallet
            $table->timestamp('wallet_apple_at')->nullable();                // carte Apple Wallet téléchargée
            $table->string('wallet_message', 190)->nullable();               // dernier message du commerce (affiché sur la carte)
            $table->timestamp('wallet_updated_at')->nullable();              // dernière modification de la carte Wallet
        });

        Schema::create('wallet_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64);
            $table->string('push_token', 100);
            $table->timestamps();
            $table->unique(['device_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_devices');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['wallet_auth', 'wallet_google_at', 'wallet_apple_at', 'wallet_message', 'wallet_updated_at']));
        Schema::table('shops', fn (Blueprint $t) => $t->dropColumn(['latitude', 'longitude', 'wallet_text']));
    }
};
