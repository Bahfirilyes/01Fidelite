{{-- Image d'un tampon obtenu. Paramètres : $shop, $icon (clé de fidelite.stamp_icons) --}}
@if ($icon === 'logo' && $shop->logoUrl())
    <img class="stamp-logo" src="{{ $shop->logoUrl() }}" alt="">
@else
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ config("fidelite.stamp_icons.$icon.path") ?? config('fidelite.stamp_icons.check.path') }}"/></svg>
@endif
