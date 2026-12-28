{{-- Bouton de langue de l'espace commerçant : propose l'autre langue --}}
@php($other = app()->getLocale() === 'ar' ? 'fr' : 'ar')
<form method="post" action="{{ route('locale', $other) }}" class="{{ $class ?? '' }}">
    @csrf
    <button class="{{ $btn ?? 'nav-link w-full' }}" lang="{{ $other }}">{{ \App\Http\Middleware\PanelLocale::LOCALES[$other] }}</button>
</form>
