{{-- Installer l'espace commerçant sur le téléphone (bouton natif Chrome/Android, sinon les gestes à faire) --}}
@php($ios = (bool) preg_match('/iPhone|iPad|iPod/i', (string) request()->userAgent()))
<section class="card flex flex-wrap items-center gap-4 p-5" data-app-install data-sw="{{ asset('sw.js') }}" data-scope="{{ url('/dashboard') }}">
    <img src="{{ route('app.icon', 192) }}" alt="" width="52" height="52" class="rounded-xl">
    <div class="min-w-0 flex-1">
        <h2 class="font-extrabold text-navy">{{ __('Application sur votre téléphone') }}</h2>
        <p class="text-sm text-muted" data-app-text>{{ __('Une icône 01Fidélité sur votre écran d\'accueil : votre espace s\'ouvre en un geste pour donner des tampons, sans chercher le lien.') }}</p>
        <p class="text-sm font-semibold text-emerald-700" data-app-done hidden>{{ __('✓ L\'application est installée : ouvrez-la depuis l\'icône 01Fidélité de votre écran d\'accueil.') }}</p>
    </div>
    <button type="button" class="btn w-full sm:w-auto" data-app-btn>{{ __('Installer l\'application') }}</button>
    <ol class="w-full list-decimal space-y-1 rounded-xl bg-soft px-8 py-3 ps-8 text-sm text-navy" data-app-help hidden>
        @if ($ios)
            <li>{{ __('Ouvrez cette page dans Safari.') }}</li>
            <li>{{ __('Touchez le bouton Partager (le carré avec une flèche vers le haut).') }}</li>
            <li>{{ __('Choisissez « Sur l\'écran d\'accueil », puis « Ajouter ».') }}</li>
        @else
            <li>{{ __('Ouvrez cette page dans Chrome.') }}</li>
            <li>{{ __('Touchez le menu ⋮ en haut du navigateur.') }}</li>
            <li>{{ __('Choisissez « Installer l\'application » ou « Ajouter à l\'écran d\'accueil », puis confirmez.') }}</li>
        @endif
    </ol>
</section>
