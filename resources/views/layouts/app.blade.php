<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ isset($title) ? __($title) : __('Espace commerçant') }} · 01Fidélité</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ route('app.icon', 180) }}">
    <link rel="manifest" href="{{ route('app.manifest') }}">
    <meta name="theme-color" content="#068fd9">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800|cairo:400,600,700&display=swap" rel="stylesheet">
    <script>window.I18N = {{ \Illuminate\Support\Js::from([
        'copied' => __('Copié'),
        'stamps_preview' => __(':done / :n tampons · le :ne tampon est le cadeau'),
        'pt_example' => __(':step DA = :val point(s) · cadeau à :goal points, soit :amount DA d\'achats.'),
        'pt_fill' => __('Renseignez les trois champs.'),
    ]) }};</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
@php($user = auth()->user())
<div class="lg:flex">
    <aside id="side" class="max-lg:hidden bg-navy text-white max-lg:fixed max-lg:inset-x-0 max-lg:top-16 max-lg:bottom-0 max-lg:z-50 max-lg:overflow-y-auto lg:fixed lg:inset-y-0 lg:w-64 flex flex-col">
        <div class="hidden lg:flex items-center gap-2 px-6 h-18 border-b border-white/10">
            <img src="{{ asset('img/logo-01-white.png') }}" alt="01" width="58" height="32" class="h-8 w-auto">
            <div class="leading-tight"><b class="block text-lg font-semibold text-[#6cc4f5]">Fidélité</b><span class="text-xs text-[#8ea3c4]">{{ __('par :vendor', ['vendor' => config('fidelite.vendor_name')]) }}</span></div>
        </div>
        @isset($shop)
            <div class="mx-4 mt-4 flex items-center gap-3 rounded-xl bg-white/5 p-3">
                @if ($shop->logoUrl())
                    <img src="{{ $shop->logoUrl() }}" alt="" class="h-10 w-auto max-w-28 shrink-0 rounded-lg bg-white object-contain p-1">
                @else
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg text-lg font-extrabold" style="background: {{ $shop->color }}">{{ mb_substr($shop->name, 0, 1) }}</span>
                @endif
                <b class="min-w-0 truncate text-sm">{{ $shop->name }}</b>
            </div>
        @endisset
        <nav class="flex flex-col gap-1 p-4">
            @isset($shop)
                <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'on' : '' }}">{{ __('Tableau de bord') }}</a>
                <a href="{{ route('customers.index') }}" class="nav-link {{ request()->routeIs('customers.*') ? 'on' : '' }}">{{ __('Clients') }}</a>
                <a href="{{ route('notifications.index') }}" class="nav-link {{ request()->routeIs('notifications.*') ? 'on' : '' }}">{{ __('Notifications') }}</a>
                <a href="{{ route('scan.index') }}" class="nav-link {{ request()->routeIs('scan.*') ? 'on' : '' }}">{{ __('Scanner une carte') }}</a>
                <a href="{{ route('card.edit') }}" class="nav-link {{ request()->routeIs('card.edit') ? 'on' : '' }}">{{ __('Ma carte de fidélité') }}</a>
                <a href="{{ route('poster.index') }}" class="nav-link {{ request()->routeIs('poster.*') ? 'on' : '' }}">{{ __('Affiche QR code') }}</a>
                <a href="{{ route('settings.edit') }}" class="nav-link {{ request()->routeIs('settings.*') ? 'on' : '' }}">{{ __('Paramètres') }}</a>
                <a href="{{ route('access.edit') }}" class="nav-link {{ request()->routeIs('access.*') ? 'on' : '' }}">{{ __('Mot de passe et accès') }}</a>
                <a href="{{ $shop->publicUrl() }}" target="_blank" rel="noopener" class="nav-link">{{ __('Voir la page client') }} ↗</a>
            @endisset
        </nav>
        <div class="mt-auto p-4 border-t border-white/10">
            <div class="px-3 text-sm"><b class="block truncate">{{ $user->name }}</b><span class="block truncate text-xs text-[#8ea3c4]">{{ $user->email }}</span></div>
            @include('partials.lang-switch', ['class' => 'mt-2'])
            <form method="post" action="{{ route('logout') }}">@csrf<button class="nav-link w-full">{{ __('Déconnexion') }}</button></form>
        </div>
    </aside>

    <div class="flex-1 lg:ms-64 min-w-0">
        <header class="lg:hidden sticky top-0 z-30 flex items-center justify-between h-16 px-4 bg-navy text-white">
            <span class="flex items-center gap-2"><img src="{{ asset('img/logo-01-white.png') }}" alt="01" width="51" height="28" class="h-7 w-auto"><b class="font-semibold text-[#6cc4f5]">Fidélité</b></span>
            <button type="button" data-toggle-nav class="btn btn-sm bg-white/10 hover:bg-white/20" aria-controls="side">{{ __('Menu') }}</button>
        </header>

        @if (session('portal'))
            <div class="sticky top-0 z-40 flex items-center gap-3 bg-navy px-4 py-2 text-sm font-semibold text-white max-lg:top-16">
                <a href="{{ rtrim(config('services.admin_api.admin_url'), '/') }}/espace" class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1 hover:bg-white/20">{{ __('Mon espace 01Solutions') }}</a>
                <span class="text-[#b9c8de] max-sm:hidden">{{ __('Tous vos produits avec un seul compte') }}</span>
            </div>
        @endif
        @if (session('impersonated'))
            <div class="sticky top-0 z-40 flex flex-wrap items-center justify-center gap-3 bg-amber-400 px-4 py-2 text-sm font-semibold text-navy max-lg:top-16">
                {{ __('Vous êtes dans l\'espace de « :name » (mode administrateur).', ['name' => $shop->name ?? $user->name]) }}
                <form method="post" action="{{ route('sso.leave') }}">@csrf<button class="rounded-lg bg-navy px-3 py-1 text-white hover:bg-navy/90">{{ __('Revenir à l\'admin') }}</button></form>
            </div>
        @endif
        <main class="mx-auto max-w-6xl px-4 sm:px-8 py-8">
            @isset($shop)
                @if (! $shop->is_active)
                    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><b>{{ __('Compte suspendu.') }}</b> {{ __('Vos clients ne peuvent plus utiliser leur carte. Contactez :vendor.', ['vendor' => config('fidelite.vendor_name')]) }}</div>
                @elseif ($shop->isLocked())
                    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><b>{{ __($shop->paidOnce() ? 'Abonnement terminé le :date.' : 'Essai gratuit terminé le :date.', ['date' => $shop->expires_at->format('d/m/Y')]) }}</b> {{ __('Vos clients ne peuvent plus utiliser leur carte et vous ne pouvez plus donner de tampons. Tout est conservé : activez l\'Essentiel (:ess DA/an) ou le Pro (:pro DA/an) pour tout retrouver.', ['ess' => number_format(config('fidelite.plans.essentiel.price'), 0, ',', ' '), 'pro' => number_format(config('fidelite.plans.pro.price'), 0, ',', ' ')]) }} @include('partials.renew-link')</div>
                @elseif ($shop->isExpired() && $shop->plan !== config('fidelite.fallback_plan'))
                    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><b>{{ __('Abonnement expiré le :date.', ['date' => $shop->expires_at->format('d/m/Y')]) }}</b> {{ __('Vous êtes passé en formule :plan : les cartes restent valables, mais les nouvelles inscriptions sont limitées.', ['plan' => __($shop->planName())]) }} @include('partials.renew-link')</div>
                @elseif ($shop->expiresSoon())
                    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('Votre formule :plan se termine le :date.', ['plan' => __($shop->planName()), 'date' => $shop->expires_at->format('d/m/Y')]) }} @include('partials.renew-link')</div>
                @endif
            @endisset

            @if (session('status'))
                <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">{{ session('error') }}</div>
            @endif

            {{ $slot ?? '' }}
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
