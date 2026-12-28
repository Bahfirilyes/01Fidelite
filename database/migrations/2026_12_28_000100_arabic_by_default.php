<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cartes en arabe par défaut (décision du 28/12/2026) : tous les commerces passent en arabe par défaut,
 * et la langue enregistrée automatiquement à la création des cartes (« fr ») est oubliée.
 * Un client qui a choisi le français lui-même le garde : son choix est dans un cookie sur son téléphone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('shops')->get(['id', 'locales']) as $shop) {
            $locales = json_decode((string) $shop->locales, true) ?: [];
            if (! in_array('ar', $locales, true)) {
                array_unshift($locales, 'ar');
            }
            DB::table('shops')->where('id', $shop->id)->update(['default_locale' => 'ar', 'locales' => json_encode(array_values($locales))]);
        }
        DB::table('customers')->where('locale', 'fr')->update(['locale' => null]);

        Schema::table('users', function ($table) {
            $table->string('locale', 5)->default('ar')->after('email'); // langue de l'espace commerçant
        });
    }

    public function down(): void
    {
        Schema::table('users', fn ($table) => $table->dropColumn('locale'));
    }
};
