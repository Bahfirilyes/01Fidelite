<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('activity', 30)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('address', 190)->nullable();
            $table->string('wilaya', 60)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('color', 7)->default('#068fd9');
            $table->json('locales')->nullable();
            $table->string('default_locale', 2)->default('fr');

            // carte de fidélité
            $table->unsignedTinyInteger('stamps_required')->default(10);
            $table->json('reward')->nullable();                 // {fr, ar, en}
            $table->string('stamp_method', 10)->default('both'); // code | scan | both
            $table->text('stamp_code');                         // code commerçant à 4 chiffres (chiffré)
            $table->unsignedSmallInteger('cooldown_minutes')->default(180);
            $table->boolean('welcome_stamp')->default(false);   // 1er tampon offert à l'inscription

            // liens affichés sur la carte
            $table->string('google_review_url')->nullable();
            $table->string('instagram')->nullable();
            $table->string('facebook')->nullable();
            $table->string('tiktok')->nullable();
            $table->string('website')->nullable();

            // abonnement
            $table->string('plan', 20)->default('gratuit');
            $table->date('expires_at')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->string('last_reminder', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->char('token', 40)->unique();
            $table->string('name', 80);
            $table->string('phone', 20)->nullable();
            $table->string('locale', 2)->nullable();
            $table->unsignedTinyInteger('stamps')->default(0);       // tampons de la carte en cours
            $table->unsignedInteger('total_stamps')->default(0);
            $table->unsignedInteger('rewards_redeemed')->default(0);
            $table->timestamp('last_stamp_at')->nullable();
            $table->timestamp('last_relaunch_at')->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'phone']);
            $table->index(['shop_id', 'last_stamp_at']);
        });

        Schema::create('stamp_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);    // stamp | reward
            $table->string('method', 10);  // code | scan | manual | welcome
            $table->timestamp('created_at')->useCurrent();
            $table->index(['shop_id', 'created_at']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('stamp_events');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('shops');
    }
};
