<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\ShopFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * API d'administration (contrat commun aux produits 01Consulting) : comptes clients.
 * Appelée uniquement par l'admin central, avec le jeton ADMIN_API_TOKEN.
 */
class AccountController extends Controller
{
    /** Nombre de clients à partir duquel un nouveau commerce n'est plus « à accompagner ». */
    private const ONBOARDED = 5;

    private const FILTERS = ['all', 'expiring', 'expired', 'suspended', 'unlimited', 'onboarding'];

    /** Description du produit : libellés, formules, durées, champs de formulaire. */
    public function meta()
    {
        return [
            'product' => ['key' => 'fidelite', 'name' => '01Fidélité', 'account' => 'commerce', 'accounts' => 'commerces'],
            'delete_warning' => 'Le commerce, ses clients et leurs tampons seront effacés. Les cartes de fidélité des clients et l\'affiche QR imprimée ne fonctionneront plus.',
            'plans' => collect(config('fidelite.plans'))->map(fn ($p) => ['name' => $p['name'], 'tagline' => $p['tagline'] ?? ''])->all(),
            'trial_days' => (int) config('fidelite.trial_days'),
            'trial_plan' => config('fidelite.trial_plan'),
            'login_url' => route('login'),
            // offre spéciale en cours (bouton « appliquer l'offre » dans l'admin central), ou null
            'annual_offer' => \App\Support\AnnualOffer::summary(),
            'flash_offer' => \App\Support\FlashOffer::summary(),
            // champs propres au produit dans le formulaire de création
            'create_fields' => [
                ['key' => 'activity', 'label' => 'Activité', 'type' => 'select', 'options' => config('fidelite.activities'), 'required' => false],
            ],
            // réglages des formules (page Plateforme de l'admin central)
            'plan_fields' => [
                ['key' => 'name', 'label' => 'Nom affiché', 'type' => 'text', 'required' => true],
                ['key' => 'tagline', 'label' => 'Accroche', 'type' => 'text'],
                ['key' => 'max_customers', 'label' => 'Clients max', 'type' => 'number', 'nullable' => true, 'placeholder' => 'illimité'],
                ['key' => 'locales', 'label' => 'Langues', 'type' => 'multi', 'options' => config('fidelite.locales')],
                ['key' => 'themes', 'label' => 'Thèmes de la page client', 'type' => 'multi', 'options' => collect(config('fidelite.themes'))->map->name->all(), 'null_means_all' => true],
                ['key' => 'stats', 'label' => 'Statistiques détaillées', 'type' => 'bool'],
                ['key' => 'links', 'label' => 'Avis Google et réseaux sociaux sur la carte', 'type' => 'bool'],
                ['key' => 'relaunch', 'label' => 'Clients à relancer sur WhatsApp', 'type' => 'bool'],
                ['key' => 'push', 'label' => 'Notifications aux clients (message à tous, rappels automatiques)', 'type' => 'bool'],
                ...(\App\Services\Wallet\Wallet::active() ? [['key' => 'wallet', 'label' => 'Carte Apple / Google Wallet et alerte de proximité', 'type' => 'bool']] : []),
                ['key' => 'referral', 'label' => 'Parrainage entre clients', 'type' => 'bool'],
                ['key' => 'branding', 'label' => 'Mention « 01Fidélité » sur la carte', 'type' => 'bool'],
            ],
            // réglages propres au produit (en plus des réglages communs)
            'setting_fields' => [
                ['key' => 'fallback_plan', 'label' => 'Formule après l\'échéance', 'type' => 'select', 'options' => collect(config('fidelite.plans'))->map->name->all(), 'hint' => 'Seulement pour les commerces inscrits avant le 27/12/2026. Les autres sont bloqués à l\'échéance jusqu\'au paiement.'],
                ['key' => 'absent_days', 'label' => 'Client « absent » après (jours)', 'type' => 'number', 'min' => 3, 'max' => 180],
            ],
        ];
    }

    public function index(Request $request)
    {
        $filter = in_array($request->query('f'), self::FILTERS, true) ? $request->query('f') : 'all';
        $today = now()->toDateString();
        $soon = now()->addDays(config('fidelite.expiring_days', 7))->toDateString();

        $scopes = [
            'all' => fn ($q) => $q,
            'expiring' => fn ($q) => $q->where('is_active', true)->whereBetween('expires_at', [$today, $soon]),
            'expired' => fn ($q) => $q->where('is_active', true)->where('expires_at', '<', $today),
            'suspended' => fn ($q) => $q->where('is_active', false),
            'unlimited' => fn ($q) => $q->whereNull('expires_at'),
            // à accompagner : inscrits depuis moins de 30 jours, moins de 5 clients sur leur carte
            'onboarding' => fn ($q) => $q->where('is_active', true)->where('created_at', '>=', now()->subDays(30))
                ->has('customers', '<', self::ONBOARDED),
        ];
        $counts = collect($scopes)->map(fn ($scope) => $scope(Shop::query())->count());

        $page = Shop::with('owner')
            ->withCount(['customers', 'events as stamps_30' => fn ($q) => $q->where('type', 'stamp')->where('created_at', '>=', now()->subDays(30))])
            ->tap($scopes[$filter])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->q.'%')
                ->orWhere('slug', 'like', '%'.$request->q.'%')
                ->orWhere('wilaya', 'like', '%'.$request->q.'%')
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', '%'.$request->q.'%'))))
            ->when(in_array($filter, ['expiring', 'expired'], true), fn ($q) => $q->orderBy('expires_at'), fn ($q) => $q->latest())
            ->paginate(30);

