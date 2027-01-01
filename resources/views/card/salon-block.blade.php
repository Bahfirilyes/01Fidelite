{{--
    Commerce lié à 01Salon : la file et les rendez-vous du salon dans la carte (une seule carte, une seule appli).
    Le contenu est rempli par card.js à partir de l'état renvoyé par 01Salon (mis à jour toutes les 20 s quand un tour est en cours).
--}}
@php
    $salonBase = route('card.salon.state', [$shop->slug, $customer->token]);
    $salonText = collect([
        'open', 'closed_now', 'hours_today', 'waiting', 'queue_closed', 'ticket', 'ahead', 'next', 'called', 'called_by',
        'cancel_ticket', 'cancel_ticket_q', 'my_bookings', 'cancel', 'cancel_booking_q', 'service', 'barber', 'any', 'day',
        'pick_service', 'no_slot', 'confirm', 'booked', 'today', 'tomorrow', 'need_phone', 'save_phone', 'error', 'notify_hint',
    ])->mapWithKeys(fn ($k) => [$k => __('card.salon_'.$k)])->all() + [
        'take' => __('card.salon_queue'),
        'book' => __('card.salon_booking'),
        'your_phone' => __('card.your_phone'),
    ];
    $intl = ['ar' => 'ar-DZ-u-nu-latn', 'fr' => 'fr-FR', 'en' => 'en-GB'][app()->getLocale()] ?? 'fr-FR';
@endphp
<section class="salon" data-salon="{{ $salonBase }}" data-csrf="{{ csrf_token() }}" data-intl="{{ $intl }}" data-text='@json($salonText)'>
    <div class="salon-head">
        <h2>💈 {{ $shop->salon_name ?: __('card.salon_title') }}</h2>
        <span class="salon-status" data-salon-status hidden></span>
    </div>
    <div data-salon-body><p class="hint">{{ __('card.salon_loading') }}</p></div>
</section>
