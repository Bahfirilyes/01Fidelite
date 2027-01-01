<?php

namespace App\Services\WhatsApp;

use App\Models\Shop;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Services\ShopFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Création de la carte par le robot : quand le prospect a donné le nom et le type de son commerce,
 * l'IA ajoute la ligne [[CARTE: nom | activité]] à sa réponse et écrit {{lien}} à la place du lien.
 * Le commerce est créé (essai Pro, sans e-mail) et {{lien}} devient un lien de connexion valable 7 jours.
 */
class Onboarding
{
    /** Domaine des adresses internes des comptes créés sur WhatsApp (.invalid : jamais une vraie boîte). */
    public const EMAIL_DOMAIN = 'whatsapp.invalid';

    private const MARKER = '/\[\[\s*CARTE\s*:\s*(.+?)\s*\|\s*([a-z_]+)\s*\]\]/iu';

    public function __construct(private ShopFactory $factory) {}

    public static function emailFor(string $waId): string
    {
        // client sans numéro (identifiant Meta « DZ.123… ») : adresse distincte des numéros
        if (Cloud::isUserId($waId)) {
            return 'wa-'.strtolower(preg_replace('/[^A-Za-z0-9]+/', '', $waId)).'@'.self::EMAIL_DOMAIN;
        }

        return 'wa'.preg_replace('/\D+/', '', $waId).'@'.self::EMAIL_DOMAIN;
    }

    public static function hasPlaceholderEmail(User $user): bool
    {
        return str_ends_with($user->email, '@'.self::EMAIL_DOMAIN);
    }

    /** Lien de connexion directe envoyé par le robot (pour le retrouver dans un texte, et le remplacer). */
    public const LINK_PATTERN = '~https?://[^\s]*/bienvenue/[^\s]*~u';

    /**
     * Lien à donner à ce commerçant : connexion directe tant qu'il n'a pas choisi de mot de passe,
     * ensuite l'adresse de connexion (numéro et mot de passe) : un lien de connexion directe ne marcherait plus.
     */
    public static function linkFor(?User $user): string
    {
        if (! $user) {
            return route('register');
        }

        return $user->hasChosenPassword() ? route('login') : self::loginLink($user);
    }

    /** Identifiant à pré-remplir sur la page de connexion : son numéro (0555…), sinon son e-mail s'il est réel. */
    public static function loginIdentifier(User $user): ?string
    {
        $number = $user->shop?->whatsapp;
        if ($number && str_starts_with($number, '213') && strlen($number) === 12) {
            return '0'.substr($number, 3);
        }
        if ($number) {
            return '+'.$number;
        }

        return self::hasPlaceholderEmail($user) ? null : $user->email;
    }

    /** Lien qui connecte directement le commerçant à son espace, valable 7 jours. */
    public static function loginLink(User $user): string
    {
        return URL::temporarySignedRoute('whatsapp.welcome', now()->addDays(7), ['user' => $user->id, 'v' => self::version($user)]);
    }

    /** Empreinte du mot de passe actuel : un lien envoyé avant un changement de mot de passe ne marche plus. */
    public static function version(User $user): string
    {
        return substr(hash_hmac('sha256', (string) $user->password, (string) config('app.key')), 0, 12);
    }

    /**
     * Commerce de ce client : la carte créée par le robot, sinon un commerce inscrit sur le site avec ce numéro WhatsApp.
     * Le second sert seulement à informer le robot et à éviter un doublon : jamais de lien de connexion directe pour lui
     * (le numéro d'un compte du site est saisi librement par le commerçant).
     */
    public static function shopFor(WhatsAppConversation $conversation): ?Shop
    {
        if ($conversation->shop) {
            return $conversation->shop;
        }
        if (Cloud::isUserId($conversation->wa_id) || ! ($phone = \App\Support\WhatsApp::normalize($conversation->wa_id))) {
            return null;
        }

        return Shop::where('whatsapp', $phone)->latest('id')->first();
    }

    /** Applique la réponse de l'IA : crée la carte si demandé, remplace {{lien}}, retire les balises. */
    public function apply(WhatsAppConversation $conversation, string $text): string
    {
        $wantsCard = preg_match(self::MARKER, $text, $m) === 1;
        $text = trim(preg_replace(self::MARKER, '', $text));

        $shop = $conversation->shop;
        // compte déjà inscrit sur le site avec ce numéro : pas de doublon, il se connecte normalement
        if (! $shop && self::shopFor($conversation)) {
            if ($wantsCard) {
                Log::info('WhatsApp : carte déjà inscrite sur le site, pas de doublon', ['conversation' => $conversation->id]);
            }

            return str_replace('{{lien}}', route('login'), preg_replace(self::LINK_PATTERN, route('login'), $text));
        }
        if (! $shop && $wantsCard) {
            $shop = $this->create($conversation, $m[1], strtolower($m[2]));
        }

        $link = self::linkFor($shop?->owner);
        // ancien lien recopié de la conversation : remplacé par le lien valable aujourd'hui
        $text = preg_replace(self::LINK_PATTERN, $link, $text);
        if (str_contains($text, '{{lien}}')) {
            return str_replace('{{lien}}', $link, $text);
        }

        // carte créée mais l'IA a oublié d'écrire {{lien}} : on ajoute le lien à la fin
        return $wantsCard && $shop ? $text."\n".$link : $text;
    }

    private function create(WhatsAppConversation $conversation, string $name, string $activity): ?Shop
    {
        $name = Str::limit(trim($name, " \t\"'«»"), 120, '');
        if ($name === '') {
            return null;
        }
        if (! array_key_exists($activity, config('fidelite.activities'))) {
            $activity = 'autre';
        }

        try {
            // carte déjà créée par le robot pour ce numéro (conversation recréée) : on la reprend.
            // Pas de reprise d'un compte du site par son numéro : ce numéro est saisi librement par le commerçant.
            $existing = User::where('email', self::emailFor($conversation->wa_id))->first()?->shop;
            $shop = $existing ?? $this->factory->create([
                'shop' => $name,
                'activity' => $activity,
                'name' => Str::limit($conversation->name ?: $name, 120, ''),
                'email' => self::emailFor($conversation->wa_id),
                'password' => Str::password(32),
                'whatsapp' => Cloud::isUserId($conversation->wa_id) ? null : $conversation->wa_id,
            ]);
            $conversation->update(['shop_id' => $shop->id]);
            Log::info('WhatsApp : carte créée par le robot', ['conversation' => $conversation->id, 'shop' => $shop->id, 'reprise' => (bool) $existing]);

            return $shop;
        } catch (Throwable $e) {
            Log::error('WhatsApp : création de la carte impossible', ['conversation' => $conversation->id, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
