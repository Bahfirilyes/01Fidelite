<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Services\ImageService;
use App\Services\Wallet\Wallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Shop extends Model
{
    use HasTranslations;

    public const METHODS = ['code', 'scan', 'both'];

    protected $fillable = [
        'name', 'slug', 'activity', 'phone', 'whatsapp', 'address', 'wilaya', 'latitude', 'longitude', 'wallet_text', 'logo_path', 'color', 'theme', 'stamp_icon',
        'locales', 'default_locale', 'stamps_required', 'program', 'point_step', 'point_value', 'points_required', 'bonus_points', 'reward', 'stamp_method', 'stamp_code',
        'cooldown_minutes', 'welcome_stamp', 'referral', 'push_auto', 'push_texts', 'google_review_url', 'instagram', 'facebook', 'tiktok', 'website',
        'plan', 'expires_at', 'is_active',
    ];

    protected $hidden = ['stamp_code', 'salon_key', 'salon_key_hash'];

    protected function casts(): array
    {
        return [
            'locales' => 'array',
            'reward' => 'array',
            'stamp_code' => 'encrypted',
            'salon_key' => 'encrypted',
            'salon_queue' => 'boolean',
            'salon_booking' => 'boolean',
            'salon_linked_at' => 'datetime',
            'welcome_stamp' => 'boolean',
            'referral' => 'boolean',
            'push_auto' => 'boolean',
            'push_texts' => 'array',
            'wallet_text' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
            'free_fallback' => 'boolean',
            'expires_at' => 'date',
            'stamps_required' => 'integer',
            'point_step' => 'integer',
            'point_value' => 'integer',
            'points_required' => 'integer',
            'bonus_points' => 'integer',
            'cooldown_minutes' => 'integer',
        ];
    }

    /** Champs affichés sur les cartes Wallet : s'ils changent, les cartes des clients sont mises à jour. */
    private const WALLET_FIELDS = ['name', 'logo_path', 'color', 'reward', 'stamps_required', 'program', 'points_required', 'address', 'wilaya', 'phone', 'latitude', 'longitude', 'wallet_text', 'locales', 'default_locale', 'plan', 'expires_at'];

    protected static function booted(): void
    {
        static::updated(function (Shop $shop) {
            if ($shop->wasChanged(self::WALLET_FIELDS)) {
                Wallet::shopChanged($shop);
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function pushMessages(): HasMany
    {
        return $this->hasMany(PushMessage::class);
    }

    /** Notifications possibles : incluses dans la formule et un canal configuré (Web Push ou cartes Wallet). */
    public function canPush(): bool
    {
        return $this->allows('push') && (\App\Services\Push::configured() || Wallet::enabled($this));
    }

    public function events(): HasMany
    {
        return $this->hasMany(StampEvent::class);
    }

    /** La carte client est-elle utilisable ? (suspendu ou essai/abonnement terminé sans formule gratuite = non) */
    public function isOnline(): bool
    {
        return $this->is_active && ! $this->isLocked();
    }

    /** Au moins une échéance au-delà de l'essai d'inscription (formule payée un jour). */
    public function paidOnce(): bool
    {
        return $this->expires_at !== null && $this->created_at !== null
            && $this->expires_at->gt($this->created_at->copy()->addDays((int) config('fidelite.trial_days') + 1));
    }

    /**
     * Échéance passée et pas de formule gratuite pour ce commerce (inscrit après sa suppression) :
     * les cartes sont bloquées jusqu'au paiement. Les clients et leurs tampons sont conservés.
     */
    public function isLocked(): bool
    {
        return $this->isExpired() && ! $this->free_fallback;
    }

    /** Jours restants avant l'échéance (0 = dernier jour, négatif = expiré, null = sans limite). */
    public function daysLeft(): ?int
    {
        return $this->expires_at === null ? null : (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay(), false);
    }

    public function expiresSoon(): bool
    {
        $d = $this->daysLeft();

        return $d !== null && $d >= 0 && $d <= config('fidelite.expiring_days', 7);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->endOfDay()->isPast();
    }

    /* ---------- Formule ---------- */

    /** Formule réellement appliquée : la formule gratuite après l'échéance (anciens inscrits seulement). */
    public function activePlan(): string
    {
        $plans = config('fidelite.plans');
        $fallback = config('fidelite.fallback_plan', 'gratuit');
        $plan = $this->isExpired() && $this->free_fallback ? $fallback : $this->plan;

        return isset($plans[$plan]) ? $plan : array_key_first($plans);
    }

    public function planConfig(): array
    {
        return config('fidelite.plans')[$this->activePlan()];
    }

    public function planName(): string
    {
        return $this->planConfig()['name'];
    }

    /** Option incluse dans la formule (stats, relaunch, links, branding). */
    public function allows(string $feature): bool
    {
        return (bool) ($this->planConfig()[$feature] ?? false);
    }

    /** Parrainage actif : inclus dans la formule et activé par le commerçant. */
    public function referralOn(): bool
    {
        return $this->allows('referral') && $this->referral;
    }

    /** Image des tampons : celle choisie, ou la coche si elle n'existe plus ou si le logo a été retiré. */
    public function stampIcon(): string
    {
        $icon = $this->stamp_icon;
        if (! isset(config('fidelite.stamp_icons')[$icon]) || ($icon === 'logo' && ! $this->logo_path)) {
            return 'check';
        }

        return $icon;
    }

    /** Image proposée par défaut selon l'activité du commerce. */
    public static function defaultStampIcon(?string $activity): string
    {
        foreach (config('fidelite.stamp_icons') as $key => $icon) {
            if ($activity && in_array($activity, $icon['activities'] ?? [], true)) {
                return $key;
            }
        }

        return 'check';
    }

    /** Le thème fait-il partie de la formule ? (themes null = tous) */
    public function planAllowsTheme(string $theme): bool
    {
        $themes = $this->planConfig()['themes'] ?? null;

        return $themes === null || in_array($theme, $themes, true);
    }

    /** Thème affiché aux clients : celui choisi, s'il existe et reste inclus dans la formule. */
    public function activeTheme(): string
    {
        return isset(config('fidelite.themes')[$this->theme]) && $this->planAllowsTheme($this->theme) ? $this->theme : 'classique';
    }

    /** Limite de la formule ; null = illimité. */
    public function limit(string $key): ?int
    {
        return $this->planConfig()[$key] ?? null;
    }

    /** Peut-on inscrire un nouveau client ? */
    public function acceptsNewCustomers(): bool
    {
        $max = $this->limit('max_customers');

        return $max === null || $this->customers()->count() < $max;
    }

    public function planLocales(): array
    {
        return $this->planConfig()['locales'] ?? array_keys(config('fidelite.locales'));
    }

    /** Langues réellement proposées sur la carte (choix du commerce ∩ formule). */
    public function activeLocales(): array
    {
        $active = array_values(array_intersect($this->locales ?: [], $this->planLocales()));

        return $active ?: [in_array($this->default_locale, $this->planLocales(), true) ? $this->default_locale : $this->planLocales()[0]];
    }

    public function activeDefaultLocale(): string
    {
        $active = $this->activeLocales();

        return in_array($this->default_locale, $active, true) ? $this->default_locale : $active[0];
    }

    /* ---------- Carte ---------- */

    public const PROGRAMS = ['stamps', 'points'];

    /** Carte à points selon le montant dépensé (sinon : carte à tampons). */
    public function isPoints(): bool
    {
        return $this->program === 'points';
    }

    /** Tampons ou points nécessaires pour le cadeau. */
    public function goal(): int
    {
        return max(1, $this->isPoints() ? (int) $this->points_required : (int) $this->stamps_required);
    }

    /** Points gagnés pour un achat : par tranche entière de point_step DA. */
    public function pointsFor(int $amount): int
    {
        return intdiv(max(0, $amount), max(1, (int) $this->point_step)) * max(1, (int) $this->point_value);
    }

    /** Montant d'achat (DA) nécessaire pour gagner N points. */
    public function amountFor(int $points): int
    {
        return (int) ceil(max(0, $points) / max(1, (int) $this->point_value)) * max(1, (int) $this->point_step);
    }

    /** Montant d'achat total pour obtenir le cadeau. */
    public function goalAmount(): int
    {
        return $this->amountFor($this->goal());
    }

    /** Colonne du solde des clients selon le programme. */
    public function balanceColumn(): string
    {
        return $this->isPoints() ? 'points' : 'stamps';
    }

    /** « Proche du cadeau » : plus qu'un tampon, ou moins de 10 % des points. */
    public function almostLeft(): int
    {
        return $this->isPoints() ? max(1, (int) ceil($this->goal() * 0.1)) : 1;
    }


    public function acceptsCode(): bool
    {
        return in_array($this->stamp_method, ['code', 'both'], true);
    }

    public function acceptsScan(): bool
    {
        return in_array($this->stamp_method, ['scan', 'both'], true);
    }

    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** Liens affichés sur la carte (vides si non inclus dans la formule). */
    public function links(): array
    {
        if (! $this->allows('links')) {
            return [];
        }

        return array_filter([
            'google' => $this->google_review_url,
            'instagram' => $this->instagram,
            'facebook' => $this->facebook,
            'tiktok' => $this->tiktok,
            'website' => $this->website,
        ]);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /**
     * Icône carrée du commerce (écran d'accueil, notifications, affiche).
     * Les logos envoyés avant la création des icônes retombent sur le logo lui-même.
     */
    /** Icône carrée d'écran d'accueil (couleur du commerce, logo centré), 180, 192 ou 512 px. */
    public function appIconUrl(int $size = 192): string
    {
        return route('card.icon', [$this, $size, \App\Services\AppIcon::version($this)]);
    }

    public function iconUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }
        $icon = ImageService::iconPath($this->logo_path);

        return Storage::disk('public')->exists($icon) ? Storage::disk('public')->url($icon) : $this->logoUrl();
    }

    /** Logo nettement plus large que haut (il contient en général déjà le nom du commerce). */
    public function logoIsWide(): bool
    {
        if (! $this->logo_path) {
            return false;
        }

        return once(function () {
            $size = @getimagesize(Storage::disk('public')->path($this->logo_path));

            return $size && $size[1] > 0 && $size[0] / $size[1] >= 1.8;
        });
    }

    /* ---------- 01Salon ---------- */

    /** Lié à 01Salon : la carte du client affiche aussi la file et les rendez-vous du salon (une seule carte). */
    public function salonLinked(): bool
    {
        return filled($this->salon_url) && $this->salon_linked_at !== null && filled($this->salon_key);
    }

    /** Adresse de l'API « carte » du salon : https://…/s/{slug} → https://…/api/card/{slug}. */
    public function salonApi(): ?string
    {
        if (! $this->salon_url || ! preg_match('~^(.*)/s/([^/?#]+)/?$~', $this->salon_url, $m)) {
            return null;
        }

        return $m[1].'/api/card/'.$m[2];
    }

    public static function findBySalonKey(?string $key): ?self
    {
        return $key ? static::where('salon_key_hash', hash('sha256', $key))->first() : null;
    }

    public function publicUrl(): string
    {
        return route('card.join', $this->slug);
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'commerce';
        $slug = $base;
        $i = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
