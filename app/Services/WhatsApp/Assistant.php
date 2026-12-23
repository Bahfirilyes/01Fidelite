<?php

namespace App\Services\WhatsApp;

use Anthropic\Client;
use App\Models\WhatsAppConversation;
use Illuminate\Support\Facades\Log;

/** Rédige la réponse de Claude à une conversation WhatsApp. */
class Assistant
{
    public function __construct(private ?Client $client = null) {}

    /** Réponse à envoyer, ou null si Claude n'a rien à dire (refus, erreur). */
    public function reply(WhatsAppConversation $conversation): ?string
    {
        $messages = $this->messages($conversation);
        if ($messages === [] || end($messages)['role'] !== 'user') {
            return null;
        }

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
            '{{register_url}}' => config('whatsapp.signup_url'),
        ]);
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: config('services.anthropic.key') ?: null);
    }
}
