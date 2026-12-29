<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // comptes liés « Mes applications » : profil synchronisé entre les applis 01Consulting
        \App\Apps\Sync::boot();
        // réglages de la plateforme saisis dans l'admin (table settings)
        \App\Support\Settings::apply();
    }
}
