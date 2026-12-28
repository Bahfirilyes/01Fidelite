@extends('layouts.auth')
@section('title', 'Créer un compte')
@section('content')
    <h2 class="text-3xl font-extrabold text-navy">{{ __('Créer votre carte de fidélité') }}</h2>
    <p class="mt-2 text-muted">{{ __(':days jours de formule Pro offerts. Ensuite : Essentiel :ess DA par an ou Pro :pro DA par an. Sans engagement.', ['days' => config('fidelite.trial_days'), 'ess' => number_format(config('fidelite.plans.essentiel.price'), 0, ',', "\u{00A0}"), 'pro' => number_format(config('fidelite.plans.pro.price'), 0, ',', "\u{00A0}")]) }}</p>

    <form method="post" action="{{ route('register') }}" class="mt-8 grid gap-5">
        @csrf
        @foreach (['color', 'stamps', 'reward', 'lang'] as $f)
            @if (filled(old($f, $draft[$f] ?? null)))<input type="hidden" name="{{ $f }}" value="{{ old($f, $draft[$f] ?? null) }}">@endif
        @endforeach
        @if (filled($draft['stamps'] ?? null) || filled($draft['reward'] ?? null))
            <p class="rounded-xl bg-brand/5 border border-brand/15 px-4 py-3 text-sm text-navy">
                @if (filled($draft['color'] ?? null))<span class="inline-block w-3 h-3 rounded-full align-middle me-1" style="background: {{ $draft['color'] }}"></span>@endif
                {{ __('Votre carte est prête : :n tampons', ['n' => $draft['stamps'] ?? 10]) }}{{ filled($draft['reward'] ?? null) ? __(', cadeau « :reward »', ['reward' => $draft['reward']]) : '' }}. {{ __('Vous pourrez tout modifier ensuite.') }}
            </p>
        @endif
        @foreach ([
            ['shop', 'Nom du commerce', 'text', 'organization'],
            ['name', 'Votre nom', 'text', 'name'],
            ['whatsapp', 'Numéro WhatsApp', 'tel', 'tel'],
            ['email', 'E-mail', 'email', 'email'],
        ] as [$f, $label, $type, $ac])
            <div>
                <label class="label" for="{{ $f }}">{{ __($label) }}</label>
                <input class="input" id="{{ $f }}" name="{{ $f }}" type="{{ $type }}" value="{{ old($f, $f === 'shop' ? ($draft['shop'] ?? '') : '') }}" required autocomplete="{{ $ac }}">
                @error($f)<p class="error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div>
            <label class="label" for="activity">{{ __('Activité') }}</label>
            <select class="input" id="activity" name="activity">
                <option value="">{{ __('Choisir…') }}</option>
                @foreach (config('fidelite.activities') as $k => $v)<option value="{{ $k }}" @selected(old('activity', $draft['activity'] ?? null) === $k)>{{ __($v) }}</option>@endforeach
            </select>
            @error('activity')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="password">{{ __('Mot de passe') }}</label>
                <input class="input" id="password" name="password" type="password" required autocomplete="new-password">
            </div>
            <div>
                <label class="label" for="password_confirmation">{{ __('Confirmation') }}</label>
                <input class="input" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            </div>
            @error('password')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
        </div>
        <button class="btn w-full">{{ __('Créer mon compte') }}</button>
    </form>
    <p class="mt-8 text-sm text-muted">{{ __('Déjà inscrit ?') }} <a class="font-bold text-brand" href="{{ route('login') }}">{{ __('Se connecter') }}</a></p>
@endsection
