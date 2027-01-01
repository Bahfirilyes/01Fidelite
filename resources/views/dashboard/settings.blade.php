@extends('layouts.app', ['title' => 'Paramètres'])
@section('content')
{{-- Page « Paramètres » unique (la même dans chaque appli du commerçant) : son commerce et son compte une seule fois,
     puis une section par appli ajoutée avec ses réglages propres (App\Apps\Settings) --}}
<h1 class="text-3xl font-extrabold text-navy">{{ __('Paramètres') }}</h1>
{{-- compte créé sur WhatsApp sans mot de passe choisi : l'accès d'abord --}}
@if ($placeholder)<div class="mt-6">@include('partials.access-section')</div>@endif

<nav class="mt-6 flex flex-wrap gap-2 text-sm font-bold">
    <a href="#commerce" class="rounded-lg border border-line bg-white px-3 py-1.5 text-navy hover:border-navy">{{ __('Mon commerce') }}</a>
    @foreach ($apps as $a)
        <a href="#app-{{ $a['key'] }}" class="rounded-lg border border-line bg-white px-3 py-1.5 text-navy hover:border-navy">{{ $a['icon'] }} {{ $a['name'] }}</a>
    @endforeach
    <a href="#affiche" class="rounded-lg border border-line bg-white px-3 py-1.5 text-navy hover:border-navy">{{ __('Affiche QR') }}</a>
    <a href="#plan" class="rounded-lg border border-line bg-white px-3 py-1.5 text-navy hover:border-navy">{{ __('Abonnements') }}</a>
    @unless ($placeholder)<a href="#acces" class="rounded-lg border border-line bg-white px-3 py-1.5 text-navy hover:border-navy">{{ __('Mot de passe') }}</a>@endunless
</nav>

{{-- partie commune : enregistrée ici et appliquée aux autres applis du commerçant (App\Apps\Sync) --}}
<form id="commerce" method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="card mt-6 grid gap-5 p-6">
    @csrf @method('put')
    <div>
        <h2 class="text-xl font-extrabold text-navy">{{ __('Mon commerce') }}</h2>
        @if (count($apps) > 1)<p class="mt-1 text-sm text-muted">{{ __('Enregistré une fois pour toutes vos applications.') }}</p>@endif
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="label" for="name">{{ __('Nom') }}</label>
            <input class="input" id="name" name="name" value="{{ old('name', $shop->name) }}" required maxlength="120">
            @error('name')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="phone">{{ __('Téléphone') }}</label>
            <input class="input" id="phone" name="phone" value="{{ old('phone', $shop->phone) }}" maxlength="30" inputmode="tel">
        </div>
        <div>
            <label class="label" for="whatsapp">{{ __('WhatsApp') }}</label>
            <input class="input" id="whatsapp" name="whatsapp" value="{{ old('whatsapp', $shop->whatsapp ? '+'.$shop->whatsapp : '') }}" maxlength="20" inputmode="tel">
        </div>
        <div>
            <label class="label" for="wilaya">{{ __('Wilaya') }}</label>
            <input class="input" id="wilaya" name="wilaya" value="{{ old('wilaya', $shop->wilaya) }}" maxlength="60">
        </div>
        <div>
            <label class="label" for="address">{{ __('Adresse') }}</label>
            <input class="input" id="address" name="address" value="{{ old('address', $shop->address) }}" maxlength="190">
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-5">
        <img id="logo-img" @if ($shop->logoUrl()) src="{{ $shop->logoUrl() }}" @endif alt="" class="h-20 w-auto min-w-20 max-w-56 rounded-2xl border border-line bg-white object-contain p-2" @unless ($shop->logoUrl()) hidden @endunless>
        <div class="min-w-0 flex-1 basis-56">
            <label class="label" for="logo">{{ __('Logo') }}</label>
            <input id="logo" name="logo" type="file" accept="image/*" data-preview="#logo-img" class="text-sm max-w-full">
            <p class="mt-1 text-xs text-muted">{{ __('PNG, JPG ou WebP, 4 Mo max. Carré ou horizontal : le logo n\'est jamais coupé. Un fond transparent rend mieux.') }}</p>
            @error('logo')<p class="error">{{ $message }}</p>@enderror
            @if ($shop->logoUrl())<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1" class="check"> {{ __('Retirer le logo') }}</label>@endif
        </div>
    </div>
    <div><button class="btn">{{ __('Enregistrer') }}</button></div>
</form>

{{-- une section par appli : 01Fidélité, et chaque appli ajoutée dans « Mes applications » --}}
@foreach ($apps as $a)
    <div class="mt-8">@include('apps.settings-section', ['app' => $a])</div>
@endforeach

<div class="mt-8">@include('partials.poster-section')</div>
<div class="mt-6">@include('partials.install-app')</div>
{{-- liaison par clé : seulement si 01Salon n'est pas déjà relié par « Mes applications » --}}
@if (! isset($apps['salon']) && ($shop->salon_key || in_array($shop->activity, ['coiffeur', 'beaute', 'hammam'], true)))<div class="mt-6">@include('partials.salon-section')</div>@endif

<div class="mt-8 grid gap-6 lg:grid-cols-2">
    @include('partials.plan-card')
    <div class="grid content-start gap-6">@include('apps.settings-plans')</div>
</div>
@unless ($placeholder)<div class="mt-6 max-w-xl">@include('partials.access-section')</div>@endunless
@endsection
