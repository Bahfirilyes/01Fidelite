<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Shop;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;

/**
 * Carte de fidélité côté client, sans application ni mot de passe :
 * la carte est retrouvée grâce à un cookie (et à son adresse secrète /k/{token}).
 */
class CardController extends Controller
{
    private const MAX_ATTEMPTS = 5;      // essais de code avant blocage
    private const LOCK_SECONDS = 900;    // durée du blocage

    /** Page d'accueil du QR code : inscription, ou redirection vers la carte déjà créée. */
    public function join(Request $request, Shop $shop)
    {
        $this->boot($request, $shop);

        if ($customer = $this->fromCookie($request, $shop)) {
            $preview = $request->query('theme');

            return redirect()->to($customer->cardUrl().($preview ? '?theme='.urlencode($preview) : ''));
        }

        return view('card.join', ['shop' => $shop, 'full' => ! $shop->acceptsNewCustomers(), 'referrer' => $this->referrer($shop, $request->query('ref'))]);
    }

    public function store(Request $request, Shop $shop)
    {
        $this->boot($request, $shop);
        abort_unless($shop->acceptsNewCustomers(), 403, __('card.full'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            // salon lié à 01Salon : le numéro sert au tour, aux rendez-vous et aux tampons automatiques
            'phone' => [$shop->salonLinked() ? 'required' : 'nullable', 'string', 'max:20'],
            'ref' => ['nullable', 'string', 'max:12'],
        ], [], ['name' => __('card.your_name'), 'phone' => __('card.your_phone')]);

        $phone = WhatsApp::normalize($data['phone'] ?? null);
        if ($shop->salonLinked() && (! $phone || strlen($phone) < 9)) {
            return back()->withInput()->withErrors(['phone' => __('card.phone_invalid')]);
        }
        if ($phone && $shop->customers()->where('phone', $phone)->exists()) {
            return back()->withInput()->withErrors(['phone' => __('card.phone_taken')]);
        }

        $customer = $shop->customers()->create([
            'name' => trim($data['name']),
            'phone' => $phone,
            'locale' => app()->getLocale(),
        ]);
        $customer->setRelation('shop', $shop);
        if ($referrer = $this->referrer($shop, $data['ref'] ?? null)) {
            $customer->forceFill(['referred_by' => $referrer->id])->saveQuietly();
        }
        if ($shop->welcome_stamp) {
            $customer->addBonus('welcome');
        }

        return $this->remember($shop, $customer, redirect()->to($customer->cardUrl())->with('ok', __('card.welcome', ['name' => $customer->name])));
    }

    public function show(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        $this->boot($request, $shop, $customer);

        $response = response()->view('card.show', [
            'shop' => $shop,
            'customer' => $customer,
            'nextAt' => $customer->nextStampAt(),
            'lockedFor' => RateLimiter::tooManyAttempts($this->lockKey($customer), self::MAX_ATTEMPTS)
                ? RateLimiter::availableIn($this->lockKey($customer)) : 0,
        ]);

        return $this->remember($shop, $customer, $response);
    }

    /** Le commerçant saisit son code sur le téléphone du client : +1 tampon. */
    public function stamp(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        $this->boot($request, $shop, $customer);
        $back = redirect()->to($customer->cardUrl());

        if (! $shop->acceptsCode()) {
            return $back->with('error', __('card.code_disabled'));
        }
        if (! $shop->isPoints() && $customer->rewardReady()) {
            return $back->with('error', __('card.already_full'));
        }
        if ($next = $customer->nextStampAt()) {
            return $back->with('error', __('card.cooldown', ['time' => $next->format('H:i')]));
        }
        if ($shop->isPoints()) {
            $amount = (int) preg_replace('/\D/', '', (string) $request->input('amount'));
            if ($amount < 1 || $amount > 10_000_000) {
                return $back->with('error', __('card.amount_missing'));
            }
            if (! $shop->pointsFor($amount)) {
                return $back->with('error', __('card.amount_small', ['step' => number_format($shop->point_step, 0, ',', "\u{00A0}")]));
            }
        }
        if ($error = $this->checkCode($request, $customer)) {
            return $back->with('error', $error);
        }

        if ($shop->isPoints()) {
            $points = $customer->addPurchase($amount, 'code');

            return $back->with('ok', $customer->rewardReady()
                    ? __('card.points_full', ['p' => $points])
                    : __('card.points_added', ['p' => $points, 'da' => number_format($customer->amountLeft(), 0, ',', "\u{00A0}")]))
                ->with('celebrate', $customer->rewardReady() ? 'reward' : 'stamp');
        }

        $customer->addStamp('code');

        return $back->with('ok', $customer->rewardReady() ? __('card.now_full') : __('card.stamped', ['n' => $customer->stampsLeft()]))
            ->with('celebrate', $customer->rewardReady() ? 'reward' : 'stamp');
    }

