@extends('layouts.app', ['title' => 'Paramètres'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">Paramètres</h1>
<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_320px]">
    <form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="grid content-start gap-6">
        @csrf @method('put')
        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">Votre commerce</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="name">Nom</label>
                    <input class="input" id="name" name="name" value="{{ old('name', $shop->name) }}" required maxlength="120">
                    @error('name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="activity">Activité</label>
                    <select class="input" id="activity" name="activity">
                        <option value="">—</option>
                        @foreach (config('fidelite.activities') as $k => $v)<option value="{{ $k }}" @selected(old('activity', $shop->activity) === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="wilaya">Wilaya</label>
                    <input class="input" id="wilaya" name="wilaya" value="{{ old('wilaya', $shop->wilaya) }}" maxlength="60">
                </div>
                <div>
                    <label class="label" for="phone">Téléphone</label>
                    <input class="input" id="phone" name="phone" value="{{ old('phone', $shop->phone) }}" maxlength="30" inputmode="tel">
                </div>
                <div>
                    <label class="label" for="whatsapp">WhatsApp</label>
                    <input class="input" id="whatsapp" name="whatsapp" value="{{ old('whatsapp', $shop->whatsapp ? '+'.$shop->whatsapp : '') }}" maxlength="20" inputmode="tel">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="address">Adresse</label>
                    <input class="input" id="address" name="address" value="{{ old('address', $shop->address) }}" maxlength="190">
                </div>
            </div>
        </section>

        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">Apparence de la carte</h2>
            <div class="flex flex-wrap items-center gap-5">
                @if ($shop->logoUrl())
                    <img id="logo-img" src="{{ $shop->logoUrl() }}" alt="" class="h-20 w-auto min-w-20 max-w-56 rounded-2xl border border-line bg-white object-contain p-2">
                @else
                    <img id="logo-img" alt="" class="h-20 w-auto min-w-20 max-w-56 rounded-2xl border border-line bg-white object-contain p-2" hidden>
                @endif
                <div class="min-w-0 flex-1 basis-56">
                    <label class="label" for="logo">Logo</label>
                    <input id="logo" name="logo" type="file" accept="image/*" data-preview="#logo-img" class="text-sm max-w-full">
                    <p class="mt-1 text-xs text-muted">PNG, JPG ou WebP, 4 Mo max. Carré ou horizontal : le logo n'est jamais coupé. Un fond transparent rend mieux.</p>
                    @error('logo')<p class="error">{{ $message }}</p>@enderror
                    @if ($shop->logoUrl())<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1" class="check"> Retirer le logo</label>@endif
                </div>
            </div>
            <div>
                <label class="label" for="color">Couleur de la carte</label>
                <input id="color" name="color" type="color" value="{{ old('color', $shop->color) }}" class="h-11 w-20 cursor-pointer rounded-lg border border-line">
                @error('color')<p class="error">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">Langues de la carte</h2>
            <div class="flex flex-wrap gap-4">
                @foreach (config('fidelite.locales') as $code => $label)
                    @php($allowed = in_array($code, $shop->planLocales(), true))
                    <label class="flex items-center gap-2 {{ $allowed ? '' : 'text-muted' }}"><input type="checkbox" name="locales[]" value="{{ $code }}" class="check" data-locale-box @checked(in_array($code, old('locales', $shop->locales ?? []))) @disabled(! $allowed)> {{ $label }} @unless($allowed)<span class="pro">Essentiel</span>@endunless</label>
                @endforeach
            </div>
            @error('locales')<p class="error">{{ $message }}</p>@enderror
            <div>
                <label class="label" for="default_locale">Langue par défaut</label>
                <select class="input w-48" id="default_locale" name="default_locale" data-default-locale>
                    @foreach ($shop->planLocales() as $code)<option value="{{ $code }}" @selected(old('default_locale', $shop->default_locale) === $code)>{{ config('fidelite.locales.'.$code) }}</option>@endforeach
                </select>
                <p class="hint">Langue affichée en premier aux clients, choisie parmi les langues cochées.</p>
            </div>
        </section>

        <section class="card grid gap-5 p-6">
            <div class="flex items-center gap-2"><h2 class="font-extrabold text-navy">Avis et réseaux sociaux</h2>@unless($shop->allows('links'))<span class="pro">Essentiel</span>@endunless</div>
            @unless ($shop->allows('links'))
                <p class="locked">Affichez un bouton « Laisser un avis Google » et vos réseaux sur la carte de vos clients avec la formule Essentiel ou Pro.</p>
            @endunless
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['google_review_url' => 'Lien d\'avis Google', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'website' => 'Site web'] as $f => $l)
                    <div class="{{ $f === 'google_review_url' ? 'sm:col-span-2' : '' }}">
                        <label class="label" for="{{ $f }}">{{ $l }}</label>
                        <input class="input" id="{{ $f }}" name="{{ $f }}" type="url" value="{{ old($f, $shop->$f) }}" placeholder="https://" @disabled(! $shop->allows('links'))>
                        @error($f)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            @if ($shop->allows('links'))<p class="hint">Lien d'avis Google : dans votre fiche Google Business, « Demander des avis ».</p>@endif
        </section>
        <div><button class="btn">Enregistrer</button></div>
    </form>
    <aside class="grid content-start gap-6">
        @include('partials.plan-card')
    </aside>
</div>
@endsection
