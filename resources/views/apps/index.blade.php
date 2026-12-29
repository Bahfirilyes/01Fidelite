@extends('layouts.app', ['title' => __('Mes applications')])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">{{ __('Mes applications') }}</h1>
<p class="mt-1 max-w-2xl text-muted">{{ __('Toutes les solutions 01Consulting pour votre commerce. Passez de l\'une à l\'autre sans retaper votre mot de passe.') }}</p>

@error('app')<div class="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

<div class="mt-8 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
    <div class="card p-6 ring-2 ring-navy/10">
        <div class="flex items-center gap-3">
            <span class="text-3xl">{{ config('apps.catalog.'.\App\Apps\Apps::self().'.icon') }}</span>
            <div><h2 class="text-lg font-extrabold text-navy">{{ config('apps.catalog.'.\App\Apps\Apps::self().'.name') }}</h2><p class="text-sm font-bold text-emerald-700">✓ {{ __('Vous êtes ici') }}</p></div>
        </div>
        <p class="mt-3 text-sm text-muted">{{ __(config('apps.catalog.'.\App\Apps\Apps::self().'.desc')) }}</p>
    </div>

    @foreach ($apps as $a)
        <div class="card flex flex-col p-6">
            <div class="flex items-center gap-3">
                <span class="text-3xl">{{ $a['icon'] }}</span>
                <div>
                    <h2 class="text-lg font-extrabold text-navy">{{ $a['name'] }}</h2>
                    @if ($a['link'])<p class="text-sm font-bold text-emerald-700">✓ {{ __('Activée') }}@if ($a['link']->name) · {{ $a['link']->name }}@endif</p>
                    @else<p class="text-sm text-muted">{{ __($a['for']) }}</p>@endif
                </div>
            </div>
            <p class="mt-3 flex-1 text-sm text-muted">{{ __($a['desc']) }}</p>
            <div class="mt-5 flex flex-wrap items-center gap-3">
                @if ($a['link'])
                    <form method="post" action="{{ route('apps.open', $a['key']) }}">@csrf<button class="btn">{{ __('Ouvrir') }} ↗</button></form>
                @else
                    <form method="post" action="{{ route('apps.activate', $a['key']) }}" data-confirm="{{ __('Un compte :app va être créé pour « :business », avec votre e-mail et votre mot de passe actuels. Essai gratuit, sans engagement. Continuer ?', ['app' => $a['name'], 'business' => $business]) }}">
                        @csrf<button class="btn">{{ __('Essayer gratuitement') }}</button>
                    </form>
                    @if ($a['site'])<a href="{{ $a['site'] }}" target="_blank" rel="noopener" class="text-sm font-bold text-navy underline">{{ __('En savoir plus') }}</a>@endif
                @endif
            </div>
        </div>
    @endforeach
</div>
@endsection
