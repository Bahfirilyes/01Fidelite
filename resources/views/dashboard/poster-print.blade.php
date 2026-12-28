@php
    $sizes = ['a4' => ['210mm', '297mm', 1], 'a5' => ['148mm', '210mm', .72], 'a6' => ['105mm', '148mm', .52]];
    [$w, $h, $k] = $sizes[$format];
    $loc = $shop->activeDefaultLocale();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Affiche {{ strtoupper($format) }} · {{ $shop->name }}</title>
<link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:600,800|cairo:700,800&display=swap" rel="stylesheet">
<style>
    @page { size: {{ $w }} {{ $h }}; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e9edf2; font-family: 'Plus Jakarta Sans', sans-serif; color: #16233b; }
    .sheet { width: {{ $w }}; height: {{ $h }}; margin: 10mm auto; background: #fff; display: flex; flex-direction: column; align-items: center; text-align: center; padding: calc(16mm * {{ $k }}); --c: {{ $shop->color }}; border-top: calc(10mm * {{ $k }}) solid var(--c); }
    .logo { width: calc(26mm * {{ $k }}); height: calc(26mm * {{ $k }}); border-radius: 22%; object-fit: contain; }
    .logo-wide { display: block; max-width: calc(110mm * {{ $k }}); max-height: calc(30mm * {{ $k }}); width: auto; height: auto; object-fit: contain; }
    .logo-txt { display: grid; place-items: center; background: var(--c); color: #fff; font-weight: 800; font-size: calc(40pt * {{ $k }}); }
    h1 { margin: calc(5mm * {{ $k }}) 0 0; font-size: calc(30pt * {{ $k }}); line-height: 1.1; }
    .ar { font-family: 'Cairo', sans-serif; direction: rtl; }
    .main { flex: 1; width: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; }
    .offer { margin-top: calc(7mm * {{ $k }}); padding: calc(4mm * {{ $k }}) calc(7mm * {{ $k }}); border-radius: calc(5mm * {{ $k }}); background: color-mix(in srgb, var(--c) 9%, #fff); }
    .big { margin: 0; font-size: calc(21pt * {{ $k }}); font-weight: 800; color: var(--c); line-height: 1.25; }
    .big.ar { margin-top: calc(2.5mm * {{ $k }}); font-size: calc(22pt * {{ $k }}); }
    /* nombres isolés : « 20 000 » reste dans l'ordre au milieu du texte arabe */
    .n { unicode-bidi: isolate; direction: ltr; white-space: nowrap; font-family: 'Plus Jakarta Sans', sans-serif; }
    .dots { display: flex; gap: calc(2.5mm * {{ $k }}); justify-content: center; margin: calc(7mm * {{ $k }}) 0; flex-wrap: wrap; max-width: 80%; }
    .dots i { width: calc(7mm * {{ $k }}); height: calc(7mm * {{ $k }}); border-radius: 50%; border: calc(.6mm * {{ $k }}) dashed var(--c); }
    .dots i.on { background: var(--c); border-style: solid; }
    .qr { margin-top: calc(8mm * {{ $k }}); width: calc(78mm * {{ $k }}); padding: calc(4mm * {{ $k }}); border: calc(1mm * {{ $k }}) solid var(--c); border-radius: calc(6mm * {{ $k }}); }
    .qr svg { display: block; width: 100%; height: auto; }
    .scan { margin: calc(6mm * {{ $k }}) 0 0; font-size: calc(17pt * {{ $k }}); font-weight: 800; }
    .scan.ar { margin-top: calc(1mm * {{ $k }}); }
    .foot { width: 100%; margin-top: calc(6mm * {{ $k }}); padding-top: calc(4mm * {{ $k }}); border-top: calc(.3mm * {{ $k }}) solid #e3e8ef; font-size: calc(10pt * {{ $k }}); color: #5d6b80; line-height: 1.6; }
    .foot b { color: #16233b; }
    .brand { margin-top: calc(1.5mm * {{ $k }}); font-size: calc(9.5pt * {{ $k }}); }
    .brand b { color: #068fd9; }
    .bar { position: fixed; top: 12px; right: 12px; }
    .bar button { font: inherit; font-weight: 800; padding: 10px 18px; border: 0; border-radius: 10px; background: #068fd9; color: #fff; cursor: pointer; }
    @media print { body { background: #fff; } .sheet { margin: 0; zoom: 1 !important; } .bar { display: none; } }
    @media screen and (max-width: 640px) { body { overflow-x: hidden; } .sheet { margin: 56px auto 10px; } }
</style>
</head>
<body>
<div class="bar"><button onclick="window.print()">{{ __('Imprimer') }}</button></div>
<div class="sheet">
    @if ($shop->logoIsWide())<img class="logo-wide" src="{{ $shop->logoUrl() }}" alt="">@elseif ($shop->logoUrl())<img class="logo" src="{{ $shop->logoUrl() }}" alt="">@else<span class="logo logo-txt">{{ mb_substr($shop->name, 0, 1) }}</span>@endif
    <h1>{{ $shop->name }}</h1>
    <div class="main">
        <div class="offer">
        @if ($shop->isPoints())
            @php($da = number_format($shop->goalAmount(), 0, ',', "\u{00A0}"))
            <p class="big"><span class="n">{{ $da }}&nbsp;DA</span> d'achats = {{ $shop->tr('reward', 'fr', $loc) }}</p>
            <p class="big ar" dir="rtl">{{ $shop->tr('reward', 'ar', $loc) }} عند مشتريات بقيمة <span class="n">{{ $da }}</span>&nbsp;دج</p>
        @else
            <p class="big"><span class="n">{{ $shop->stamps_required }}</span> tampons = {{ $shop->tr('reward', 'fr', $loc) }}</p>
            <p class="big ar" dir="rtl"><span class="n">{{ $shop->stamps_required }}</span> طوابع = {{ $shop->tr('reward', 'ar', $loc) }}</p>
        @endif
        </div>
        @unless ($shop->isPoints())
            <div class="dots">@for ($i = 1; $i <= $shop->stamps_required; $i++)<i class="{{ $i <= 3 ? 'on' : '' }}"></i>@endfor</div>
        @endunless
        <div class="qr">{!! \App\Services\QrCode::svg($shop->publicUrl(), 400, 0) !!}</div>
        <p class="scan">Scannez pour votre carte de fidélité</p>
        <p class="scan ar" dir="rtl">امسح الرمز للحصول على بطاقة الوفاء</p>
    </div>
    <div class="foot">
        <div>Sans application · <span class="ar" dir="rtl">بدون تطبيق</span></div>
        <div class="brand"><b>01Fidélité</b> par <b>01consulting</b></div>
    </div>
</div>
<script>
    // sur téléphone : l'affiche est réduite à la largeur de l'écran (l'impression garde la vraie taille)
    const sheet = document.querySelector('.sheet');
    const fit = () => { sheet.style.zoom = ''; const k = (window.innerWidth - 16) / sheet.offsetWidth; if (k < 1) sheet.style.zoom = k; };
    fit(); addEventListener('resize', fit);
</script>
</body>
</html>
