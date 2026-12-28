@php($rtl = app()->getLocale() === 'ar')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="{{ $shop->color }}">
    <title>{{ $shop->name }} · {{ __('card.join_title') }}</title>
    @stack('head')
    <link rel="icon" href="{{ $shop->iconUrl() ?? asset('img/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ $shop->appIconUrl(180) }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family={{ $themeFonts ?? 'plus-jakarta-sans:400,600,700,800|cairo:400,600,700,800' }}&display=swap" rel="stylesheet">
    @vite(['resources/css/card.css', 'resources/js/card.js'])
</head>
<body class="t-{{ $theme ?? 'classique' }}" style="--c: {{ $shop->color }}">
@if (! empty($themePreview))
    <p class="preview-bar" lang="fr" dir="ltr">Aperçu du thème « {{ $themePreview }} » : vos clients voient toujours votre thème actuel.@if ($themeLocked) Ce thème n'est pas inclus dans votre formule.@endif</p>
@endif
<div class="wrap">
    <header class="top">
        @hasSection('hero_logo')
            {{-- la page affiche déjà le logo en grand --}}
            <span></span>
        @elseif ($shop->logoIsWide())
            <a class="brand" href="{{ isset($customer) ? $customer->cardUrl() : $shop->publicUrl() }}">
                <img class="logo-wide" src="{{ $shop->logoUrl() }}" alt="{{ $shop->name }}">
            </a>
        @else
            <a class="brand" href="{{ isset($customer) ? $customer->cardUrl() : $shop->publicUrl() }}">
                @if ($shop->logoUrl())
                    <img class="logo" src="{{ $shop->logoUrl() }}" alt="">
                @else
                    <span class="logo logo-txt" aria-hidden="true">{{ mb_substr($shop->name, 0, 1) }}</span>
                @endif
                <span class="name">{{ $shop->name }}</span>
            </a>
        @endif
        @if (count($shop->activeLocales()) > 1)
            <nav class="langs" aria-label="Langue">
                @foreach ($shop->activeLocales() as $l)
                    <a href="?lang={{ $l }}" class="{{ app()->getLocale() === $l ? 'on' : '' }}" hreflang="{{ $l }}" lang="{{ $l }}">{{ ['fr' => 'FR', 'ar' => 'ع', 'en' => 'EN'][$l] }}</a>
                @endforeach
            </nav>
        @endif
    </header>

    @if (session('ok'))<p class="flash ok" role="status">{{ session('ok') }}</p>@endif
    @if (session('error'))<p class="flash err" role="alert">{{ session('error') }}</p>@endif

    @yield('content')

    @if ($shop->allows('branding'))
        {{-- formule Essentiel : publicité discrète pour 01Fidélité et 01Consulting --}}
        @php($site = rtrim((string) config('fidelite.vendor_url'), '/'))
        <p class="powered">
            {!! __('card.powered', [
                'app' => '<a href="'.e($site.'/fidelite.html').'" target="_blank" rel="noopener">01Fidélité</a>',
                'vendor' => '<a href="'.e($site.'/').'" target="_blank" rel="noopener">'.e(config('fidelite.vendor_name')).'</a>',
            ]) !!}
            <br><a class="powered-cta" href="{{ $site }}/fidelite.html" target="_blank" rel="noopener">{{ __('card.powered_cta') }} ›</a>
        </p>
    @endif
</div>
</body>
</html>
