@extends('layouts.auth')
@section('title', 'Créer un compte')
@section('content')
    <h2 class="text-3xl font-extrabold text-navy">Créer votre carte de fidélité</h2>
    <p class="mt-2 text-muted">{{ config('fidelite.trial_days') }} jours de formule Pro offerts. Ensuite : Essentiel {{ number_format(config('fidelite.plans.essentiel.price'), 0, ',', ' ') }} DA par an ou Pro {{ number_format(config('fidelite.plans.pro.price'), 0, ',', ' ') }} DA par an. Sans engagement.</p>

    <form method="post" action="{{ route('register') }}" class="mt-8 grid gap-5">
        @csrf
        @foreach (['color', 'stamps', 'reward', 'lang'] as $f)
            @if (filled(old($f, $draft[$f] ?? null)))<input type="hidden" name="{{ $f }}" value="{{ old($f, $draft[$f] ?? null) }}">@endif
        @endforeach
        @if (filled($draft['stamps'] ?? null) || filled($draft['reward'] ?? null))
            <p class="rounded-xl bg-brand/5 border border-brand/15 px-4 py-3 text-sm text-navy">
                @if (filled($draft['color'] ?? null))<span class="inline-block w-3 h-3 rounded-full align-middle me-1" style="background: {{ $draft['color'] }}"></span>@endif
                Votre carte est prête : {{ $draft['stamps'] ?? 10 }} tampons{{ filled($draft['reward'] ?? null) ? ', cadeau « '.$draft['reward'].' »' : '' }}. Vous pourrez tout modifier ensuite.
            </p>
        @endif
        @foreach ([
            ['shop', 'Nom du commerce', 'text', 'organization'],
            ['name', 'Votre nom', 'text', 'name'],
            ['whatsapp', 'Numéro WhatsApp', 'tel', 'tel'],
            ['email', 'E-mail', 'email', 'email'],
        ] as [$f, $label, $type, $ac])
            <div>
                <label class="label" for="{{ $f }}">{{ $label }}</label>
                <input class="input" id="{{ $f }}" name="{{ $f }}" type="{{ $type }}" value="{{ old($f, $f === 'shop' ? ($draft['shop'] ?? '') : '') }}" required autocomplete="{{ $ac }}">
                @error($f)<p class="error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div>
            <label class="label" for="activity">Activité</label>
            <select class="input" id="activity" name="activity">
                <option value="">Choisir…</option>
                @foreach (config('fidelite.activities') as $k => $v)<option value="{{ $k }}" @selected(old('activity', $draft['activity'] ?? null) === $k)>{{ $v }}</option>@endforeach
            </select>
            @error('activity')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="password">Mot de passe</label>
                <input class="input" id="password" name="password" type="password" required autocomplete="new-password">
            </div>
            <div>
                <label class="label" for="password_confirmation">Confirmation</label>
                <input class="input" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            </div>
            @error('password')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
        </div>
        <button class="btn w-full">Créer mon compte</button>
    </form>
    <p class="mt-8 text-sm text-muted">Déjà inscrit ? <a class="font-bold text-brand" href="{{ route('login') }}">Se connecter</a></p>
@endsection
