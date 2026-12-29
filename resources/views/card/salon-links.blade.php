{{-- Commerce lié à 01Salon : prendre son tour ou réserver depuis la carte (QR commun) --}}
@if ($salon = $shop->salonLinks())
    <section class="salon-links">
        @isset($salon['queue'])<a class="btn big" href="{{ $salon['queue'] }}">💈 {{ __('card.salon_queue') }}</a>@endisset
        @isset($salon['booking'])<a class="btn {{ isset($salon['queue']) ? 'ghost' : 'big' }}" href="{{ $salon['booking'] }}">📅 {{ __('card.salon_booking') }}</a>@endisset
    </section>
@endif
