@extends('card.layout')
@section('content')
    <section class="hero">
        <h1>{{ __('card.recover_title') }}</h1>
        <p class="muted">{{ __('card.recover_hint') }}</p>
    </section>
    <form method="post" action="{{ route('card.recover', $shop->slug) }}" class="form">
        @csrf
        <label for="name">{{ __('card.your_name') }}</label>
        <input id="name" name="name" value="{{ old('name') }}" required maxlength="60" autocomplete="given-name">
        <label for="phone">{{ __('card.your_phone') }}</label>
        <input id="phone" name="phone" value="{{ old('phone') }}" type="tel" inputmode="tel" required maxlength="20" autocomplete="tel" dir="ltr">
        @error('phone')<p class="field-err">{{ $message }}</p>@enderror
        <button class="btn">{{ __('card.recover_btn') }}</button>
    </form>
    <p class="center"><a class="link" href="{{ $shop->publicUrl() }}">{{ __('card.back') }}</a></p>
@endsection
