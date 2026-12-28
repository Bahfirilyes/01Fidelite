{{-- Mot de passe et accès (dans Paramètres) : formulaire séparé, envoyé à access.update --}}
<form method="post" action="{{ route('access.update') }}" class="card grid gap-5 p-6" id="acces">
    @csrf @method('put')
    <div>
        <h2 class="font-extrabold text-navy">{{ __('Mot de passe et accès') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('Votre e-mail de connexion et votre mot de passe.') }}</p>
    </div>
    @if ($needsEmail ?? false)
        <p class="text-sm text-muted">{{ __('Ajoutez votre e-mail : avec ce mot de passe, il vous servira à vous connecter plus tard.') }}</p>
    @elseif ($shop->whatsapp)
        <p class="text-sm text-muted">{{ __('Pour vous connecter, tapez votre numéro WhatsApp (:n) ou votre e-mail, et votre mot de passe.', ['n' => '0'.substr(preg_replace('/\D/', '', $shop->whatsapp), -9)]) }}</p>
    @endif
    <div>
        <label class="label" for="email">{{ __('E-mail') }} {{ $placeholder && ! ($needsEmail ?? false) ? __('(facultatif)') : '' }}</label>
        <input class="input" id="email" name="email" type="email" value="{{ old('email', $placeholder ? '' : auth()->user()->email) }}" maxlength="190" autocomplete="email" {{ $placeholder && ! ($needsEmail ?? false) ? '' : 'required' }}>
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    @unless ($placeholder)
        <div>
            <label class="label" for="current_password">{{ __('Mot de passe actuel') }}</label>
            <input class="input" id="current_password" name="current_password" type="password" required autocomplete="current-password">
            @error('current_password')<p class="error">{{ $message }}</p>@enderror
        </div>
    @endunless
    <div>
        <label class="label" for="password">{{ __('Nouveau mot de passe') }}</label>
        <input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        <p class="hint">{{ __('8 caractères au moins.') }}</p>
        @error('password')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="label" for="password_confirmation">{{ __('Confirmez le mot de passe') }}</label>
        <input class="input" id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
    </div>
    <div><button class="btn">{{ __('Enregistrer') }}</button></div>
</form>
