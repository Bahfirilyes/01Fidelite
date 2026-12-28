@extends('layouts.app', ['title' => 'Affiche QR code'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">{{ __('Affiche QR code') }}</h1>
<p class="mt-1 text-muted">{{ __('Posez-la sur le comptoir ou la vitrine : vos clients scannent et créent leur carte.') }}</p>
<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[320px_1fr]">
    <section class="card p-6 text-center">
        <div class="mx-auto w-56">{!! \App\Services\QrCode::svg($shop->publicUrl(), 240, 1) !!}</div>
        <p class="mt-3 break-all text-sm text-muted">{{ $shop->publicUrl() }}</p>
        <button type="button" class="btn btn-line btn-sm mt-3" data-copy="{{ $shop->publicUrl() }}">{{ __('Copier le lien') }}</button>
    </section>
    <section class="card grid content-start gap-4 p-6">
        <h2 class="font-extrabold text-navy">{{ __('Imprimer l\'affiche') }}</h2>
        <p class="text-sm text-muted">{{ __('Affiche en français et en arabe, avec votre logo, le cadeau et le QR code.') }}</p>
        <div class="flex flex-wrap gap-2">
            @foreach (['a6' => __('A6 (chevalet)'), 'a5' => __('A5 (comptoir)'), 'a4' => __('A4 (vitrine)')] as $f => $l)
                <a class="btn {{ $f === 'a5' ? '' : 'btn-line' }}" href="{{ route('poster.print', ['format' => $f]) }}" target="_blank" rel="noopener">{{ $l }}</a>
            @endforeach
        </div>
        <a class="text-sm font-bold text-brand" href="{{ route('poster.qr') }}">{{ __('Télécharger le QR code seul (SVG, pour votre imprimeur)') }}</a>
        <p class="rounded-xl bg-soft px-4 py-3 text-sm">{{ __('Le QR code ne change jamais, même si vous modifiez le nom ou le cadeau : vous pouvez l\'imprimer une fois pour toutes.') }}</p>
    </section>
</div>
@endsection