        return [
            'data' => $page->getCollection()->map(fn (Shop $s) => $this->present($s))->values(),
            'counts' => $counts,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    public function store(Request $request, ShopFactory $factory)
    {
        $data = $request->validate([
            'account_name' => ['required', 'string', 'max:120'],
            'activity' => ['nullable', Rule::in(array_keys(config('fidelite.activities')))],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'plan' => ['required', Rule::in(array_keys(config('fidelite.plans')))],
            'duration' => ['required', Rule::in(['trial', '1', '3', '6', '12', 'unlimited'])],
        ], [], ['account_name' => 'nom du commerce', 'name' => 'nom du gérant', 'duration' => 'durée']);

        $password = $this->newPassword();
        $shop = $factory->create([
            'shop' => $data['account_name'],
            'activity' => $data['activity'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $password,
            'whatsapp' => $data['whatsapp'] ?? null,
            'plan' => $data['plan'],
            'expires_at' => $this->expiry($data['duration']),
        ]);

        return response()->json(['account' => $this->present($shop->fresh('owner')), 'credentials' => $this->credentials($shop, $password)], 201);
    }

    public function update(Request $request, Shop $shop)
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('fidelite.plans')))],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['required', 'boolean'],
        ]);
        $shop->update([
            'plan' => $data['plan'],
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => (bool) $data['is_active'],
        ]);

        return ['account' => $this->present($shop->fresh('owner')), 'message' => "« {$shop->name} » mis à jour."];
    }

    /** Offre spéciale payée : passe sur la formule de l'offre pour 12 mois de plus (depuis l'échéance si elle n'est pas passée). */
    public function applyOffer(Request $request, Shop $shop)
    {
        $flash = $request->input('type') === 'flash';
        if ($flash) {
            // offre limitée : seulement s'il reste une place ; la place est prise à l'application
            abort_unless(\App\Support\FlashOffer::active(), 422, 'Plus de place pour l\'offre limitée, ou offre terminée.');
            $offer = \App\Support\FlashOffer::summary();
        } else {
            $offer = \App\Support\AnnualOffer::summary();
            abort_unless($offer, 422, 'Aucune offre spéciale en cours.');
        }

        // échéance future d'une formule payée : on prolonge ; essai, formule gratuite ou expiré : à partir d'aujourd'hui
        $from = $shop->plan === $offer['plan'] && $shop->expires_at?->isFuture() && ! $this->onTrial($shop) ? $shop->expires_at->copy() : now();
        $shop->forceFill(['plan' => $offer['plan'], 'expires_at' => $from->addMonths(12)->toDateString(), 'is_active' => true, 'last_reminder' => null])->save();
        if ($flash) {
            \App\Support\FlashOffer::take();
            $left = \App\Support\FlashOffer::left();

            return ['account' => $this->present($shop->fresh('owner')), 'message' => "Offre limitée appliquée : « {$shop->name} » en {$offer['plan_name']} jusqu'au {$shop->expires_at->format('d/m/Y')} ({$offer['price']} DA). Places restantes : {$left}."];
        }

        return ['account' => $this->present($shop->fresh('owner')), 'message' => "Offre appliquée : « {$shop->name} » en {$offer['plan_name']} jusqu'au {$shop->expires_at->format('d/m/Y')} ({$offer['price']} DA)."];
    }

    /** Encore dans l'essai gratuit de l'inscription (créé il y a moins de trial_days + 1 jours). */
    private function onTrial(Shop $shop): bool
    {
        return $shop->created_at && $shop->created_at->gt(now()->subDays((int) config('fidelite.trial_days') + 1));
    }

    /** Prolonge de N mois à partir de l'échéance actuelle (ou d'aujourd'hui si déjà expiré). */
    public function extend(Request $request, Shop $shop)
    {
        $months = (int) $request->validate(['months' => ['required', Rule::in(['1', '3', '6', '12', 1, 3, 6, 12])]])['months'];
        $from = $shop->expires_at && $shop->expires_at->isFuture() ? $shop->expires_at->copy() : now();
        $shop->update(['expires_at' => $from->addMonths($months)->toDateString(), 'last_reminder' => null]);

        return ['account' => $this->present($shop->fresh('owner')), 'message' => "« {$shop->name} » prolongé jusqu'au {$shop->expires_at->format('d/m/Y')}."];
    }

    public function resetPassword(Shop $shop)
    {
        abort_unless($shop->owner, 404);
        $password = $this->newPassword();
        $shop->owner->update(['password' => $password]);

        return ['credentials' => $this->credentials($shop, $password), 'message' => "Nouveau mot de passe créé pour « {$shop->name} »."];
    }

    /** Lien de connexion à usage unique (2 minutes) vers l'espace du commerçant. */
    /** Un seul compte (espace client 01Consulting : cartes « Mes produits »). */
    public function show(Shop $shop)
    {
        return ['account' => $this->present($shop)];
    }

    /**
     * Lien de connexion signé (2 min, usage unique) au tableau de bord du client.
     * portal=1 : ouvert par le client lui-même depuis son espace 01Consulting (pas de bandeau « mode administrateur »).
     */
    public function impersonate(Request $request, Shop $shop)
    {
        abort_unless($shop->owner, 404);
        $params = ['user' => $shop->owner->id, 'n' => Str::random(24)];
        if ($request->boolean('portal')) {
            $params['portal'] = 1;
        }

        return ['url' => URL::temporarySignedRoute('sso', now()->addMinutes(2), $params)];
    }

    public function destroy(Request $request, Shop $shop)
    {
        $request->validate(['confirm' => ['required', Rule::in([$shop->slug])]], [
            'confirm.in' => 'Saisissez exactement l\'adresse de la carte pour confirmer.',
            'confirm.required' => 'Saisissez l\'adresse de la carte pour confirmer.',
        ]);

        $name = $shop->name;
        Storage::disk('public')->deleteDirectory("shops/{$shop->id}");
        // le propriétaire est supprimé : commerce, clients et tampons suivent (cascade)
        $shop->owner ? $shop->owner->delete() : $shop->delete();

        return ['message' => "« {$name} » et toutes ses données ont été supprimés."];
    }

    /** Fiche commune à tous les produits. */
    private function present(Shop $s): array
    {
        $status = match (true) {
            ! $s->is_active => 'suspended',
            $s->isExpired() => 'expired',
            $s->expiresSoon() => 'expiring',
            default => 'active',
        };

        return [
            'id' => $s->id,
            'name' => $s->name,
            'slug' => $s->slug,
            'owner' => ['name' => $s->owner?->name, 'email' => $s->owner?->email],
            'whatsapp' => $s->whatsapp,
            'location' => $s->wilaya,
            'plan' => $s->plan,
            'plan_name' => config('fidelite.plans.'.$s->plan.'.name', $s->plan),
            'active_plan_name' => $s->planName(),
            'expires_at' => $s->expires_at?->toDateString(),
            'days_left' => $s->daysLeft(),
            'is_active' => $s->is_active,
            'status' => $status,
            'expired_note' => $status === 'expired' ? ($s->isLocked() ? 'cartes bloquées jusqu\'au paiement' : 'passé en formule '.$s->planName()) : null,
            'public_url' => $s->publicUrl(),
            'metrics' => [
                ['label' => 'Clients', 'value' => $s->customers_count ?? $s->customers()->count()],
                ['label' => 'Tampons 30 j', 'value' => $s->stamps_30 ?? 0],
            ],
            'created_at' => $s->created_at?->toDateString(),
            // compte créé par le robot WhatsApp (sans e-mail), et commerce encore à accompagner
            'source' => $s->owner && \App\Services\WhatsApp\Onboarding::hasPlaceholderEmail($s->owner) ? 'whatsapp' : 'site',
            'onboarding' => $s->is_active && $s->created_at?->gte(now()->subDays(30))
                && ($s->customers_count ?? $s->customers()->count()) < self::ONBOARDED,
        ];
    }

    private function expiry(string $duration): ?string
    {
        return match ($duration) {
            'unlimited' => null,
            'trial' => now()->addDays(config('fidelite.trial_days'))->toDateString(),
            default => now()->addMonths((int) $duration)->toDateString(),
        };
    }

    private function newPassword(): string
    {
        // lisible au téléphone : sans 0/O, 1/l/I
        return collect(range(1, 10))->map(fn () => Str::of('abcdefghjkmnpqrstuvwxyz23456789')->substr(random_int(0, 30), 1))->implode('');
    }

    private function credentials(Shop $shop, string $password): array
    {
        return [
            'account' => $shop->name,
            'whatsapp' => $shop->whatsapp,
            'login' => route('login'),
            'email' => $shop->owner->email,
            'password' => $password,
        ];
    }
}
