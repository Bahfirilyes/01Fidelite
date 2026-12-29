@extends('card.layout')
@if ($shop->logoUrl())
    @section('hero_logo', '1')
@endif
@section('content')
    <section class="hero">
        @if ($shop->logoUrl())
            <img class="hero-logo {{ $shop->logoIsWide() ? 'wide' : '' }}" src="{{ $shop->logoUrl() }}" alt="{{ $shop->name }}">
            @unless ($shop->logoIsWide())<p class="hero-name">{{ $shop->name }}</p>@endunless
        @endif
        <p class="eyebrow">{{ __('card.join_title') }}</p>
        @if ($shop->isPoints())
            <p class="lead">{{ __('card.join_reward_points', ['da' => number_format($shop->goalAmount(), 0, ',', "\u{00A0}")]) }}</p>
        @else
            <div class="preview" aria-hidden="true">
                @for ($i = 1; $i <= $shop->stamps_required; $i++)
                    <span class="dot {{ $i <= 2 ? 'on' : '' }}"></span>
                @endfor
            </div>
            <p class="lead">{{ __('card.join_reward', ['n' => $shop->stamps_required]) }}</p>
        @endif
        <p class="reward-big">{{ $shop->tr('reward', app()->getLocale(), $shop->activeDefaultLocale()) }}</p>
        <p class="muted">{{ $shop->isPoints() ? __('card.join_how_points') : __('card.join_how') }}</p>
        @if ($shop->welcome_stamp && (! $shop->isPoints() || $shop->bonus_points))<p class="badge">{{ $shop->isPoints() ? __('card.welcome_points', ['p' => $shop->bonus_points]) : __('card.welcome_stamp') }}</p>@endif
        @if ($referrer)<p class="invited">{{ $shop->isPoints() ? __('card.invited_by_points', ['name' => $referrer->name]) : __('card.invited_by', ['name' => $referrer->name]) }}</p>@endif
    </section>

    @include('card.salon-links')

    @if ($full)
        <p class="flash err">{{ __('card.full') }}</p>
    @else
        <form method="post" action="{{ route('card.store', $shop->slug) }}" class="form">
            @csrf
            @if ($referrer)<input type="hidden" name="ref" value="{{ $referrer->ref_code }}">@endif
            <label for="name">{{ __('card.your_name') }}</label>
            <input id="name" name="name" value="{{ old('name') }}" required maxlength="60" autocomplete="given-name">
            @error('name')<p class="field-err">{{ $message }}</p>@enderror

            <label for="phone">{{ __('card.your_phone') }}</label>
            <input id="phone" name="phone" value="{{ old('phone') }}" type="tel" inputmode="tel" maxlength="20" autocomplete="tel" dir="ltr">
            <p class="hint">{{ __('card.phone_hint') }}</p>
            @error('phone')<p class="field-err">{{ $message }}</p>@enderror

            <button class="btn">{{ __('card.create_card') }}</button>
        </form>
    @endif
    <p class="center"><a class="link" href="{{ route('card.recover', $shop->slug) }}">{{ __('card.have_card') }}</a></p>
@endsection
