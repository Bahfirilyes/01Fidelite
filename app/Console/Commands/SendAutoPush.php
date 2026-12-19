<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\Push;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Rappels automatiques sur le téléphone des clients, une fois par jour :
 * cadeau prêt mais pas récupéré, plus qu'un tampon, client absent depuis longtemps.
 */
class SendAutoPush extends Command
{
    protected $signature = 'fidelite:push-auto {--via=cron}';

    protected $description = 'Envoie les rappels automatiques (notifications) aux clients';

    public function handle(): int
    {
        Cache::forever('fidelite.push.last_run', ['date' => now()->toDateString(), 'at' => now()->toIso8601String(), 'via' => $this->option('via'), 'sent' => 0]);
        if (! Push::configured()) {
            $this->warn('Clés des notifications absentes : php artisan fidelite:vapid');

            return self::SUCCESS;
        }

        $total = 0;
        Shop::where('is_active', true)->where('push_auto', true)->each(function (Shop $shop) use (&$total) {
            if (! $shop->canPush()) {
                return;
            }
            $shop->customers()->whereHas('pushSubscriptions')->chunkById(200, function ($customers) use ($shop, &$total) {
                foreach ($customers as $customer) {
                    $customer->setRelation('shop', $shop);
                    if (! $kind = $customer->autoPushKind()) {
                        continue;
                    }
                    $body = $customer->autoPushBody($kind);
                    $sent = Push::send($customer, $shop->name, $body);
                    $customer->forceFill(['last_auto_push_at' => now()])->saveQuietly();
                    $shop->pushMessages()->create(['customer_id' => $customer->id, 'kind' => $kind, 'title' => $shop->name, 'body' => $body, 'sent' => $sent]);
                    $total += $sent;
                }
            });
        });

        Cache::forever('fidelite.push.last_run', ['date' => now()->toDateString(), 'at' => now()->toIso8601String(), 'via' => $this->option('via'), 'sent' => $total]);
        $this->info("$total rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
