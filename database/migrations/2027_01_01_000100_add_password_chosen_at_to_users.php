<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Date à laquelle le commerçant a choisi son mot de passe. Dès qu'il est choisi, le lien de connexion directe
 * envoyé par le robot WhatsApp ne marche plus et le robot donne l'adresse de connexion à la place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_chosen_at')->nullable()->after('password');
        });

        // inscrits sur le site : mot de passe choisi à l'inscription
        DB::table('users')->where('email', 'not like', '%@whatsapp.invalid')->update(['password_chosen_at' => DB::raw('created_at')]);

        // comptes créés par le robot : mot de passe choisi si le compte a été modifié après sa création
        // (le choix du mot de passe met à jour updated_at ; la création ne touche que created_at)
        DB::table('users')->where('email', 'like', '%@whatsapp.invalid')->whereNull('password_chosen_at')
            ->whereColumn('updated_at', '>', 'created_at')->get(['id', 'created_at', 'updated_at'])
            ->each(function ($u) {
                if (strtotime($u->updated_at) - strtotime($u->created_at) > 5) {
                    DB::table('users')->where('id', $u->id)->update(['password_chosen_at' => $u->updated_at]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_chosen_at');
        });
    }
};
