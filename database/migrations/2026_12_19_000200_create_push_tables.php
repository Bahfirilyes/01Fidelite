<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notifications sur le téléphone des clients (Web Push). */
return new class extends Migration
{
    public function up(): void
    {
        // un client peut avoir plusieurs téléphones / navigateurs abonnés
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 200);
            $table->string('auth', 100);
            $table->timestamps();
        });

        // historique des envois (manuels et automatiques)
        Schema::create('push_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // null = tous les clients
            $table->string('kind', 12);    // all | one | absent | one_left | ready
            $table->string('title', 80);
            $table->string('body', 240);
            $table->unsignedInteger('sent')->default(0);
            $table->timestamps();
            $table->index(['shop_id', 'created_at']);
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('push_auto')->default(true)->after('welcome_stamp');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('last_auto_push_at')->nullable()->after('last_relaunch_at');
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('last_auto_push_at'));
        Schema::table('shops', fn (Blueprint $t) => $t->dropColumn('push_auto'));
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_subscriptions');
    }
};
