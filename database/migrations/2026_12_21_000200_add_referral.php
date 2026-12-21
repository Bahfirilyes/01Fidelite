<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parrainage : un client partage son lien, l'ami crée sa carte avec ce lien,
 * et le parrain gagne un tampon quand l'ami reçoit son premier vrai tampon (visite au commerce).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('referral')->default(true)->after('welcome_stamp');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->string('ref_code', 12)->nullable()->unique()->after('token');
            $table->foreignId('referred_by')->nullable()->after('ref_code')->constrained('customers')->nullOnDelete();
            $table->timestamp('referral_rewarded_at')->nullable()->after('referred_by');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropColumn(['ref_code', 'referral_rewarded_at']);
        });
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('referral');
        });
    }
};
