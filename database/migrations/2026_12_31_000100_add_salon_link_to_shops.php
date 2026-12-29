<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Liaison avec 01Salon (file d'attente / rendez-vous) : clé de liaison, page du salon, modes proposés sur la carte. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->text('salon_key')->nullable()->after('website');          // clé affichée au commerçant (chiffrée)
            $table->char('salon_key_hash', 64)->nullable()->unique()->after('salon_key');
            $table->string('salon_url')->nullable()->after('salon_key_hash'); // page du salon dans 01Salon
            $table->string('salon_name', 120)->nullable()->after('salon_url');
            $table->boolean('salon_queue')->default(false)->after('salon_name');
            $table->boolean('salon_booking')->default(false)->after('salon_queue');
            $table->timestamp('salon_linked_at')->nullable()->after('salon_booking');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropUnique(['salon_key_hash']);
            $table->dropColumn(['salon_key', 'salon_key_hash', 'salon_url', 'salon_name', 'salon_queue', 'salon_booking', 'salon_linked_at']);
        });
    }
};
