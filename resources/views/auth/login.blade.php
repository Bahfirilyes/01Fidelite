@extends('layouts.auth')
@section('title', 'Connexion')
@section('content')
    <h2 class="text-3xl font-extrabold text-navy">Connexion</h2>
    <p class="mt-2 text-muted">Accédez à l'espace de votre commerce.</p>

    <form method="post" action="{{ route('login') }}" class="mt-8 grid gap-5">
        @csrf
        <div>
            <label class="label" for="email">E-mail ou numéro WhatsApp</label>
            <input class="input" id="email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="password">Mot de passe</label>
            <input class="input" id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1" class="check"> Rester connecté</label>
        <button class="btn w-full">Se connecter</button>
    </form>

    @if (config('fidelite.registration'))
        <p class="mt-8 text-sm text-muted">Pas encore de compte ? <a class="font-bold text-brand" href="{{ route('register') }}">Créer la carte de fidélité de mon commerce</a></p>
    @endif
@endsection
