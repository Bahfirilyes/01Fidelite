<?php

namespace App\Models;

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

    protected $hidden = ['token', 'wallet_auth'];

    protected function casts(): array
    {
        return [
            'stamps' => 'integer',
            'total_stamps' => 'integer',
            'rewards_redeemed' => 'integer',
            'last_stamp_at' => 'datetime',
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

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** Clients joignables : notifications activées sur la carte en ligne, ou carte Apple / Google Wallet. */
    public function scopeReachable($query): void
    {
        $query->where(fn ($q) => $q->whereHas('pushSubscriptions')->orWhereNotNull('wallet_google_at')->orWhereNotNull('wallet_apple_at'));
    }

    public function rewardReady(): bool
    {
        return $this->stamps >= $this->shop->stamps_required;
    }

    public function stampsLeft(): int
    {
        return max(0, $this->shop->stamps_required - $this->stamps);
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
    }

    /** Remet le cadeau : la carte repart à zéro. */
    public function redeem(string $method): void
    {
        DB::transaction(function () use ($method) {
            $this->stamps = 0;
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
        return route('scan.show', $this->token);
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
        if ($this->stampsLeft() === 1 && $ref->lt(now()->subDays($cfg['one_left_after_days'] ?? 2))) {
            return 'one_left';
        }

        return $ref->lt(now()->subDays(config('fidelite.absent_days', 21))) ? 'absent' : null;
    }

    /** Texte d'un rappel automatique, dans la langue du client. */
    /** Variables utilisables dans les textes des rappels, avec leur explication pour le commerçant. */
    public const PUSH_TOKENS = [
        '{prénom}' => 'Le prénom du client, tel qu\'il l\'a donné en créant sa carte.',
        '{tampons}' => 'Le nombre de tampons que le client a déjà sur sa carte.',
        '{total}' => 'Le nombre de tampons nécessaires pour le cadeau (réglé dans Ma carte de fidélité).',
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
        $text = trim((string) ($shop->push_texts[$kind][$locale] ?? '')) ?: self::defaultAutoText($kind, $locale);

        return trim(strtr($text, [
            '{prénom}' => $this->name,
            '{prenom}' => $this->name,
            '{tampons}' => (string) $this->stamps,
            '{total}' => (string) $shop->stamps_required,
            '{cadeau}' => $shop->tr('reward', $locale, $shop->activeDefaultLocale()),
            '{commerce}' => $shop->name,
        ]));
    }

    /** Texte par défaut d'un rappel, avec les variables {…} (sert aussi d'exemple dans le formulaire). */
    public static function defaultAutoText(string $kind, string $locale): string
    {
        return strtr(__('card.auto_'.$kind, [], $locale), [':name' => '{prénom}', ':n' => '{tampons}', ':total' => '{total}', ':reward' => '{cadeau}']);
    }

    /** Client à relancer : absent depuis longtemps, ou à un tampon du cadeau. */
    public function relaunchReason(): ?string
    {
        if ($this->rewardReady()) {
            return 'ready';
        }
        if ($this->stampsLeft() === 1) {
            return 'one_left';
        }
        $ref = $this->last_stamp_at ?? $this->created_at;
        if ($ref && $ref->lt(now()->subDays(config('fidelite.absent_days', 21)))) {
            return 'absent';
        }

        return null;
    }
}
