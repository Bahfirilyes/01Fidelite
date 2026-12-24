@extends('layouts.app', ['title' => 'Mon accès'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">Mon accès</h1>
<form method="post" action="{{ route('access.update') }}" class="card mt-8 grid max-w-xl gap-5 p-6">
    @csrf @method('put')
    @if ($placeholder)
        <p class="text-sm text-muted">Pour vous connecter plus tard, tapez votre <b>numéro WhatsApp</b> (+{{ preg_replace('/\D/', '', $shop->whatsapp ?? '') }}) et ce mot de passe. Vous pouvez aussi ajouter un e-mail.</p>
    @endif
    <div>
        <label class="label" for="email">E-mail {{ $placeholder ? '(facultatif)' : '' }}</label>
        <input class="input" id="email" name="email" type="email" value="{{ old('email', $placeholder ? '' : auth()->user()->email) }}" maxlength="190" autocomplete="email" {{ $placeholder ? '' : 'required' }}>
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="password">Nouveau mot de passe</label>
        <input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        @error('password')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="password_confirmation">Confirmez le mot de passe</label>
        <input class="input" id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
    </div>
    <button class="btn">Enregistrer</button>
</form>
@endsection