    /** Remise du cadeau, validée par le code du commerçant. */
    public function redeem(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        $this->boot($request, $shop, $customer);
        $back = redirect()->to($customer->cardUrl());

        if (! $customer->rewardReady()) {
            return $back->with('error', __('card.not_full'));
        }
        if (! $shop->acceptsCode()) {
            return $back->with('error', __('card.code_disabled'));
        }
        if ($error = $this->checkCode($request, $customer)) {
            return $back->with('error', $error);
        }

        $customer->redeem('code');

        return $back->with('ok', __('card.redeemed'));
    }

    /** Le téléphone du client accepte les notifications : on enregistre son abonnement. */
    public function subscribe(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        abort_unless($shop->canPush(), 403);
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);

        $customer->pushSubscriptions()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            ['endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth']],
        );
        // 5 appareils au plus par carte : on garde les plus récents
        $keep = $customer->pushSubscriptions()->latest('updated_at')->take(5)->pluck('id');
        $customer->pushSubscriptions()->whereNotIn('id', $keep)->delete();

        return response()->json(['ok' => true]);
    }

    /** Échec d'activation des notifications sur le téléphone du client : gardé dans le journal pour comprendre la cause. */
    /** Installation de la carte sur l'écran d'accueil : étapes notées dans le journal (navigateur, refus…). */
    public function installLog(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        \Illuminate\Support\Facades\Log::info('install: '.mb_substr((string) $request->input('step'), 0, 30), [
            'shop' => $shop->slug,
            'customer' => $customer->id,
            'browser' => \App\Support\InstallBrowser::detect((string) $request->userAgent()),
            'ua' => mb_substr((string) $request->userAgent(), 0, 250),
        ]);

        return response()->json(['ok' => true]);
    }

    public function pushLog(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        \Illuminate\Support\Facades\Log::warning('push: activation échouée', [
            'shop' => $shop->slug,
            'customer' => $customer->id,
            'step' => mb_substr((string) $request->input('step'), 0, 40),
            'error' => mb_substr((string) $request->input('error'), 0, 300),
            'standalone' => (bool) $request->input('standalone'),
            'ua' => mb_substr((string) $request->userAgent(), 0, 250),
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request, Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        $customer->pushSubscriptions()->where('endpoint_hash', hash('sha256', (string) $request->input('endpoint')))->delete();

        return response()->json(['ok' => true]);
    }

    public function recoverForm(Request $request, Shop $shop)
    {
        $this->boot($request, $shop);

        return view('card.recover', ['shop' => $shop]);
    }

    /** Nouveau téléphone : nom + numéro saisis à l'inscription. */
    public function recover(Request $request, Shop $shop)
    {
        $this->boot($request, $shop);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:20'],
        ], [], ['name' => __('card.your_name'), 'phone' => __('card.your_phone')]);

        $customer = $shop->customers()->where('phone', WhatsApp::normalize($data['phone']))->first();
        if (! $customer || mb_strtolower(trim($customer->name)) !== mb_strtolower(trim($data['name']))) {
            return back()->withInput()->withErrors(['phone' => __('card.not_found')]);
        }

        return $this->remember($shop, $customer, redirect()->to($customer->cardUrl())->with('ok', __('card.found')));
    }

    /** Permet « Ajouter à l'écran d'accueil » : l'icône ouvre directement la carte. */
    public function manifest(Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        $icon = fn (int $s, string $purpose) => ['src' => $shop->appIconUrl($s), 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => $purpose];

        return response()->json([
            'id' => $customer->cardUrl(),
            'name' => $shop->name,
            'short_name' => mb_substr($shop->name, 0, 12),
            'start_url' => $customer->cardUrl(),
            'scope' => $customer->cardUrl(),
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $shop->color,
            // icônes aux vraies dimensions : Chrome refuse l'installation si la taille annoncée ne correspond pas
            // icône sans fond : pas de version « maskable » (Android la découperait et remplirait le fond)
            'icons' => $shop->logo_path ? [$icon(192, 'any'), $icon(512, 'any')] : [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /* ---------- Outils ---------- */

    private function customer(Shop $shop, string $token): Customer
    {
        abort_unless($shop->isOnline(), 503);
        $customer = $shop->customers()->where('token', $token)->firstOrFail();

        return $customer->setRelation('shop', $shop);
    }

    /** Parrain désigné par le code d'un lien de parrainage (même commerce, parrainage actif). */
    private function referrer(Shop $shop, mixed $code): ?Customer
    {
        if (! is_string($code) || ! preg_match('/^[a-z0-9]{8}$/', $code) || ! $shop->referralOn()) {
            return null;
        }

        return $shop->customers()->where('ref_code', $code)->first();
    }

    private function fromCookie(Request $request, Shop $shop): ?Customer
    {
        $token = $request->cookie($this->cookieName($shop));

        return $token ? $shop->customers()->where('token', $token)->first()?->setRelation('shop', $shop) : null;
    }

    private function remember(Shop $shop, Customer $customer, $response)
    {
        return $response->withCookie(Cookie::forever($this->cookieName($shop), $customer->token));
    }

    private function cookieName(Shop $shop): string
    {
        return 'fc_'.$shop->id;
    }

    private function lockKey(Customer $customer): string
    {
        return 'stamp-code:'.$customer->id;
    }

    /** Vérifie le code commerçant ; renvoie un message d'erreur ou null. */
    private function checkCode(Request $request, Customer $customer): ?string
    {
        $key = $this->lockKey($customer);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return __('card.locked', ['min' => (int) ceil(RateLimiter::availableIn($key) / 60)]);
        }

        $code = preg_replace('/\D/', '', (string) $request->input('code'));
        if (strlen($code) !== 4 || ! hash_equals((string) $customer->shop->stamp_code, $code)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $left = RateLimiter::remaining($key, self::MAX_ATTEMPTS);

            return $left > 0 ? __('card.wrong_code', ['n' => $left]) : __('card.locked', ['min' => (int) ceil(self::LOCK_SECONDS / 60)]);
        }

        RateLimiter::clear($key);

        return null;
    }

    /** Langue de la carte : ?lang=, sinon cookie, sinon langue du client, sinon celle du commerce. */
    private function boot(Request $request, Shop $shop, ?Customer $customer = null): void
    {
        abort_unless($shop->isOnline(), 503);
        $locales = $shop->activeLocales();
        $wanted = $request->query('lang', $request->cookie('fl_lang', $customer?->locale));
        $locale = in_array($wanted, $locales, true) ? $wanted : $shop->activeDefaultLocale();
        app()->setLocale($locale);

        if ($request->query('lang') === $locale) {
            Cookie::queue(Cookie::forever('fl_lang', $locale));
            if ($customer && $customer->locale !== $locale) {
                $customer->forceFill(['locale' => $locale])->saveQuietly();
            }
        }

        // thème : celui du commerce, ou un aperçu (?theme=) réservé au commerçant connecté
        $active = $shop->activeTheme();
        $theme = $active;
        $wantedTheme = $request->query('theme');
        if (is_string($wantedTheme) && isset(config('fidelite.themes')[$wantedTheme]) && $request->user()?->shop?->is($shop)) {
            $theme = $wantedTheme;
        }
        View::share([
            'theme' => $theme,
            'themeFonts' => config("fidelite.themes.$theme.fonts").($locale === 'ar' ? '|'.config("fidelite.themes.$theme.fonts_ar") : ''),
            'themePreview' => $theme !== $active ? config("fidelite.themes.$theme.name") : null,
            'themeLocked' => ! $shop->planAllowsTheme($theme),
        ]);
    }
}
