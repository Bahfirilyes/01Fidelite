<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppConversation;
use App\Services\WhatsApp\Cloud;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Envois groupés de l'admin central : l'admin choisit les prospects et le message,
 * 01Fidélité (qui détient le numéro WhatsApp) vérifie et envoie, un prospect à la fois.
 */
class CampaignController extends Controller
{
    /**
     * Pour chaque numéro : fenêtre gratuite de 24 h ouverte ?, « stop » reçu ?, propriétaire en conversation ?,
     * et le premier mot du métier trouvé dans les messages du prospect.
     */
    public function check(Request $request)
    {
        $data = $request->validate([
            'numbers' => ['required', 'array', 'max:2000'], 'numbers.*' => ['string', 'max:32'],
            'keywords' => ['nullable', 'array', 'max:100'], 'keywords.*' => ['string', 'max:60'],
        ]);
        $convs = WhatsAppConversation::whereIn('wa_id', $data['numbers'])->get()->keyBy('wa_id');

        return collect($data['numbers'])->mapWithKeys(function (string $wa) use ($convs, $data) {
            $c = $convs[$wa] ?? null;
            if (! $c) {
                return [$wa => ['known' => false, 'window' => false, 'stop' => false, 'human' => false, 'keyword' => null]];
            }
            $text = Str::lower($c->messages()->where('direction', 'in')->pluck('body')->implode("\n"));

            return [$wa => [
                'known' => true,
                'window' => $this->inWindow($c),
                'stop' => $this->stopped($c),
                'human' => $this->ownerTalking($c),
                'keyword' => collect($data['keywords'] ?? [])->first(fn ($k) => $text !== '' && Str::contains($text, Str::lower($k))),
            ]];
        });
    }

    /** Envoie l'offre à un prospect : message libre dans la fenêtre de 24 h, sinon le modèle Meta indiqué. */
    public function send(Request $request, Cloud $cloud)
    {
        $data = $request->validate([
            'wa_id' => ['required', 'string', 'regex:/^\d{10,15}$/'],
            'name' => ['nullable', 'string', 'max:190'],
            'label' => ['required', 'string', 'max:120'],
            'text' => ['required', 'string', 'max:4000'],
            'template' => ['nullable', 'string', 'max:120'],
            'template_lang' => ['nullable', 'string', 'max:10'],
        ]);
        if (! config('whatsapp.enabled') || config('whatsapp.paused')) {
            return response()->json(['message' => 'Robot WhatsApp coupé ou en pause : rien envoyé.', 'retry' => true], 409);
        }
        $c = WhatsAppConversation::firstWhere('wa_id', $data['wa_id']);
        if ($c && $this->stopped($c)) {
            return response()->json(['message' => 'Le prospect a demandé à ne plus recevoir de messages.', 'skip' => 'stop'], 409);
        }
        if ($c && $this->ownerTalking($c)) {
            return response()->json(['message' => 'Vous parlez vous-même avec ce prospect : pas d\'envoi groupé.', 'skip' => 'humain'], 409);
        }
        $window = $c && $this->inWindow($c);
        if (! $window && blank($data['template'] ?? null)) {
            return response()->json(['message' => 'Hors de la fenêtre gratuite de 24 h et aucun modèle Meta indiqué.', 'skip' => 'fenetre'], 409);
        }

        try {
            $wamid = $window
                ? $cloud->sendText($data['wa_id'], $data['text'])
                : $cloud->sendTemplate($data['wa_id'], $data['template'], ($data['template_lang'] ?? null) ?: 'ar');
        } catch (Throwable $e) {
            return response()->json(['message' => Str::limit($e->getMessage(), 500)], 502);
        }
        // dans l'historique : le robot sait ce qui a été proposé quand le prospect répond
        $c ??= WhatsAppConversation::create(['wa_id' => $data['wa_id'], 'name' => $data['name'] ?? null]);
        $c->messages()->create(['wamid' => $wamid ?: null, 'direction' => 'out', 'author' => 'bot', 'body' => "[Offre envoyée : {$data['label']}]\n".$data['text']]);

        return ['ok' => true, 'mode' => $window ? 'texte' : 'modele', 'wamid' => $wamid];
    }

    /** Marge d'une heure avant la fin des 24 h. */
    private function inWindow(WhatsAppConversation $c): bool
    {
        return (bool) $c->last_inbound_at?->gt(now()->subHours(23));
    }

    private function stopped(WhatsAppConversation $c): bool
    {
        $words = collect(config('whatsapp.stop_words', []))->map(fn ($w) => Str::lower($w));

        return $c->messages()->where('direction', 'in')->pluck('body')->contains(function ($body) use ($words) {
            $b = Str::lower(trim((string) $body, " \t\n.!؟?"));

            return $words->contains($b) || Str::contains($b, 'stop');
        });
    }

    private function ownerTalking(WhatsAppConversation $c): bool
    {
        return $c->messages()->where('author', 'humain')->where('created_at', '>=', now()->subDay())->exists();
    }
}
