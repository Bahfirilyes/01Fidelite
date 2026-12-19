<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Crée les clés VAPID des notifications et les écrit dans .env (sans les afficher). */
class GenerateVapidKeys extends Command
{
    protected $signature = 'fidelite:vapid {--force : remplacer les clés existantes (les abonnements actuels ne marcheront plus)}';

    protected $description = 'Génère les clés des notifications Web Push dans .env';

    public function handle(): int
    {
        $path = base_path('.env');
        $env = file_get_contents($path);
        if (preg_match('/^VAPID_PRIVATE_KEY=.+$/m', $env) && ! $this->option('force')) {
            $this->info('Les clés existent déjà (--force pour les remplacer).');

            return self::SUCCESS;
        }

        $keys = VAPID::createVapidKeys();
        foreach (['VAPID_PUBLIC_KEY' => $keys['publicKey'], 'VAPID_PRIVATE_KEY' => $keys['privateKey']] as $k => $v) {
            $env = preg_match("/^$k=.*$/m", $env) ? preg_replace("/^$k=.*$/m", "$k=$v", $env) : rtrim($env)."\n$k=$v\n";
        }
        file_put_contents($path, $env);
        $this->info('Clés des notifications enregistrées dans .env.');

        return self::SUCCESS;
    }
}
