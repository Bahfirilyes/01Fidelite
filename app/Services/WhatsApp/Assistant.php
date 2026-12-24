<?php

namespace App\Services\WhatsApp;

use Anthropic\Client;
use App\Models\WhatsAppConversation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Rédige la réponse à une conversation WhatsApp, avec Gemini ou Claude (config whatsapp.ai). */
class Assistant
{
    public function __construct(private ?Client $client = null) {}

    /** Réponse de l'IA signifiant « ce message n'est pas pour moi » : rien n'est envoyé. */
    public const SILENCE = '[[SILENCE]]';

    public static function isSilence(string $text): bool
    {
        return str_contains(strtoupper($text), self::SILENCE);
    }

    /** Réponse à envoyer, ou null si l'IA n'a rien à dire (refus, réponse vide). */
    public function reply(WhatsAppConversation $conversation): ?string
    {
        $messages = $this->messages($conversation);
        if ($messages === [] || end($messages)['role'] !== 'user') {
            return null;
        }

        return config('whatsapp.ai') === 'claude'
            ? $this->claude($conversation, $messages)
            : $this->gemini($conversation, $messages);
    }

    private function gemini(WhatsAppConversation $conversation, array $messages): ?string
    {
        $response = Http::withHeaders(['x-goog-api-key' => (string) config('whatsapp.gemini_key')])
            ->acceptJson()->timeout(30)
            // Gemini gratuit renvoie souvent 503 « high demand » (ou 429) : on réessaie après une pause
            ->retry(3, 3000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || in_array($e->response?->status(), [429, 500, 503], true), throw: false)
            // Google refuse ce serveur en IPv6 (page 403 générique), comme pour Google Wallet
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->post(sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', config('whatsapp.gemini_model')), [
                'systemInstruction' => ['parts' => [['text' => $this->systemPrompt()]]],
                'contents' => array_map(fn ($m) => [
                    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => $m['content']]],
                ], $messages),
                'generationConfig' => [
                    'maxOutputTokens' => 4096,
                    // réflexion courte : sinon plus de 60 s de réflexion avec le long message système
                    'thinkingConfig' => ['thinkingLevel' => 'low'],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Gemini : requête refusée ('.$response->status().') '.$response->body());
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->reject(fn ($part) => ! empty($part['thought']))
            ->pluck('text')->implode('');

        if (trim($text) === '') {
            Log::warning('WhatsApp : Gemini n\'a pas répondu', [
                'conversation' => $conversation->id,
                'finish' => $response->json('candidates.0.finishReason'),
                'blocked' => $response->json('promptFeedback.blockReason'),
            ]);

            return null;
        }

        return trim($text);
    }

    private function claude(WhatsAppConversation $conversation, array $messages): ?string
    {
        $response = $this->client()->beta->messages->create(
            model: config('whatsapp.model'),
            maxTokens: 8000,
            system: [
                ['type' => 'text', 'text' => $this->systemPrompt(), 'cacheControl' => ['type' => 'ephemeral']],
            ],
            messages: $messages,
            outputConfig: ['effort' => config('whatsapp.effort')],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if ($response->stopReason === 'refusal') {
            Log::warning('WhatsApp : Claude a refusé de répondre', ['conversation' => $conversation->id]);

            return null;
        }

        $text = '';
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return trim($text) !== '' ? trim($text) : null;
    }

    /** Historique au format de l'API : client = user ; bot et propriétaire = assistant. */
    private function messages(WhatsAppConversation $conversation): array
    {
        $rows = $conversation->messages()->whereNotNull('body')
            ->orderByDesc('id')->limit((int) config('whatsapp.history'))->get()->reverse();

        $messages = [];
        foreach ($rows as $row) {
            $role = $row->direction === 'in' ? 'user' : 'assistant';
            $text = $row->author === 'humain' ? '[Réponse écrite par le propriétaire] '.$row->body : $row->body;
            // messages consécutifs du même côté : regroupés en un seul tour
            if ($messages !== [] && end($messages)['role'] === $role) {
                $messages[count($messages) - 1]['content'] .= "\n".$text;
            } else {
                $messages[] = ['role' => $role, 'content' => $text];
            }
        }
        // la conversation envoyée à l'API doit commencer par le client
        while ($messages !== [] && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        return $messages;
    }

    private function systemPrompt(): string
    {
        return strtr(file_get_contents(resource_path('whatsapp/assistant.md')), [
            '{{register_url}}' => config('whatsapp.signup_url') ?: route('register'),
            '{{annual_offer}}' => \App\Support\AnnualOffer::prompt(),
            '{{activities}}' => collect(config('fidelite.activities'))->map(fn ($label, $code) => "$code ($label)")->implode(', '),
        ]);
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: config('services.anthropic.key') ?: null);
    }
}
