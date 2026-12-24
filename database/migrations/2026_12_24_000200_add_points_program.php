<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programme « points selon le montant dépensé » (en plus de la carte à tampons) :
 * le commerçant saisit le montant de l'achat, le client gagne des points par tranche de DA,
 * et reçoit le cadeau (ex. bon d'achat) quand il atteint le seuil. Le surplus est conservé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $t) {
            $t->string('program', 10)->default('stamps')->after('stamps_required');   // stamps | points
            $t->unsignedInteger('point_step')->default(100)->after('program');          // tranche en DA
            $t->unsignedSmallInteger('point_value')->default(1)->after('point_step');   // points par tranche
            $t->unsignedInteger('points_required')->default(200)->after('point_value'); // points pour le cadeau
            $t->unsignedInteger('bonus_points')->default(10)->after('points_required'); // bienvenue et parrainage
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->unsignedInteger('points')->default(0)->after('stamps');
            $t->unsignedBigInteger('total_spent')->default(0)->after('points');
        });
        Schema::table('stamp_events', function (Blueprint $t) {
            $t->unsignedInteger('amount')->nullable()->after('method');
            $t->unsignedInteger('points')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('stamp_events', fn (Blueprint $t) => $t->dropColumn(['amount', 'points']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['points', 'total_spent']));
        Schema::table('shops', fn (Blueprint $t) => $t->dropColumn(['program', 'point_step', 'point_value', 'points_required', 'bonus_points']));
    }
};
