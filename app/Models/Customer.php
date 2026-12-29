<?php

namespace App\Models;

use App\Services\Push;
use App\Services\Wallet\Wallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'locale'];

    protected $hidden = ['token', 'wallet_auth', 'ref_code'];

    protected function casts(): array
    {
        return [
            'stamps' => 'integer',
            'points' => 'integer',
            'total_spent' => 'integer',
            'total_stamps' => 'integer',
            'rewards_redeemed' => 'integer',
            'last_stamp_at' => 'datetime',
            'referral_rewarded_at' => 'datetime',
            'last_relaunch_at' => 'datetime',
            'last_auto_push_at' => 'datetime',
            'wallet_google_at' => 'datetime',
            'wallet_apple_at' => 'datetime',
            'wallet_updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (Customer $c) => $c->token ??= Str::random(40));
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(StampEvent::class);
    }

    /** Le client qui a partagé son lien de parrainage. */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_by');
    }

    /** Les amis venus grâce au lien de ce client. */
    public function referrals(): HasMany
    {
        return $this->hasMany(Customer::class, 'referred_by');
    }

    /** Code public du lien de parrainage (créé à la première demande ; distinct du jeton secret de la carte). */
    public function refCode(): string
    {
        if (! $this->ref_code) {
            do {
                $code = Str::lower(Str::random(8));
            } while (static::where('ref_code', $code)->exists());
            $this->forceFill(['ref_code' => $code])->saveQuietly();
        }

        return $this->ref_code;
    }

    public function referralUrl(): string
    {
        return route('card.join', [$this->shop->slug, 'ref' => $this->refCode()]);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** Clients joignables : notifications activées sur la carte en ligne, ou carte Apple / Google Wallet. */
    public function scopeReachable($query): void
    {
        $query->where(fn ($q) => $q->whereHas('pushSubscriptions')->orWhereNotNull('wallet_google_at')->orWhereNotNull('wallet_apple_at'));
    }

    /** Solde actuel : tampons, ou points pour une carte à points. */
    public function balance(): int
    {
        return $this->shop->isPoints() ? (int) $this->points : (int) $this->stamps;
    }

    public function rewardReady(): bool
    {
        return $this->balance() >= $this->shop->goal();
    }

    /** Tampons (ou points) restant avant le cadeau. */
    public function stampsLeft(): int
    {
        return max(0, $this->shop->goal() - $this->balance());
    }

    /** Carte à points : montant d'achat restant avant le cadeau. */
    public function amountLeft(): int
    {
        return $this->shop->amountFor($this->stampsLeft());
    }

    /** Proche du cadeau (plus qu'un tampon, ou moins de 10 % des points). */
    public function almostThere(): bool
    {
        $left = $this->stampsLeft();

        return $left > 0 && $left <= $this->shop->almostLeft();
    }

    /** Heure à partir de laquelle un nouveau tampon est possible (null = maintenant). */
    public function nextStampAt(): ?Carbon
    {
        if (! $this->last_stamp_at || ! $this->shop->cooldown_minutes) {
            return null;
        }
        $next = $this->last_stamp_at->copy()->addMinutes($this->shop->cooldown_minutes);

        return $next->isFuture() ? $next : null;
    }

    /** Ajoute un tampon (sans dépasser le nombre requis). */
    public function addStamp(string $method): void
    {
        DB::transaction(function () use ($method) {
            $this->stamps = min($this->stamps + 1, $this->shop->stamps_required);
            $this->total_stamps++;
            $this->last_stamp_at = now();
            $this->save();
            $this->events()->create(['shop_id' => $this->shop_id, 'type' => 'stamp', 'method' => $method]);
        });
        Wallet::customerChanged($this);

        if (in_array($method, self::VISIT_METHODS, true)) {
            $this->rewardReferrer();
        }
    }

    /**
     * Carte à points : enregistre un achat. Points par tranche entière de DA ;
     * le solde peut dépasser le seuil (le surplus reste après la remise du cadeau). Renvoie les points gagnés.
     */
    public function addPurchase(int $amount, string $method): int
    {
        $points = $this->shop->pointsFor($amount);
        DB::transaction(function () use ($amount, $points, $method) {
            $this->points += $points;
            $this->total_spent += $amount;
            $this->total_stamps++;
            $this->last_stamp_at = now();
            $this->save();
            $this->events()->create(['shop_id' => $this->shop_id, 'type' => 'stamp', 'method' => $method, 'amount' => $amount, 'points' => $points]);
        });
        Wallet::customerChanged($this);

        if (in_array($method, self::VISIT_METHODS, true)) {
            $this->rewardReferrer();
        }

        return $points;
    }

    /** Cadeau de bienvenue ou de parrainage : un tampon, ou les points bonus d'une carte à points. */
    public function addBonus(string $method): void
    {
        if (! $this->shop->isPoints()) {
            $this->addStamp($method);

            return;
        }
        $points = max(0, (int) $this->shop->bonus_points);
        if (! $points) {
            return;
        }
        DB::transaction(function () use ($points, $method) {
            $this->points += $points;
            $this->save();
            $this->events()->create(['shop_id' => $this->shop_id, 'type' => 'stamp', 'method' => $method, 'points' => $points]);
        });
        Wallet::customerChanged($this);
    }

    /** Tampons donnés lors d'une vraie visite au commerce (pas le tampon de bienvenue ni celui du parrainage). */
    public const VISIT_METHODS = ['code', 'scan', 'manual', 'salon'];

    /**
     * Première visite d'un ami parrainé : le parrain gagne un tampon (une seule fois par ami).
     * Le tampon est donné même si le parrain a déjà tamponné aujourd'hui, sans dépasser le nombre requis.
     */
    private function rewardReferrer(): void
    {
        if (! $this->referred_by || $this->referral_rewarded_at || ! $this->shop->referralOn()) {
            return;
        }
        $done = static::whereKey($this->id)->whereNull('referral_rewarded_at')->update(['referral_rewarded_at' => now()]);
        $this->referral_rewarded_at = now();
        $referrer = $done ? $this->referrer()->where('shop_id', $this->shop_id)->first() : null;
        if (! $referrer) {
            return;
        }
        $referrer->setRelation('shop', $this->shop);
        $referrer->addBonus('referral');

        if ($this->shop->canPush()) {
            $locale = in_array($referrer->locale, $this->shop->activeLocales(), true) ? $referrer->locale : $this->shop->activeDefaultLocale();
            try {
                Push::send($referrer, $this->shop->name, $this->shop->isPoints()
                    ? __('card.referral_push_points', ['name' => $this->name, 'p' => $this->shop->bonus_points], $locale)
                    : __('card.referral_push', ['name' => $this->name], $locale));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Remet le cadeau : la carte repart à zéro (carte à points : le surplus est conservé). */
    public function redeem(string $method): void
    {
        DB::transaction(function () use ($method) {
            if ($this->shop->isPoints()) {
                $this->points = max(0, $this->points - $this->shop->goal());
            } else {
                $this->stamps = 0;
            }
            $this->rewards_redeemed++;
            $this->save();
            $this->events()->create(['shop_id' => $this->shop_id, 'type' => 'reward', 'method' => $method]);
        });
        Wallet::customerChanged($this);
    }

    public function cardUrl(): string
    {
        return route('card.show', [$this->shop->slug, $this->token]);
    }

    public function scanUrl(): string
    {
        return route('scan.short', $this->token);
    }

    /**
     * Rappel automatique à envoyer aujourd'hui (ready | one_left | absent), ou null.
     * Un seul rappel par visite : rien si un rappel est déjà parti depuis le dernier tampon.
     */
    public function autoPushKind(): ?string
    {
        $cfg = config('fidelite.push');
        $ref = $this->last_stamp_at ?? $this->created_at;
        if (! $ref || ($this->last_auto_push_at && $this->last_auto_push_at->gte($ref))) {
            return null;
        }
        if ($this->last_auto_push_at && $this->last_auto_push_at->gt(now()->subDays($cfg['auto_gap_days'] ?? 7))) {
            return null;
        }
        if ($this->rewardReady()) {
            return $ref->lt(now()->subDays($cfg['ready_after_days'] ?? 3)) ? 'ready' : null;
        }
        if ($this->almostThere() && $ref->lt(now()->subDays($cfg['one_left_after_days'] ?? 2))) {
            return 'one_left';
        }

        return $ref->lt(now()->subDays(config('fidelite.absent_days', 21))) ? 'absent' : null;
    }

    /** Texte d'un rappel automatique, dans la langue du client. */
    /** Variables utilisables dans les textes des rappels, avec leur explication pour le commerçant. */
    public const PUSH_TOKENS = [
        '{prénom}' => 'Le prénom du client, tel qu\'il l\'a donné en créant sa carte.',
        '{tampons}' => 'Le nombre de tampons (ou de points, pour une carte à points) que le client a déjà.',
        '{total}' => 'Le nombre de tampons (ou de points) nécessaires pour le cadeau (réglé dans Ma carte de fidélité).',
        '{reste_da}' => 'Carte à points : le montant d\'achat (en DA) qu\'il reste avant le cadeau.',
        '{cadeau}' => 'Le cadeau offert, dans la langue du client (réglé dans Ma carte de fidélité).',
        '{commerce}' => 'Le nom de votre commerce.',
    ];

    /**
     * Texte d'un rappel automatique, dans la langue du client :
     * celui écrit par le commerçant, sinon le texte par défaut.
     */
    public function autoPushBody(string $kind): string
    {
        $shop = $this->shop;
        $locale = in_array($this->locale, $shop->activeLocales(), true) ? $this->locale : $shop->activeDefaultLocale();
        $text = trim((string) ($shop->push_texts[$kind][$locale] ?? '')) ?: self::defaultAutoText($kind, $locale, $shop->isPoints());

        return trim(\App\Support\Bidi::forLocale(strtr($text, [
            '{prénom}' => $this->name,
            '{prenom}' => $this->name,
            '{tampons}' => (string) $this->balance(),
            '{points}' => (string) $this->balance(),
            '{total}' => (string) $shop->goal(),
            '{reste_da}' => number_format($this->amountLeft(), 0, ',', "\u{00A0}"),
            '{cadeau}' => $shop->tr('reward', $locale, $shop->activeDefaultLocale()),
            '{commerce}' => $shop->name,
            // mêmes variables écrites en arabe
            '{الاسم}' => $this->name,
            '{الطوابع}' => (string) $this->balance(),
            '{النقاط}' => (string) $this->balance(),
            '{المطلوب}' => (string) $shop->goal(),
            '{الباقي}' => number_format($this->amountLeft(), 0, ',', "\u{00A0}"),
            '{الهدية}' => $shop->tr('reward', $locale, $shop->activeDefaultLocale()),
            '{المحل}' => $shop->name,
        ]), $locale));
    }

    /** Nom arabe d'une variable (les textes arabes s'écrivent avec {الاسم}, {الطوابع}… ; les noms français marchent aussi). */
    public static function arToken(string $token, bool $points = false): string
    {
        return match ($token) {
            '{prénom}' => '{الاسم}',
            '{tampons}' => $points ? '{النقاط}' : '{الطوابع}',
            '{total}' => '{المطلوب}',
            '{reste_da}' => '{الباقي}',
            '{cadeau}' => '{الهدية}',
            '{commerce}' => '{المحل}',
            default => $token,
        };
    }

    /** Texte par défaut d'un rappel, avec les variables {…} (sert aussi d'exemple dans le formulaire). */
    public static function defaultAutoText(string $kind, string $locale, bool $points = false): string
    {
        $key = $points ? 'card.auto_'.$kind.'_points' : 'card.auto_'.$kind;

        $tokens = [':name' => '{prénom}', ':n' => '{tampons}', ':total' => '{total}', ':reward' => '{cadeau}', ':da' => '{reste_da}'];
        if ($locale === 'ar') {
            $tokens = array_map(fn ($t) => self::arToken($t, $points), $tokens);
        }

        return strtr(__($key, [], $locale), $tokens);
    }

    /** Client à relancer : absent depuis longtemps, ou à un tampon du cadeau. */
    public function relaunchReason(): ?string
    {
        if ($this->rewardReady()) {
            return 'ready';
        }
        if ($this->almostThere()) {
            return 'one_left';
        }
        $ref = $this->last_stamp_at ?? $this->created_at;
        if ($ref && $ref->lt(now()->subDays(config('fidelite.absent_days', 21)))) {
            return 'absent';
        }

        return null;
    }
}
