@extends('layouts.app', ['title' => 'Paramètres'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">{{ __('Paramètres') }}</h1>
{{-- compte créé sur WhatsApp sans mot de passe choisi : l'accès d'abord --}}
@if ($placeholder)<div class="mt-6">@include('partials.access-section')</div>@endif
<div class="mt-6">@include('partials.poster-section')</div>
<div class="mt-6">@include('partials.install-app')</div>
@if ($shop->salon_key || in_array($shop->activity, ['coiffeur', 'beaute', 'hammam'], true))<div class="mt-6">@include('partials.salon-section')</div>@endif
<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_320px]">
    <form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="grid content-start gap-6">
        @csrf @method('put')
        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">{{ __('Votre commerce') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="name">{{ __('Nom') }}</label>
                    <input class="input" id="name" name="name" value="{{ old('name', $shop->name) }}" required maxlength="120">
                    @error('name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="activity">{{ __('Activité') }}</label>
                    <select class="input" id="activity" name="activity">
                        <option value="">—</option>
                        @foreach (config('fidelite.activities') as $k => $v)<option value="{{ $k }}" @selected(old('activity', $shop->activity) === $k)>{{ __($v) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="wilaya">{{ __('Wilaya') }}</label>
                    <input class="input" id="wilaya" name="wilaya" value="{{ old('wilaya', $shop->wilaya) }}" maxlength="60">
                </div>
                <div>
                    <label class="label" for="phone">{{ __('Téléphone') }}</label>
                    <input class="input" id="phone" name="phone" value="{{ old('phone', $shop->phone) }}" maxlength="30" inputmode="tel">
                </div>
                <div>
                    <label class="label" for="whatsapp">{{ __('WhatsApp') }}</label>
                    <input class="input" id="whatsapp" name="whatsapp" value="{{ old('whatsapp', $shop->whatsapp ? '+'.$shop->whatsapp : '') }}" maxlength="20" inputmode="tel">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="address">{{ __('Adresse') }}</label>
                    <input class="input" id="address" name="address" value="{{ old('address', $shop->address) }}" maxlength="190">
                </div>
            </div>
        </section>

        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">{{ __('Apparence de la carte') }}</h2>
            <div class="flex flex-wrap items-center gap-5">
                @if ($shop->logoUrl())
                    <img id="logo-img" src="{{ $shop->logoUrl() }}" alt="" class="h-20 w-auto min-w-20 max-w-56 rounded-2xl border border-line bg-white object-contain p-2">
                @else
                    <img id="logo-img" alt="" class="h-20 w-auto min-w-20 max-w-56 rounded-2xl border border-line bg-white object-contain p-2" hidden>
                @endif
                <div class="min-w-0 flex-1 basis-56">
                    <label class="label" for="logo">{{ __('Logo') }}</label>
                    <input id="logo" name="logo" type="file" accept="image/*" data-preview="#logo-img" class="text-sm max-w-full">
                    <p class="mt-1 text-xs text-muted">{{ __('PNG, JPG ou WebP, 4 Mo max. Carré ou horizontal : le logo n\'est jamais coupé. Un fond transparent rend mieux.') }}</p>
                    @error('logo')<p class="error">{{ $message }}</p>@enderror
                    @if ($shop->logoUrl())<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1" class="check"> {{ __('Retirer le logo') }}</label>@endif
                </div>
            </div>
            <div>
                <label class="label" for="color">{{ __('Couleur de la carte') }}</label>
                <input id="color" name="color" type="color" value="{{ old('color', $shop->color) }}" class="h-11 w-20 cursor-pointer rounded-lg border border-line">
                @error('color')<p class="error">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">{{ __('Langues de la carte') }}</h2>
            <div class="flex flex-wrap gap-4">
                @foreach (config('fidelite.locales') as $code => $label)
                    @php($allowed = in_array($code, $shop->planLocales(), true))
                    <label class="flex items-center gap-2 {{ $allowed ? '' : 'text-muted' }}"><input type="checkbox" name="locales[]" value="{{ $code }}" class="check" data-locale-box @checked(in_array($code, old('locales', $shop->locales ?? []))) @disabled(! $allowed)> {{ $label }} @unless($allowed)<span class="pro">{{ __('Essentiel') }}</span>@endunless</label>
                @endforeach
            </div>
            @error('locales')<p class="error">{{ $message }}</p>@enderror
            <div>
                <label class="label" for="default_locale">{{ __('Langue par défaut') }}</label>
                <select class="input w-48" id="default_locale" name="default_locale" data-default-locale>
                    @foreach ($shop->planLocales() as $code)<option value="{{ $code }}" @selected(old('default_locale', $shop->default_locale) === $code)>{{ config('fidelite.locales.'.$code) }}</option>@endforeach
                </select>
                <p class="hint">{{ __('Langue affichée en premier aux clients, choisie parmi les langues cochées.') }}</p>
            </div>
        </section>

        @if (\App\Services\Wallet\Wallet::active())
        <section class="card grid gap-5 p-6" id="wallet">
            <div class="flex items-center gap-2"><h2 class="font-extrabold text-navy">{{ __('Carte Wallet et alerte de proximité') }}</h2>@unless($shop->allows('wallet'))<span class="pro">{{ __('Essentiel') }}</span>@endunless</div>
            @if (! $shop->allows('wallet'))
                <p class="locked">{{ __('Avec la formule Essentiel ou Pro, vos clients ajoutent leur carte dans Apple Wallet ou Google Wallet. Elle s\'affiche toute seule sur leur téléphone quand ils passent près de votre commerce.') }}</p>
            @else
                <p class="text-sm text-muted">{{ __('Vos clients peuvent ajouter leur carte dans Apple Wallet (iPhone) ou Google Wallet (Android). Les tampons s\'y mettent à jour tout seuls. Quand un client passe près de votre commerce, son téléphone lui rappelle sa carte.') }}
                    @unless (\App\Services\Wallet\Wallet::enabled($shop))<b class="text-navy">{{ __('Bientôt disponible : le service est en cours d\'activation.') }}</b>@endunless</p>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="latitude">{{ __('Latitude') }}</label>
                    <input class="input" id="latitude" name="latitude" inputmode="decimal" dir="ltr" value="{{ old('latitude', $shop->latitude) }}" placeholder="36.7538" @disabled(! $shop->allows('wallet'))>
                    @error('latitude')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="longitude">{{ __('Longitude') }}</label>
                    <input class="input" id="longitude" name="longitude" inputmode="decimal" dir="ltr" value="{{ old('longitude', $shop->longitude) }}" placeholder="3.0588" @disabled(! $shop->allows('wallet'))>
                    @error('longitude')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            @if ($shop->allows('wallet'))
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" class="btn ghost" data-geolocate>{{ __('📍 Je suis dans mon commerce') }}</button>
                    @if ($shop->latitude !== null)<a class="text-sm font-semibold text-brand" href="https://www.google.com/maps?q={{ $shop->latitude }},{{ $shop->longitude }}" target="_blank" rel="noopener">{{ __('Vérifier sur la carte') }}</a>@endif
                    <span class="hint" data-geo-status></span>
                </div>
                <p class="hint">{{ __('Appuyez sur le bouton depuis votre téléphone, dans votre commerce : sa position est remplie toute seule. Laissez vide pour ne pas avoir d\'alerte.') }}</p>
                <div class="grid gap-3">
                    <p class="text-sm font-bold text-navy">{{ __('Texte de l\'alerte') }} <span class="font-normal text-muted">{{ __('(iPhone : affiché sur l\'écran verrouillé ; Android : Google affiche son propre texte)') }}</span></p>
                    @foreach ($shop->activeLocales() as $loc)
                        <div>
                            <label class="label" for="wallet_text_{{ $loc }}">{{ config('fidelite.locales.'.$loc) }}</label>
                            <input class="input" id="wallet_text_{{ $loc }}" name="wallet_text[{{ $loc }}]" maxlength="120" dir="auto" value="{{ old('wallet_text.'.$loc, $shop->wallet_text[$loc] ?? '') }}" placeholder="{{ \App\Services\Wallet\Wallet::defaultNearText($loc) }}">
                        </div>
                    @endforeach
                    <p class="hint">{{ __('Vide = texte proposé. Variables :') }} @foreach (\App\Services\Wallet\Wallet::NEAR_TOKENS as $t => $help)<b class="font-mono text-navy" title="{{ __($help) }}">{{ $t }}</b> ({{ mb_strtolower(rtrim(__($help), '.')) }})@if (! $loop->last), @endif @endforeach.</p>
                </div>
                <script>
                    document.querySelector('[data-geolocate]')?.addEventListener('click', () => {
                        const status = document.querySelector('[data-geo-status]');
                        if (!navigator.geolocation) { status.textContent = @json(__('Position indisponible sur cet appareil.')); return; }
                        status.textContent = @json(__('Recherche de la position…'));
                        navigator.geolocation.getCurrentPosition(pos => {
                            document.getElementById('latitude').value = pos.coords.latitude.toFixed(7);
                            document.getElementById('longitude').value = pos.coords.longitude.toFixed(7);
                            status.textContent = @json(__('Position trouvée (précision :m m). Enregistrez pour la garder.')).replace(':m', Math.round(pos.coords.accuracy));
                        }, () => { status.textContent = @json(__('Position refusée : autorisez la localisation pour ce site, ou saisissez-la.')); }, { enableHighAccuracy: true, timeout: 15000 });
                    });
                </script>
            @endif
        </section>
        @endif

        <section class="card grid gap-5 p-6">
            <div class="flex items-center gap-2"><h2 class="font-extrabold text-navy">{{ __('Avis et réseaux sociaux') }}</h2>@unless($shop->allows('links'))<span class="pro">{{ __('Essentiel') }}</span>@endunless</div>
            @unless ($shop->allows('links'))
                <p class="locked">{{ __('Affichez un bouton « Laisser un avis Google » et vos réseaux sur la carte de vos clients avec la formule Essentiel ou Pro.') }}</p>
            @endunless
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['google_review_url' => __('Lien d\'avis Google'), 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'website' => __('Site web')] as $f => $l)
                    <div class="{{ $f === 'google_review_url' ? 'sm:col-span-2' : '' }}">
                        <label class="label" for="{{ $f }}">{{ $l }}</label>
                        <input class="input" id="{{ $f }}" name="{{ $f }}" type="url" value="{{ old($f, $shop->$f) }}" placeholder="https://" @disabled(! $shop->allows('links'))>
                        @error($f)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            @if ($shop->allows('links'))<p class="hint">{{ __('Lien d\'avis Google : dans votre fiche Google Business, « Demander des avis ».') }}</p>@endif
        </section>
        <div><button class="btn">{{ __('Enregistrer') }}</button></div>
    </form>
    <aside class="grid content-start gap-6">
        @include('partials.plan-card')
    </aside>
</div>
@unless ($placeholder)<div class="mt-6 max-w-xl">@include('partials.access-section')</div>@endunless
@endsection
