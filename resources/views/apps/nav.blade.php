{{-- Menu : « Mes applications » 01Consulting (passage d'une appli à l'autre sans mot de passe) --}}
@if (\App\Apps\Apps::enabled() && auth()->check() && ! auth()->user()->isAdmin())
    @php($myApps = app(\App\Apps\Apps::class)->forUser(auth()->user()))
    <div class="border-t border-white/10 px-4 py-3">
        <p class="px-3 pb-1 text-xs font-bold uppercase tracking-wide text-white/50">{{ __('Mes applications') }}</p>
        <span class="nav-link on">{{ config('apps.catalog.'.\App\Apps\Apps::self().'.icon') }} {{ config('apps.catalog.'.\App\Apps\Apps::self().'.name') }}</span>
        @foreach ($myApps as $a)
            @if ($a['link'])
                <form method="post" action="{{ route('apps.open', $a['key']) }}">@csrf<button class="nav-link w-full text-start">{{ $a['icon'] }} {{ $a['name'] }} ↗</button></form>
            @endif
        @endforeach
        <a href="{{ route('apps.index') }}" class="nav-link {{ request()->routeIs('apps.*') ? 'on' : '' }}">＋ {{ __('Autres applications') }}</a>
    </div>
@endif
