@if ($wa = config('fidelite.vendor_whatsapp'))
    <a class="ms-1 font-bold underline" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode("Bonjour, je souhaite renouveler l'abonnement 01Fidélité de {$shop->name}".($shop->expires_at ? " (échéance {$shop->expires_at->format('d/m/Y')})" : '').'.') }}">{{ __('Renouveler sur WhatsApp') }}</a>
@endif
