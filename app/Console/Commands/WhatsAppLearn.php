<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\Learner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Relecture de la nuit : le robot tire des leçons de ses conversations du jour (voir Learner). */
class WhatsAppLearn extends Command
{
    protected $signature = 'whatsapp:learn {--hours=24 : Conversations des N dernières heures} {--dry-run : Afficher sans enregistrer}';

    protected $description = 'Le robot WhatsApp relit ses conversations et en tire des leçons';

    public function handle(Learner $learner): int
    {
        if (! config('whatsapp.enabled') || ! config('whatsapp.learn.enabled')) {
            $this->info('Robot ou apprentissage désactivé : rien fait.');

            return self::SUCCESS;
        }
        @set_time_limit(0);

        try {
            $result = $learner->learn(now()->subHours((int) $this->option('hours')), (bool) $this->option('dry-run'));
        } catch (Throwable $e) {
            report($e);
            $this->error('Relecture impossible : '.$e->getMessage());

            return self::FAILURE;
        }
        if (! $this->option('dry-run')) {
            Cache::forever('whatsapp.learn.last_run', ['at' => now()->toIso8601String()] + $result);
        }
        $this->info("Conversations relues : {$result['read']}, leçons ajoutées : {$result['added']}, retirées : {$result['removed']}");
        foreach ($result['lessons'] ?? [] as $lesson) {
            $this->line('+ '.$lesson);
        }

        return self::SUCCESS;
    }
}
