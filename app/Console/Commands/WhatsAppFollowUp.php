<?php

namespace App\Console\Commands;

use App\Models\WhatsAppConversation;
use App\Services\WhatsApp\Assistant;
use App\Services\WhatsApp\Outbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Relance du soir (20:15) : un message du robot aux prospects qui ont parlé de 01Fidélité dans les dernières 24 h
 * et n'ont plus répondu. Uniquement dans la fenêtre gratuite de 24 h de WhatsApp (pas de modèle payant),
 * une seule relance par silence du client, jamais si le propriétaire a pris la main.
 */
class WhatsAppFollowUp extends Command
{
    protected $signature = 'whatsapp:follow-up {--via=cron} {--dry-run : Lister sans envoyer}';

    protected $description = 'Relance du soir des prospects WhatsApp (fenêtre gratuite de 24 h)';

    public function handle(Assistant $assistant, Outbox $outbox): int
    {
        Cache::forever('whatsapp.follow_up.last_run', ['date' => now()->toDateString(), 'at' => now()->toIso8601String(), 'via' => $this->option('via')]);
        if (! config('whatsapp.enabled') || config('whatsapp.paused') || ! config('whatsapp.follow_up.enabled')) {
            $this->info('Robot coupé ou relance désactivée : rien envoyé.');

            return self::SUCCESS;
        }
        @set_time_limit(0);

        $sent = 0;
        foreach ($this->candidates() as $conversation) {
            if ($this->option('dry-run')) {
                $this->line("À relancer : {$conversation->wa_id} ({$conversation->name})");

                continue;
            }
            // marquée tout de suite : une seule relance, même si l'IA choisit de se taire ou si l'envoi échoue
            $conversation->update(['followed_up_at' => now()]);

            try {
                $text = $assistant->reply($conversation, $this->note($conversation));
                if ($text === null || Assistant::isSilence($text)) {
                    continue;
                }
                $outbox->deliver($conversation, $text);
                $sent++;
            } catch (Throwable $e) {
                Log::error('WhatsApp : relance impossible', ['conversation' => $conversation->id, 'error' => $e->getMessage()]);
            }
        }

        Log::info('WhatsApp : relance du soir', ['envoyées' => $sent, 'via' => $this->option('via')]);
        $this->info("Relances envoyées : {$sent}");

        return self::SUCCESS;
    }

    /** Prospects encore dans la fenêtre gratuite, silencieux depuis quelques heures, dont le dernier message est du robot. */
    private function candidates()
    {
        $quiet = (int) config('whatsapp.follow_up.quiet_hours', 2);

        return WhatsAppConversation::query()
            // marge d'une heure avant la fin des 24 h, pour que tous les messages partent à temps
            ->whereBetween('last_inbound_at', [now()->subHours(23), now()->subHours($quiet)])
            ->where(fn ($q) => $q->whereNull('followed_up_at')->orWhereColumn('followed_up_at', '<', 'last_inbound_at'))
            ->where(fn ($q) => $q->whereNull('bot_paused_until')->orWhere('bot_paused_until', '<', now()))
            ->orderBy('last_inbound_at')
            ->limit((int) config('whatsapp.follow_up.max', 50))
            ->get()
            ->filter(function (WhatsAppConversation $c) {
                $last = $c->messages()->latest('id')->first();
                // le robot a répondu en dernier (donc la conversation parle de 01Fidélité),
                // et le propriétaire n'a pas écrit lui-même ces dernières 24 h
                return $last && $last->direction === 'out' && $last->author === 'bot'
                    && ! $c->messages()->where('author', 'humain')->where('created_at', '>=', now()->subDay())->exists();
            });
    }

    private function note(WhatsAppConversation $conversation): string
    {
        $card = $conversation->shop
            ? "Sa carte est déjà créée (« {$conversation->shop->name} », formule {$conversation->shop->plan})."
            : "Il n'a pas encore de carte.";

        return "Relance du soir : le client n'a pas répondu depuis quelques heures. {$card} "
            .'Écris la relance selon la section « Relance du soir », ou [[SILENCE]] s\'il ne faut pas le relancer.';
    }
}
