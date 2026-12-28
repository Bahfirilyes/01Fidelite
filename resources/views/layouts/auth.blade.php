<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __(View::yieldContent('title')) }} · 01Fidélité</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png').'?v=1' }}">
    <link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png').'?v=1' }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800|cairo:400,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-navy">
<div class="min-h-screen grid lg:grid-cols-2">
    <section class="hidden lg:flex flex-col justify-between p-12 text-white bg-[radial-gradient(60%_60%_at_70%_40%,rgba(0,140,217,.35),transparent_70%)]">
        <div class="flex items-center gap-2"><img src="{{ asset('img/logo-01-white.png') }}" alt="01" width="58" height="32" class="h-8 w-auto"><b class="text-xl font-semibold text-[#6cc4f5]">Fidélité</b></div>
        <div>
            <h1 class="text-4xl font-extrabold leading-tight text-balance">{{ __('La carte de fidélité qui fait revenir vos clients.') }}</h1>
            <p class="mt-4 max-w-md text-lg text-[#b9c8de]">{{ __('Fini les cartes papier perdues : vos clients scannent un QR code, collectent leurs tampons sur leur téléphone et reviennent chercher leur cadeau. Sans application.') }}</p>
        </div>
        <p class="text-sm text-[#8ea3c4]">{{ __('Une solution :vendor', ['vendor' => config('fidelite.vendor_name')]) }}</p>
    </section>
    <section class="flex items-center justify-center bg-white p-6 sm:p-12">
        <div class="w-full max-w-md">
            @include('partials.lang-switch', ['class' => 'mb-6 flex justify-end', 'btn' => 'rounded-lg border border-line px-3 py-1.5 text-sm font-semibold text-navy hover:bg-soft'])
            <div class="lg:hidden mb-8 flex items-center gap-2"><img src="{{ asset('img/logo-01.png') }}" alt="01" width="58" height="32" class="h-8 w-auto"><b class="text-xl font-semibold text-brand">Fidélité</b></div>
            @yield('content')
        </div>
    </section>
</div>
</body>
</html>
