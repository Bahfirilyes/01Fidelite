<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Filet de sécurité si la tâche cron n'est pas installée : après 9 h, la première visite
 * du jour lance les rappels d'échéance et les rappels automatiques aux clients (après l'envoi de la réponse, sans ralentir la page).
 */
class RunDailyTasks
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->autoPush();
        $this->whatsAppFollowUp();
        if (now()->hour < 9) {
            return;
        }
        $last = Cache::get('fidelite.reminders.last_run');
        if (($last['date'] ?? null) === now()->toDateString()) {
            return;
        }

        try {
            Cache::lock('fidelite.reminders', 300)->get(fn () => Artisan::call('fidelite:remind-expiring', ['--via' => 'visite']));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Relance du soir WhatsApp, si la tâche cron n'a pas tourné (la fenêtre de 24 h est vérifiée par la commande). */
    private function whatsAppFollowUp(): void
    {
        if (! config('whatsapp.enabled') || now()->format('H:i') < config('whatsapp.follow_up.at', '20:15')) {
            return;
        }
        if ((Cache::get('whatsapp.follow_up.last_run')['date'] ?? null) === now()->toDateString()) {
            return;
        }

        try {
            Cache::lock('whatsapp.follow_up', 3600)->get(fn () => Artisan::call('whatsapp:follow-up', ['--via' => 'visite']));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Rappels automatiques aux clients, après l'heure prévue. */
    private function autoPush(): void
    {
        if (now()->hour < (int) config('fidelite.push.auto_hour', 11)) {
            return;
        }
        if ((Cache::get('fidelite.push.last_run')['date'] ?? null) === now()->toDateString()) {
            return;
        }

        try {
            Cache::lock('fidelite.push', 600)->get(fn () => Artisan::call('fidelite:push-auto', ['--via' => 'visite']));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
