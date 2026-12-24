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
    .big { margin: calc(8mm * {{ $k }}) 0 0; font-size: calc(22pt * {{ $k }}); font-weight: 800; color: var(--c); line-height: 1.2; }
    .big.ar { margin-top: calc(2mm * {{ $k }}); }
    .dots { display: flex; gap: calc(2.5mm * {{ $k }}); justify-content: center; margin: calc(7mm * {{ $k }}) 0; flex-wrap: wrap; max-width: 80%; }
    .dots i { width: calc(7mm * {{ $k }}); height: calc(7mm * {{ $k }}); border-radius: 50%; border: calc(.6mm * {{ $k }}) dashed var(--c); }
    .dots i.on { background: var(--c); border-style: solid; }
    .qr { width: calc(78mm * {{ $k }}); padding: calc(4mm * {{ $k }}); border: calc(1mm * {{ $k }}) solid var(--c); border-radius: calc(6mm * {{ $k }}); }
    .qr svg { display: block; width: 100%; height: auto; }
    .scan { margin: calc(6mm * {{ $k }}) 0 0; font-size: calc(17pt * {{ $k }}); font-weight: 800; }
    .scan.ar { margin-top: calc(1mm * {{ $k }}); }
    .small { margin-top: auto; font-size: calc(10pt * {{ $k }}); color: #5d6b80; }
    .bar { position: fixed; top: 12px; right: 12px; }
    .bar button { font: inherit; font-weight: 800; padding: 10px 18px; border: 0; border-radius: 10px; background: #068fd9; color: #fff; cursor: pointer; }
    @media print { body { background: #fff; } .sheet { margin: 0; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Imprimer</button></div>
<div class="sheet">
    @if ($shop->logoIsWide())<img class="logo-wide" src="{{ $shop->logoUrl() }}" alt="">@elseif ($shop->logoUrl())<img class="logo" src="{{ $shop->logoUrl() }}" alt="">@else<span class="logo logo-txt">{{ mb_substr($shop->name, 0, 1) }}</span>@endif
    <h1>{{ $shop->name }}</h1>
    @if ($shop->isPoints())
        @php($da = number_format($shop->goalAmount(), 0, ',', ' '))
        <p class="big">{{ $da }} DA d'achats = {{ $shop->tr('reward', 'fr', $loc) }}</p>
        <p class="big ar">{{ $da }} دج من المشتريات = {{ $shop->tr('reward', 'ar', $loc) }}</p>
    @else
        <p class="big">{{ $shop->stamps_required }} tampons = {{ $shop->tr('reward', 'fr', $loc) }}</p>
        <p class="big ar">{{ $shop->stamps_required }} طوابع = {{ $shop->tr('reward', 'ar', $loc) }}</p>
        <div class="dots">@for ($i = 1; $i <= $shop->stamps_required; $i++)<i class="{{ $i <= 3 ? 'on' : '' }}"></i>@endfor</div>
    @endif
    <div class="qr">{!! \App\Services\QrCode::svg($shop->publicUrl(), 400, 0) !!}</div>
    <p class="scan">Scannez pour votre carte de fidélité</p>
    <p class="scan ar">امسح للحصول على بطاقة الوفاء</p>
    <p class="small">Sans application · بدون تطبيق</p>
</div>
</body>
</html>
