<?php

namespace App\Console\Commands;

use App\Jobs\ReplyToWhatsApp;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Rattrapage quand le robot est rallumé : il répond aux clients dont le dernier message est resté sans réponse
 * pendant qu'il était coupé. Seulement dans la fenêtre gratuite de 24 h de WhatsApp, jamais aux conversations
 * où le propriétaire a pris la main. Lancé par la tâche cron (chaque minute, seulement si demandé par l'admin).
 */
class WhatsAppCatchUp extends Command
{
    public const FLAG = 'whatsapp.catch_up';

    protected $signature = 'whatsapp:catch-up {--force : Lancer même sans demande de l\'admin} {--dry-run : Lister sans répondre}';

    protected $description = 'Répondre aux messages WhatsApp restés sans réponse pendant que le robot était coupé';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->option('dry-run') && ! Cache::pull(self::FLAG)) {
            return self::SUCCESS; // rien demandé
        }
        if (! config('whatsapp.enabled') || config('whatsapp.paused')) {
            $this->info('Robot coupé : rien envoyé.');

            return self::SUCCESS;
        }
        @set_time_limit(0);

        $done = 0;
        foreach (self::pending() as $message) {
            if ($this->option('dry-run')) {
                $this->line("Sans réponse : conversation {$message->conversation_id}, depuis {$message->created_at}");

                continue;
            }
            ReplyToWhatsApp::dispatchSync($message->id, self::note($message));
            $done++;
        }
        Cache::forever('whatsapp.catch_up.last_run', ['at' => now()->toIso8601String(), 'count' => $done]);
        $this->info("$done conversation(s) rattrapée(s).");

        return self::SUCCESS;
    }

    /** Dernier message de chaque client resté sans réponse, dans la fenêtre de 24 h, les plus anciens d'abord. */
    public static function pending(): Collection
    {
        $hours = (float) config('whatsapp.catch_up_hours', 23.5);

        return WhatsAppConversation::where('last_inbound_at', '>=', now()->subMinutes((int) ($hours * 60)))
            ->where(fn ($q) => $q->whereNull('bot_paused_until')->orWhere('bot_paused_until', '<', now()))
            ->orderBy('last_inbound_at')->limit(50)->get()
            ->map(fn ($c) => $c->messages()->latest('id')->first())
            ->filter(fn (?WhatsAppMessage $m) => $m && $m->direction === 'in')
            ->values();
    }

    /** Consigne au robot : le client attend depuis un moment, une courte excuse suffit. */
    private static function note(WhatsAppMessage $message): ?string
    {
        $minutes = (int) $message->created_at->diffInMinutes(now());
        if ($minutes < 30) {
            return null;
        }
        $wait = $minutes < 120 ? "$minutes minutes" : intdiv($minutes, 60).' heures';

        return "Ce client attend ta réponse depuis $wait. Commence par une très courte excuse pour le retard "
            .'(une demi-phrase, naturelle), puis réponds normalement à ses messages. Si ses messages ne concernent pas 01Fidélité, réponds [[SILENCE]].';
    }
}
