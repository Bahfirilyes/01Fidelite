@extends('layouts.app', ['title' => 'Mot de passe et accès'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">Mot de passe et accès</h1>
<p class="mt-1 text-muted">Votre e-mail de connexion et votre mot de passe.</p>
<form method="post" action="{{ route('access.update') }}" class="card mt-8 grid max-w-xl gap-5 p-6">
    @csrf @method('put')
    @if ($needsEmail ?? false)
        <p class="text-sm text-muted">Ajoutez votre <b>e-mail</b> : avec ce mot de passe, il vous servira à vous connecter plus tard.</p>
    @elseif ($placeholder)
        <p class="text-sm text-muted">Pour vous connecter plus tard, tapez votre <b>numéro WhatsApp</b> (+{{ preg_replace('/\D/', '', $shop->whatsapp ?? '') }}) et ce mot de passe. Vous pouvez aussi ajouter un e-mail.</p>
    @endif
    <div>
        <label class="label" for="email">E-mail {{ $placeholder && ! ($needsEmail ?? false) ? '(facultatif)' : '' }}</label>
        <input class="input" id="email" name="email" type="email" value="{{ old('email', $placeholder ? '' : auth()->user()->email) }}" maxlength="190" autocomplete="email" {{ $placeholder && ! ($needsEmail ?? false) ? '' : 'required' }}>
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    @unless ($placeholder)
        <div>
            <label class="label" for="current_password">Mot de passe actuel</label>
            <input class="input" id="current_password" name="current_password" type="password" required autocomplete="current-password">
            @error('current_password')<p class="error">{{ $message }}</p>@enderror
        </div>
    @endunless
    <div>
        <label class="label" for="password">Nouveau mot de passe</label>
        <input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        <p class="hint">8 caractères au moins.</p>
        @error('password')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="password_confirmation">Confirmez le mot de passe</label>
        <input class="input" id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
    </div>
    <button class="btn">Enregistrer</button>
</form>
@endsection
