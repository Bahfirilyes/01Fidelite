<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Espace commerçant' }} · 01Fidélité</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800|cairo:400,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
@php($user = auth()->user())
<div class="lg:flex">
    <aside id="side" class="max-lg:hidden bg-navy text-white max-lg:fixed max-lg:inset-x-0 max-lg:top-16 max-lg:bottom-0 max-lg:z-50 max-lg:overflow-y-auto lg:fixed lg:inset-y-0 lg:w-64 flex flex-col">
        <div class="hidden lg:flex items-center gap-2 px-6 h-18 border-b border-white/10">
            <img src="{{ asset('img/logo-01-white.png') }}" alt="01" width="58" height="32" class="h-8 w-auto">
            <div class="leading-tight"><b class="block text-lg font-semibold text-[#6cc4f5]">Fidélité</b><span class="text-xs text-[#8ea3c4]">par {{ config('fidelite.vendor_name') }}</span></div>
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
                <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'on' : '' }}">Tableau de bord</a>
                <a href="{{ route('customers.index') }}" class="nav-link {{ request()->routeIs('customers.*') ? 'on' : '' }}">Clients</a>
                <a href="{{ route('notifications.index') }}" class="nav-link {{ request()->routeIs('notifications.*') ? 'on' : '' }}">Notifications</a>
                <a href="{{ route('scan.index') }}" class="nav-link {{ request()->routeIs('scan.*') ? 'on' : '' }}">Scanner une carte</a>
                <a href="{{ route('card.edit') }}" class="nav-link {{ request()->routeIs('card.edit') ? 'on' : '' }}">Ma carte de fidélité</a>
                <a href="{{ route('poster.index') }}" class="nav-link {{ request()->routeIs('poster.*') ? 'on' : '' }}">Affiche QR code</a>
                <a href="{{ route('settings.edit') }}" class="nav-link {{ request()->routeIs('settings.*') ? 'on' : '' }}">Paramètres</a>
                <a href="{{ route('access.edit') }}" class="nav-link {{ request()->routeIs('access.*') ? 'on' : '' }}">Mot de passe et accès</a>
                <a href="{{ $shop->publicUrl() }}" target="_blank" rel="noopener" class="nav-link">Voir la page client ↗</a>
            @endisset
        </nav>
        <div class="mt-auto p-4 border-t border-white/10">
            <div class="px-3 text-sm"><b class="block truncate">{{ $user->name }}</b><span class="block truncate text-xs text-[#8ea3c4]">{{ $user->email }}</span></div>
            <form method="post" action="{{ route('logout') }}" class="mt-2">@csrf<button class="nav-link w-full">Déconnexion</button></form>
        </div>
    </aside>

    <div class="flex-1 lg:ms-64 min-w-0">
        <header class="lg:hidden sticky top-0 z-30 flex items-center justify-between h-16 px-4 bg-navy text-white">
            <span class="flex items-center gap-2"><img src="{{ asset('img/logo-01-white.png') }}" alt="01" width="51" height="28" class="h-7 w-auto"><b class="font-semibold text-[#6cc4f5]">Fidélité</b></span>
            <button type="button" data-toggle-nav class="btn btn-sm bg-white/10 hover:bg-white/20" aria-controls="side">Menu</button>
        </header>

        @if (session('portal'))
            <div class="sticky top-0 z-40 flex items-center gap-3 bg-navy px-4 py-2 text-sm font-semibold text-white max-lg:top-16">
                <a href="{{ rtrim(config('services.admin_api.admin_url'), '/') }}/espace" class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1 hover:bg-white/20">← Mon espace 01Solutions</a>
                <span class="text-[#b9c8de] max-sm:hidden">Tous vos produits avec un seul compte</span>
            </div>
        @endif
        @if (session('impersonated'))
            <div class="sticky top-0 z-40 flex flex-wrap items-center justify-center gap-3 bg-amber-400 px-4 py-2 text-sm font-semibold text-navy max-lg:top-16">
                Vous êtes dans l'espace de « {{ $shop->name ?? $user->name }} » (mode administrateur).
                <form method="post" action="{{ route('sso.leave') }}">@csrf<button class="rounded-lg bg-navy px-3 py-1 text-white hover:bg-navy/90">Revenir à l'admin</button></form>
            </div>
        @endif
        <main class="mx-auto max-w-6xl px-4 sm:px-8 py-8">
            @isset($shop)
                @if (! $shop->is_active)
                    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><b>Compte suspendu.</b> Vos clients ne peuvent plus utiliser leur carte. Contactez {{ config('fidelite.vendor_name') }}.</div>
                @elseif ($shop->isLocked())
                    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><b>{{ $shop->paidOnce() ? 'Abonnement' : 'Essai gratuit' }} terminé le {{ $shop->expires_at->format('d/m/Y') }}.</b> Vos clients ne peuvent plus utiliser leur carte et vous ne pouvez plus donner de tampons. Tout est conservé : activez l'Essentiel ({{ number_format(config('fidelite.plans.essentiel.price'), 0, ',', ' ') }} DA/an) ou le Pro ({{ number_format(config('fidelite.plans.pro.price'), 0, ',', ' ') }} DA/an) pour tout retrouver. @include('partials.renew-link')</div>
                @elseif ($shop->isExpired() && $shop->plan !== config('fidelite.fallback_plan'))
                    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><b>Abonnement expiré le {{ $shop->expires_at->format('d/m/Y') }}.</b> Vous êtes passé en formule {{ $shop->planName() }} : les cartes restent valables, mais les nouvelles inscriptions sont limitées. @include('partials.renew-link')</div>
                @elseif ($shop->expiresSoon())
                    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Votre formule {{ $shop->planName() }} se termine le <b>{{ $shop->expires_at->format('d/m/Y') }}</b>. @include('partials.renew-link')</div>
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
