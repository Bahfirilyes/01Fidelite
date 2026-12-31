<?php

use Illuminate\Support\Facades\Schedule;

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels d'échéance 01Fidélité, chaque jour à 9 h (nécessite la tâche cron « schedule:run » sur le serveur)
Illuminate\Support\Facades\Schedule::command('fidelite:remind-expiring')->dailyAt('09:00');

// Rappels automatiques sur le téléphone des clients (cadeau prêt, plus qu'un tampon, client absent)
Illuminate\Support\Facades\Schedule::command('fidelite:push-auto')->dailyAt(sprintf('%02d:00', config('fidelite.push.auto_hour', 11)));

// Relance du soir des prospects WhatsApp (fenêtre gratuite de 24 h)
Illuminate\Support\Facades\Schedule::command('whatsapp:follow-up')->dailyAt(config('whatsapp.follow_up.at', '20:15'))->withoutOverlapping(60);

// Robot rallumé depuis l'admin : réponse aux messages restés sans réponse (ne fait rien si rien n'est demandé)
// relecture de la nuit : le robot apprend de ses conversations du jour
Illuminate\Support\Facades\Schedule::command('whatsapp:learn')->dailyAt(config('whatsapp.learn.at', '23:40'))->withoutOverlapping(60);
Illuminate\Support\Facades\Schedule::command('whatsapp:catch-up')->everyMinute()->withoutOverlapping(30)->runInBackground();

// comptes liés : changements de profil pas encore reçus par une autre appli (appli injoignable)
Artisan::command('apps:sync', function () {
    $this->info(\App\Apps\Sync::retry().' synchronisation(s) faite(s).');
})->purpose('Renvoyer les changements de profil en attente vers les applis liées');
Schedule::command('apps:sync')->everyFiveMinutes()->withoutOverlapping();
