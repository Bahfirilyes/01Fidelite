{{-- Affiche QR code (dans Paramètres) : le QR du commerce, le lien, et l'affiche à imprimer --}}
<section class="card grid gap-6 p-6 sm:grid-cols-[200px_1fr]" id="affiche">
    <div class="text-center">
        <div class="mx-auto w-44">{!! \App\Services\QrCode::svg($shop->publicUrl(), 200, 1) !!}</div>
        <button type="button" class="btn btn-line btn-sm mt-3" data-copy="{{ $shop->publicUrl() }}">{{ __('Copier le lien') }}</button>
    </div>
    <div class="grid content-start gap-3">
        <h2 class="font-extrabold text-navy">{{ __('Affiche QR code') }}</h2>
        <p class="text-sm text-muted">{{ __('Posez-la sur le comptoir ou la vitrine : vos clients scannent et créent leur carte.') }} {{ __('Affiche en français et en arabe, avec votre logo, le cadeau et le QR code.') }}</p>
        <div class="flex flex-wrap gap-2">
            @foreach (['a6' => __('A6 (chevalet)'), 'a5' => __('A5 (comptoir)'), 'a4' => __('A4 (vitrine)')] as $f => $l)
                <a class="btn btn-sm {{ $f === 'a5' ? '' : 'btn-line' }}" href="{{ route('poster.print', ['format' => $f]) }}" target="_blank" rel="noopener">{{ $l }}</a>
            @endforeach
        </div>
        <a class="text-sm font-bold text-brand" href="{{ route('poster.qr') }}">{{ __('Télécharger le QR code seul (SVG, pour votre imprimeur)') }}</a>
        <p class="break-all text-xs text-muted" dir="ltr">{{ $shop->publicUrl() }}</p>
        <p class="rounded-xl bg-soft px-4 py-3 text-sm">{{ __('Le QR code ne change jamais, même si vous modifiez le nom ou le cadeau : vous pouvez l\'imprimer une fois pour toutes.') }}</p>
    </div>
</section>
