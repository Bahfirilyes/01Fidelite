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

    /** Balise ajoutée par l'IA : « [[VIDEO]] » = démonstration complète, « [[VIDEO: clé]] » = vidéo de formation. */
    public const VIDEO = '[[VIDEO]]';

    private const VIDEO_MARKER = '/\[\[\s*VID[EÉ]O\s*(?::\s*([a-z0-9_-]*)\s*)?\]\]/iu';

    /**
     * Retire les balises vidéo. $wantsVideo : démonstration demandée ; $videos : clés des vidéos de formation demandées
     * (dans l'ordre, sans doublon, connues de config('whatsapp.videos')).
     */
    public static function extractVideo(string $text, ?bool &$wantsVideo = null, ?array &$videos = null): string
    {
        $wantsVideo = false;
        $videos = [];
        preg_match_all(self::VIDEO_MARKER, $text, $m);
        foreach ($m[1] as $key) {
            $key = strtolower(trim($key));
            if ($key === '' || $key === 'demo') {
                $wantsVideo = true;
            } elseif (config("whatsapp.videos.$key") && ! in_array($key, $videos, true)) {
                $videos[] = $key;
            }
        }

        return trim(preg_replace(self::VIDEO_MARKER, '', $text));
    }

    /** Adresse publique de la vidéo de démonstration (null : pas de vidéo). */
    public static function demoVideoUrl(): ?string
    {
        if ($url = config('whatsapp.demo_video')) {
            return $url;
        }

        return is_file(public_path('video/01fidelite-demo.mp4')) ? asset('video/01fidelite-demo.mp4') : null;
    }

    /** Vidéo de formation : [adresse publique, légende], ou null si le fichier manque. */
    public static function trainingVideo(string $key): ?array
    {
        $video = config("whatsapp.videos.$key");
        if (! $video || ! is_file(public_path($video['file']))) {
            return null;
        }

        return [asset($video['file']), $video['caption'] ?? null];
    }

    /**
     * Réponse « humaine » : sans émoji, découpée en petits messages (paragraphes séparés par une ligne vide),
     * 4 au plus : au-delà, la fin est regroupée dans le dernier.
     *
     * @return list<string>
     */
    /**
     * Nombres collés : dans un message arabe, WhatsApp affiche de droite à gauche les groupes séparés
     * par une espace (« 3 500 » devient « 500 3 », un numéro « 0555 12 34 56 » est inversé).
     */
    public static function joinNumbers(string $text): string
    {
        return preg_replace('/(?<=\d)[ \x{00A0}\x{202F}\x{2009}](?=\d)/u', '', $text);
    }

    public static function parts(string $text): array
    {
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2300}-\x{23FF}\x{FE0F}\x{200D}\x{20E3}]/u', '', $text);
        $parts = array_values(array_filter(array_map(
            fn ($p) => trim(preg_replace('/[ \t]{2,}/', ' ', $p)),
            preg_split('/\R\s*\R/u', trim($text))
        ), fn ($p) => $p !== ''));

        if (count($parts) > 4) {
            $parts = [...array_slice($parts, 0, 3), implode("\n\n", array_slice($parts, 3))];
        }

        return $parts;
    }

    /** Temps de frappe d'un message (secondes), comme une personne : plus long pour un long message. */
    public static function typingDelay(string $part): float
    {
        $cps = (float) config('whatsapp.typing_cps');
        if ($cps <= 0) {
            return 0;
        }

        return max((float) config('whatsapp.typing_min'), min((float) config('whatsapp.typing_max'), mb_strlen($part) / $cps));
    }

    /** Pause avant un message qui suit un autre : temps de frappe, plus un temps de relecture au hasard, plus ou moins 20 %. */
    public static function humanDelay(string $part, bool $first): float
    {
        $typing = self::typingDelay($part);
        if ($typing <= 0) {
            return 0;
        }
        [$min, $max] = array_pad((array) config('whatsapp.typing_pause', [2, 6]), 2, 0);
        $pause = $first ? 0 : $min + (mt_rand() / mt_getrandmax()) * max(0, $max - $min);

        return ($typing + $pause) * (0.8 + 0.4 * (mt_rand() / mt_getrandmax()));
    }

    public static function isSilence(string $text): bool
    {
        return str_contains(strtoupper($text), self::SILENCE);
    }

    /** Réponse à envoyer, ou null si l'IA n'a rien à dire (refus, réponse vide). */
    public function reply(WhatsAppConversation $conversation, ?string $note = null): ?string
    {
        $messages = $this->messages($conversation);
        // consigne interne (relance du soir) : ajoutée comme dernier tour, invisible pour le client
        if ($note !== null && $messages !== []) {
            $note = '[Note interne, le client ne la voit pas] '.$note;
            if (end($messages)['role'] === 'user') {
                $messages[count($messages) - 1]['content'] .= "\n\n".$note;
            } else {
                $messages[] = ['role' => 'user', 'content' => $note, 'images' => []];
            }
        }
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
                'systemInstruction' => ['parts' => [['text' => $this->systemPrompt()."\n\n".$this->clientContext($conversation)]]],
                'contents' => array_map(fn ($m) => [
                    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [
                        ...array_map(fn ($img) => ['inline_data' => ['mime_type' => $img['mime'], 'data' => $img['data']]], $m['images'] ?? []),
                        ['text' => $m['content']],
                    ],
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
                ['type' => 'text', 'text' => $this->clientContext($conversation)],
            ],
            messages: array_map(fn ($m) => [
                'role' => $m['role'],
                'content' => empty($m['images']) ? $m['content'] : [
                    ...array_map(fn ($img) => ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $img['mime'], 'data' => $img['data']]], $m['images']),
                    ['type' => 'text', 'text' => $m['content']],
                ],
            ], $messages),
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

    /** Demande ponctuelle hors conversation (relecture de la nuit) : une consigne, un texte, la réponse brute. */
    public function ask(string $system, string $prompt): ?string
    {
        if (config('whatsapp.ai') === 'claude') {
            $response = $this->client()->beta->messages->create(
                model: config('whatsapp.model'),
                maxTokens: 4000,
                system: $system,
                messages: [['role' => 'user', 'content' => $prompt]],
                outputConfig: ['effort' => config('whatsapp.effort')],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
            if ($response->stopReason === 'refusal') {
                return null;
            }
            $text = '';
            foreach ($response->content as $block) {
                if ($block->type === 'text') {
                    $text .= $block->text;
                }
            }

            return trim($text) ?: null;
        }

        $response = Http::withHeaders(['x-goog-api-key' => (string) config('whatsapp.gemini_key')])
            ->acceptJson()->timeout(90)
            ->retry(3, 5000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || in_array($e->response?->status(), [429, 500, 503], true), throw: false)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->post(sprintf('https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent', config('whatsapp.gemini_model')), [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['maxOutputTokens' => 4096, 'responseMimeType' => 'application/json'],
            ]);
        if ($response->failed()) {
            throw new RuntimeException('Gemini : requête refusée ('.$response->status().') '.$response->body());
        }

        return trim(collect($response->json('candidates.0.content.parts', []))
            ->reject(fn ($part) => ! empty($part['thought']))->pluck('text')->implode('')) ?: null;
    }

    /** Historique au format de l'API : client = user ; bot et propriétaire = assistant. */
    private function messages(WhatsAppConversation $conversation): array
    {
        $rows = $conversation->messages()->whereNotNull('body')
            ->orderByDesc('id')->limit((int) config('whatsapp.history'))->get()->reverse();

        // seules les dernières photos du client sont jointes (les plus anciennes restent « [Photo] »)
        $withImage = $rows->filter(fn ($row) => $row->direction === 'in' && $row->media_id)
            ->take(-max(0, (int) config('whatsapp.images', 3)))->pluck('id')->all();

        $messages = [];
        foreach ($rows as $row) {
            $role = $row->direction === 'in' ? 'user' : 'assistant';
            $text = $row->author === 'humain' ? '[Réponse écrite par le propriétaire] '.$row->body : $row->body;
            // liens de connexion déjà envoyés : masqués, pour que le robot écrive {{lien}} au lieu de recopier un lien périmé
            $text = preg_replace(Onboarding::LINK_PATTERN, '{{lien}}', $text);
            $image = in_array($row->id, $withImage, true) ? app(Media::class)->image($row) : null;
            if ($row->media_id && ! $image) {
                $text = str_replace('[Photo]', '[Photo que tu ne peux pas afficher]', $text);
            }
            // messages consécutifs du même côté : regroupés en un seul tour
            if ($messages !== [] && end($messages)['role'] === $role) {
                $messages[count($messages) - 1]['content'] .= "\n\n".$text;
            } else {
                $messages[] = ['role' => $role, 'content' => $text, 'images' => []];
            }
            if ($image) {
                $messages[count($messages) - 1]['images'][] = $image;
            }
        }
        // la conversation envoyée à l'API doit commencer par le client
        while ($messages !== [] && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        return $messages;
    }

    /** Fiche du client pour le robot : sa carte, sa commande en cours, et les questions déjà posées. */
    private function clientContext(WhatsAppConversation $conversation): string
    {
        return "## Ce client\n\n".$this->shopContext($conversation).$this->orderContext($conversation).$this->salonContext($conversation).$this->askedContext($conversation);
    }

    /** Mots qui disent « salon » (coiffure, barbier, esthétique), en français, en arabe et en darija. */
    public const SALON_WORDS = '/(coiff|barb|salon de beaut|esth[ée]ti|institut|onglerie|ongles|manucure|hammam|spa\b|حلا[قّ]|حلاقة|كوافير|كوافور|تجميل|حمام|اظافر|أظافر|barber|hair|beauty)/iu';

    /** Salon de coiffure ou d'esthétique pas encore informé du pack 01Salon + 01Fidélité : le rappeler au robot maintenant. */
    private function salonContext(WhatsAppConversation $conversation): string
    {
        $shop = Onboarding::shopFor($conversation);
        $isSalon = in_array($shop?->activity, ['coiffeur', 'beaute', 'hammam'], true)
            || $conversation->messages()->where('direction', 'in')->latest('id')->limit(30)->pluck('body')
                ->contains(fn ($b) => $b && preg_match(self::SALON_WORDS, $b));
        if (! $isSalon) {
            return '';
        }
        $offered = $conversation->messages()->where('direction', 'out')->where('body', 'like', '%01Salon%')->exists();

        return $offered
            ? "\n- **Salon** (coiffure ou esthétique) : le pack 01Salon + 01Fidélité lui a déjà été présenté ; ne le représente pas, sauf s'il en reparle.\n"
            : "\n- **C'est un salon** (coiffure ou esthétique) et tu ne lui as pas encore parlé du pack 01Salon + 01Fidélité : **présente-le dans cette réponse** (voir « Pack 01Salon + 01Fidélité »), après avoir répondu à sa question, en écrivant bien le mot 01Salon.\n";
    }

    private function shopContext(WhatsAppConversation $conversation): string
    {
        $shop = Onboarding::shopFor($conversation);
        if (! $shop) {
            return "Aucune carte à son numéro pour l'instant : tu peux lui proposer de la créer.\n";
        }

        $customers = $shop->customers()->count();
        $plan = $shop->planName();
        $until = $shop->expires_at ? ' jusqu\'au '.$shop->expires_at->format('d/m/Y') : '';
        $source = $conversation->shop_id ? 'créée par toi dans cette conversation' : 'créée par le commerçant lui-même sur le site';

        return "**Il a déjà une carte** : « {$shop->name} », {$source}, formule {$plan}{$until}, {$customers} client(s) inscrit(s).\n"
            ."- Ne lui propose jamais de créer une carte et n'écris jamais la ligne [[CARTE: …]] : il en a déjà une.\n"
            ."- Aide-le à s'en servir : il se connecte sur ".route('login')." (e-mail ou numéro WhatsApp, et son mot de passe), "
            ."puis menu « Paramètres », section « Affiche QR code », pour imprimer son affiche QR (A4, A5 ou A6) et la poser à la caisse. "
            .($customers === 0 ? "Il n'a encore aucun client : le plus utile est de l'aider à poser l'affiche et à inscrire ses premiers clients.\n" : "\n")
            .$this->accessContext($shop, (bool) $conversation->shop_id)
            ."- Mot de passe oublié : dis-lui que l'équipe le lui renvoie ici très vite.\n";
    }

    /** Comment il revient dans son espace : lien de connexion directe, ou numéro et mot de passe une fois celui-ci choisi. */
    private function accessContext(\App\Models\Shop $shop, bool $createdHere): string
    {
        if (! $createdHere || ! $shop->owner) {
            return '';
        }
        if ($shop->owner->hasChosenPassword()) {
            return "- **Il a déjà choisi son mot de passe** (le ".$shop->owner->password_chosen_at->format('d/m à H:i')."). "
                ."Le lien de connexion directe ne marche donc plus, c'est voulu (sécurité). S'il n'arrive pas à entrer ou redemande un lien : "
                ."donne-lui l'adresse ".route('login')." (ou écris {{lien}}, qui devient cette adresse), à ouvrir avec son numéro WhatsApp et le mot de passe qu'il a choisi. "
                ."Ne parle pas de navigateur ni de Safari : ce n'est pas la cause. Ne promets jamais un « nouveau lien » qui connecte directement.\n";
        }

        return "- Il n'a pas encore choisi de mot de passe : pour revenir dans son espace, écris {{lien}} (un lien de connexion directe, valable 7 jours, lui sera envoyé).\n";
    }

    /** Commande déjà notée : le robot ne redemande pas les coordonnées. */
    private function orderContext(WhatsAppConversation $conversation): string
    {
        $order = \App\Models\WhatsAppOrder::where('conversation_id', $conversation->id)
            ->where('created_at', '>=', now()->subDays(30))->latest('id')->first();
        if (! $order) {
            return '';
        }
        $payment = $order->payment === 'cod' ? 'en espèces à la livraison' : 'par BaridiMob';

        return "\n**Sa commande est déjà notée** le {$order->created_at->format('d/m')} : {$order->label()}, {$order->price} DA, paiement {$payment}, {$order->city}.\n"
            ."- Ne lui redemande pas ses coordonnées et ne réécris pas la ligne [[COMMANDE: …]] : l'équipe l'appelle pour confirmer.\n"
            ."- Réponds simplement à ses questions. S'il veut changer quelque chose, dis que l'équipe le notera en l'appelant.\n";
    }

    /**
     * Questions que le robot a déjà posées ces dernières 48 h : combien de fois, et combien de messages du client
     * depuis la dernière fois (pour la reposer plus tard, sans la répéter à chaque message).
     */
    private function askedContext(WhatsAppConversation $conversation): string
    {
        $rows = $conversation->messages()->whereIn('author', ['bot', 'client'])->where('created_at', '>=', now()->subHours(48))
            ->latest('id')->limit(30)->get(['author', 'body'])->reverse()->values();

        $asked = [];
        $clientSince = 0;
        foreach ($rows as $row) {
            if ($row->author === 'client') {
                foreach ($asked as $q => $info) {
                    $asked[$q]['since']++;
                }

                continue;
            }
            // les adresses (liens de connexion…) ne sont pas des questions, même avec un « ? »
            preg_match_all('/[^.!؟?\n]*[؟?]/u', preg_replace('~https?://\S+~u', '', (string) $row->body), $m);
            foreach ($m[0] as $q) {
                $q = trim($q);
                if (mb_strlen($q) >= 8) {
                    $asked[$q] = ['times' => ($asked[$q]['times'] ?? 0) + 1, 'since' => 0];
                }
            }
        }
        if ($asked === []) {
            return '';
        }
        $lines = collect($asked)->take(-6)->map(function ($info, $q) {
            $when = $info['since'] === 0 ? 'dans ton dernier message' : "il y a {$info['since']} message(s) du client";

            return "- « {$q} » : posée {$info['times']} fois, la dernière {$when}"
                .($info['times'] >= 2 ? ' : ne la repose plus' : ($info['since'] < 3 ? ' : trop tôt pour la reposer' : ' : tu peux la rappeler une fois, en fin de message'));
        })->implode("\n");

        return "\n**Questions que tu lui as déjà posées** (ne les répète pas à chaque message ; s'il pose une autre question, réponds d'abord à sa question) :\n{$lines}\n";
    }

    private function systemPrompt(): string
    {
        return strtr(file_get_contents(resource_path('whatsapp/assistant.md')), [
            '{{register_url}}' => config('whatsapp.signup_url') ?: route('register'),
            '{{annual_offer}}' => \App\Support\AnnualOffer::prompt(),
            '{{flash_offer}}' => \App\Support\FlashOffer::prompt(),
            '{{rip}}' => (string) config('whatsapp.payment_rip'),
            '{{owner_phone}}' => (string) config('whatsapp.owner_phone'),
            '{{price_essentiel}}' => number_format((int) config('fidelite.plans.essentiel.price'), 0, '', ''),
            '{{price_pro}}' => number_format((int) config('fidelite.plans.pro.price'), 0, '', ''),
            '{{price_pack_essentiel}}' => number_format((int) config('fidelite.packs.pack_essentiel.price'), 0, '', ''),
            '{{price_pack_pro}}' => number_format((int) config('fidelite.packs.pack_pro.price'), 0, '', ''),
            '{{activities}}' => collect(config('fidelite.activities'))->map(fn ($label, $code) => "$code ($label)")->implode(', '),
        ]).Learner::promptSection();
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: config('services.anthropic.key') ?: null);
    }
}
