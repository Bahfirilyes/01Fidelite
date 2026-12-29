<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // synchronisation des comptes liés : changements pas encore reçus par l'autre appli, dernière erreur
        Schema::table('app_links', function (Blueprint $table) {
            $table->json('sync_pending')->nullable()->after('name');
            $table->string('sync_error', 255)->nullable()->after('sync_pending');
        });
    }

    public function down(): void
    {
        Schema::table('app_links', fn (Blueprint $table) => $table->dropColumn(['sync_pending', 'sync_error']));
    }
};
