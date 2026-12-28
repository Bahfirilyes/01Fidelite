@extends('layouts.app', ['title' => 'Ma carte de fidélité'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">{{ __('Ma carte de fidélité') }}</h1>
<p class="mt-1 text-muted">{{ __('Ce que vos clients collectent, et comment vous tamponnez.') }}</p>

<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_340px]">
    <form method="post" action="{{ route('card.update') }}" class="grid content-start gap-6">
        @csrf @method('put')
        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">{{ __('Le cadeau') }}</h2>
            @php $prog = old('program', $shop->program ?: 'stamps'); @endphp
            <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('Type de carte') }}">
                @foreach ([
                    'stamps' => ['Carte à tampons', 'Un tampon par visite. Idéal pour un café, un coiffeur, une pizzeria.'],
                    'points' => ['Points selon le montant', 'Vous saisissez le montant de l\'achat : le client cumule des points. Idéal pour une pharmacie, une supérette, une parfumerie.'],
                ] as $k => [$t, $d])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border-2 border-line p-4 has-[:checked]:border-brand has-[:checked]:bg-[#f0f8fe]">
                        <input type="radio" name="program" value="{{ $k }}" class="mt-1 accent-brand" data-program @checked($prog === $k)>
                        <span><b class="text-navy">{{ __($t) }}</b><span class="block text-sm text-muted">{{ __($d) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('program')<p class="error">{{ $message }}</p>@enderror

            <div class="grid gap-4 rounded-xl bg-soft p-4" data-program-box="points" @if ($prog !== 'points') hidden @endif>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="point_step">{{ __('Tranche d\'achat (DA)') }}</label>
                        <input class="input" id="point_step" name="point_step" type="number" min="1" inputmode="numeric" value="{{ old('point_step', $shop->point_step) }}" data-pt>
                        @error('point_step')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="point_value">{{ __('Points par tranche') }}</label>
                        <input class="input" id="point_value" name="point_value" type="number" min="1" inputmode="numeric" value="{{ old('point_value', $shop->point_value) }}" data-pt>
                        @error('point_value')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="points_required">{{ __('Points pour le cadeau') }}</label>
                        <input class="input" id="points_required" name="points_required" type="number" min="1" inputmode="numeric" value="{{ old('points_required', $shop->points_required) }}" data-pt>
                        @error('points_required')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="rounded-lg bg-white p-3 text-sm font-semibold text-navy" data-pt-example></p>
                <p class="hint">{{ __('Une tranche incomplète ne compte pas ; le surplus au-delà du seuil est gardé pour la carte suivante.') }}</p>
                <div>
                    <label class="label" for="bonus_points">{{ __('Points offerts (bienvenue et parrainage)') }}</label>
                    <input class="input w-40" id="bonus_points" name="bonus_points" type="number" min="0" inputmode="numeric" value="{{ old('bonus_points', $shop->bonus_points) }}">
                    <p class="hint">{{ __('Donnés à la création de la carte si « Cadeau de bienvenue » est coché, et au parrain quand un ami invité fait son premier achat.') }}</p>
                </div>
            </div>

            <div data-program-box="stamps" @if ($prog === 'points') hidden @endif>
                <label class="label" for="stamps_required">{{ __('Nombre de tampons pour le cadeau') }}</label>
                <select class="input w-40" id="stamps_required" name="stamps_required">
                    @for ($n = 3; $n <= 20; $n++)<option value="{{ $n }}" @selected(old('stamps_required', $shop->stamps_required) == $n)>{{ __(':n tampons', ['n' => $n]) }}</option>@endfor
                </select>
                <p class="hint">{{ __('Conseil : 8 à 10 pour un café, 5 à 6 pour un coiffeur. Le dernier tampon est le cadeau.') }}</p>
            </div>
            <div data-program-box="stamps" @if ($prog === 'points') hidden @endif>
                <span class="label">{{ __('Image dans les tampons') }}</span>
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-7" role="radiogroup" aria-label="{{ __('Image dans les tampons') }}">
                    @foreach (config('fidelite.stamp_icons') as $key => $ic)
                        @php $noLogo = $key === 'logo' && ! $shop->logoUrl(); @endphp
                        <label class="flex flex-col items-center gap-1.5 rounded-xl border-2 border-line p-2 text-center transition has-[:checked]:border-brand has-[:checked]:bg-brand/5 {{ $noLogo ? 'cursor-not-allowed opacity-50' : 'cursor-pointer hover:border-[#b8c6d8]' }}" @if ($noLogo) title="{{ __('Ajoutez d\'abord votre logo dans Paramètres') }}" @endif>
                            <input type="radio" name="stamp_icon" value="{{ $key }}" class="sr-only" data-stamp-icon @checked(old('stamp_icon', $shop->stampIcon()) === $key) @disabled($noLogo)>
                            <span class="grid size-11 place-items-center overflow-hidden rounded-full text-white" style="background: {{ $shop->color }}">
                                @if ($key === 'logo' && $shop->logoUrl())
                                    <img src="{{ $shop->logoUrl() }}" alt="" class="size-full bg-white object-contain p-1">
                                @else
                                    <svg viewBox="0 0 24 24" class="size-6 fill-none stroke-current" stroke-width="{{ $key === 'check' ? 2.6 : 2 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $ic['path'] ?? config('fidelite.stamp_icons.check.path') }}"/></svg>
                                @endif
                            </span>
                            <span class="text-[11px] font-semibold leading-tight text-navy">{{ __($ic['name']) }}</span>
                        </label>
                    @endforeach
                </div>
                @if (! $shop->logoUrl())<p class="hint">{{ __('« Votre logo » est disponible après l\'ajout de votre logo dans') }} <a class="font-semibold text-brand underline" href="{{ route('settings.edit') }}">{{ __('Paramètres') }}</a>.</p>@endif
                @error('stamp_icon')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div data-program-box="stamps" @if ($prog === 'points') hidden @endif>
                <span class="label">{{ __('Aperçu') }}</span>
                <div class="max-w-sm rounded-2xl p-4 text-white" style="--shop: {{ $shop->color }}; background: linear-gradient(150deg, {{ $shop->color }}, color-mix(in srgb, {{ $shop->color }} 60%, #000))">
                    <div class="grid gap-2" data-stamp-preview style="grid-template-columns: repeat(5, minmax(0, 1fr))"></div>
                    <p class="mt-3 text-xs opacity-85" data-stamp-preview-text></p>
                </div>
                <template id="stamp-gift"><svg viewBox="0 0 24 24" class="size-[58%] fill-none stroke-current" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z"/></svg></template>
                @foreach (config('fidelite.stamp_icons') as $key => $ic)
                    <template id="stamp-{{ $key }}">@if ($key === 'logo' && $shop->logoUrl())<img src="{{ $shop->logoUrl() }}" alt="" class="size-[74%] rounded-full object-contain">@else<svg viewBox="0 0 24 24" class="size-[55%] fill-none stroke-current" stroke-width="{{ $key === 'check' ? 2.6 : 2 }}" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['path'] ?? config('fidelite.stamp_icons.check.path') }}"/></svg>@endif</template>
                @endforeach
            </div>
            @include('partials.tr-fields', ['field' => 'reward', 'label' => __('Cadeau offert (ex. : un café offert, -50 % sur la coupe, bon d\'achat de 500 DA)'), 'values' => $shop->reward ?? [], 'required' => true, 'max' => 80])
            <label class="flex items-start gap-2"><input type="hidden" name="welcome_stamp" value="0"><input type="checkbox" name="welcome_stamp" value="1" class="check mt-0.5" @checked(old('welcome_stamp', $shop->welcome_stamp))>
                <span><b class="text-navy">{{ __('Cadeau de bienvenue') }}</b><span class="block text-sm text-muted">{{ __('Carte à tampons : le premier tampon est offert. Carte à points : les points offerts ci-dessus. Le client a envie de revenir.') }}</span></span></label>
            @if ($shop->allows('referral'))
                <label class="flex items-start gap-2"><input type="hidden" name="referral" value="0"><input type="checkbox" name="referral" value="1" class="check mt-0.5" @checked(old('referral', $shop->referral))>
                    <span><b class="text-navy">{{ __('Parrainage') }}</b><span class="block text-sm text-muted">{{ __('Chaque client peut inviter ses amis depuis sa carte. Quand un ami invité vient pour la première fois (premier tampon ou premier achat), le client qui l\'a invité gagne un tampon, ou les points offerts pour une carte à points.') }}</span></span></label>
            @endif
        </section>

        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">{{ __('Comment tamponner') }}</h2>
            <p class="-mt-3 text-sm text-muted" data-program-box="points" @if ($prog !== 'points') hidden @endif>{{ __('Carte à points : avec le code, vous tapez le montant puis votre code sur le téléphone du client ; avec le scan, vous saisissez le montant sur votre téléphone.') }}</p>
            <div class="grid gap-3">
                @foreach ([
                    'both' => ['Code ou scan', 'Le client choisit : vous saisissez votre code sur son téléphone, ou vous scannez sa carte.'],
                    'code' => ['Code commerçant', 'Vous tapez votre code à 4 chiffres sur le téléphone du client. Rien à sortir.'],
                    'scan' => ['Scan de la carte', 'Vous scannez le QR de la carte du client avec votre téléphone. Le plus sûr.'],
                ] as $k => [$t, $d])
                    <label class="flex items-start gap-3 rounded-xl border p-4 {{ old('stamp_method', $shop->stamp_method) === $k ? 'border-brand bg-[#f0f8fe]' : 'border-line' }}">
                        <input type="radio" name="stamp_method" value="{{ $k }}" class="mt-1 accent-brand" @checked(old('stamp_method', $shop->stamp_method) === $k)>
                        <span><b class="text-navy">{{ __($t) }}</b><span class="block text-sm text-muted">{{ __($d) }}</span></span>
                    </label>
                @endforeach
            </div>
            <div>
                <label class="label" for="cooldown_minutes">{{ __('Délai entre deux passages d\'un même client') }}</label>
                <select class="input w-60" id="cooldown_minutes" name="cooldown_minutes">
                    @foreach ([0 => __('Aucun'), 30 => __('30 minutes'), 60 => __('1 heure'), 180 => __('3 heures'), 360 => __('6 heures'), 720 => __('12 heures'), 1440 => __('24 heures')] as $m => $l)
                        <option value="{{ $m }}" @selected(old('cooldown_minutes', $shop->cooldown_minutes) == $m)>{{ $l }}</option>
                    @endforeach
                </select>
                <p class="hint">{{ __('Évite les tampons en double lors d\'une même visite.') }}</p>
            </div>
        </section>
        <section class="card grid gap-5 p-6" id="theme">
            <div>
                <h2 class="font-extrabold text-navy">{{ __('Thème de la page client') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('L\'allure de la carte sur le téléphone de vos clients. Votre couleur (:color) est utilisée dans chaque thème ; vous la changez dans Paramètres.', ['color' => "\u{2066}".$shop->color."\u{2069}"]) }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                @foreach (config('fidelite.themes') as $key => $th)
                    @php
                        [$bg, $cardBg, $ink] = $th['preview'];
                        $c = $shop->color;
                        $bg = ['brand' => $c, 'tint' => "color-mix(in srgb, $c 14%, #fffdf7)"][$bg] ?? $bg;
                        $cardBg = ['brand' => "linear-gradient(150deg, $c, color-mix(in srgb, $c 60%, #000))", 'glass' => 'rgba(255,255,255,.2)'][$cardBg] ?? $cardBg;
                        $cardStyle = match ($key) {
                            'minimal' => "border:2px solid $c",
                            'pop' => 'border:2px solid #111;box-shadow:3px 3px 0 #111',
                            'elegant' => 'outline:1px solid #b9a37a;outline-offset:-4px',
                            'aurore' => 'border:1px solid rgba(255,255,255,.4)',
                            'kraft' => 'border-radius:4px',
                            default => '',
                        };
                        $on = match ($key) { 'minimal', 'nuit', 'kraft' => $c, 'elegant' => '#c8a868', default => '#fff' };
                        $onBorder = match ($key) { 'pop' => '1.5px solid #111', default => '0' };
                        $off = match ($key) { 'minimal' => "1px solid color-mix(in srgb, $c 40%, #fff)", 'nuit' => "1px dashed color-mix(in srgb, $c 55%, #555)", 'pop' => '1.5px solid #111', 'kraft' => '1px dashed rgba(59,42,26,.5)', default => '1px dashed rgba(255,255,255,.6)' };
                        $ok = $shop->planAllowsTheme($key);
                    @endphp
                    <label class="group relative rounded-xl border-2 border-line p-2.5 transition has-[:checked]:border-brand has-[:checked]:bg-brand/5 {{ $ok ? 'cursor-pointer hover:border-[#b8c6d8]' : 'cursor-not-allowed' }}">
                        <input type="radio" name="theme" value="{{ $key }}" class="sr-only" @checked(old('theme', $shop->activeTheme()) === $key) @disabled(! $ok)>
                        <div class="grid h-32 place-items-center overflow-hidden rounded-lg border border-black/5 {{ $ok ? '' : 'opacity-60' }}" style="background: {{ $bg }}" aria-hidden="true">
                            <div class="w-[78%] rounded-xl p-2" style="background: {{ $cardBg }}; {{ $cardStyle }}">
                                <div class="mb-1.5 flex justify-between"><span class="h-1 w-8 rounded-full" style="background: {{ in_array($key, ['minimal', 'kraft']) ? $ink : '#fff' }}; opacity:.7"></span><span class="h-1 w-4 rounded-full" style="background: {{ in_array($key, ['minimal', 'kraft']) ? $ink : '#fff' }}"></span></div>
                                <div class="grid grid-cols-5 gap-1">
                                    @for ($i = 1; $i <= 10; $i++)
                                        <span class="aspect-square rounded-full" style="{{ $i <= 6 ? "background: $on; border: $onBorder" : "border: $off" }}"></span>
                                    @endfor
                                </div>
                                <div class="mt-1.5 h-3 rounded" style="background: {{ in_array($key, ['minimal']) ? "color-mix(in srgb, $c 10%, #fff)" : ($key === 'pop' ? '#fff' : 'rgba(255,255,255,.16)') }}; {{ $key === 'pop' ? 'border:1.5px solid #111' : '' }}"></div>
                            </div>
                        </div>
                        <div class="mt-2 flex items-center justify-between gap-2">
                            <b class="text-sm text-navy">{{ __($th['name']) }}</b>
                            @unless ($ok)<span class="pro">{{ __(collect(config('fidelite.plans'))->first(fn ($p) => ($p['themes'] ?? null) === null || in_array($key, $p['themes'], true))['name'] ?? 'Pro') }}</span>@endunless
                            <span class="pill hidden bg-brand text-white group-has-[:checked]:inline-flex">{{ __('Actif') }}</span>
                        </div>
                        <p class="mt-1 text-xs leading-snug text-muted">{{ __($th['desc']) }}</p>
                        <a href="{{ route('card.join', ['shop' => $shop->slug, 'theme' => $key]) }}" target="_blank" rel="noopener" class="relative z-10 mt-1.5 inline-block text-xs font-bold text-brand hover:underline">{{ __('Aperçu') }} ↗</a>
                    </label>
                @endforeach
            </div>
            @error('theme')<p class="error">{{ $message }}</p>@enderror
        </section>
        <div><button class="btn">{{ __('Enregistrer') }}</button></div>
    </form>

    <aside class="grid content-start gap-6">
        <section class="card p-6">
            <h2 class="font-extrabold text-navy">{{ __('Code commerçant') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('À saisir sur le téléphone du client pour ajouter un tampon ou remettre le cadeau. Ne le donnez qu\'à votre équipe.') }}</p>
            <p class="mt-4 rounded-xl bg-soft py-4 text-center text-4xl font-extrabold tracking-[.4em] text-navy" dir="ltr">{{ $shop->stamp_code }}</p>
            <form method="post" action="{{ route('card.code') }}" class="mt-3" data-confirm="{{ __('Créer un nouveau code ? L\'ancien ne fonctionnera plus.') }}">@csrf<button class="btn btn-line w-full">{{ __('Changer le code') }}</button></form>
            <p class="hint">{{ __('Changez-le si un employé part ou si le code a été vu.') }}</p>
        </section>
        <section class="card p-6">
            <h2 class="font-extrabold text-navy">{{ __('Aperçu client') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ __('Ouvrez la page que vos clients voient en scannant votre affiche.') }}</p>
            <a class="btn btn-line mt-4 w-full" href="{{ $shop->publicUrl() }}" target="_blank" rel="noopener">{{ __('Voir la page client') }} ↗</a>
        </section>
    </aside>
</div>
@endsection
