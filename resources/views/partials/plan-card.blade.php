{{-- Carte « Abonnement » : formule, échéance, utilisation et options incluses --}}
@php
    $plan = $shop->planConfig();
    $used = $shop->customers()->count();
    $max = $shop->limit('max_customers');
    $features = [
        ['Carte en anglais', in_array('en', $shop->planLocales(), true)],
        ['Statistiques détaillées', $shop->allows('stats')],
        ['Avis Google et réseaux sociaux sur la carte', $shop->allows('links')],
        ['Notifications aux clients', $shop->allows('push')],
        ...(\App\Services\Wallet\Wallet::active() ? [['Carte Wallet et alerte de proximité', $shop->allows('wallet')]] : []),
        ['Parrainage entre clients', $shop->allows('referral')],
        ['Clients à relancer sur WhatsApp', $shop->allows('relaunch')],
        ['Sans mention « 01Fidélité »', ! $shop->allows('branding')],
    ];
@endphp
<section class="card p-6 text-sm" id="plan">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-extrabold text-navy">{{ __('Abonnement') }}</h2>
        <span class="pill {{ $shop->activePlan() === 'pro' ? 'bg-navy text-white' : 'bg-soft text-navy' }}">{{ __($plan['name']) }}</span>
    </div>
    <p class="mt-1 text-muted">{{ __($plan['tagline']) }}</p>
    @if ($shop->isExpired())
        <p class="mt-3">{{ __('Formule :plan expirée le :date.', ['plan' => __(config('fidelite.plans.'.$shop->plan.'.name', $shop->plan)), 'date' => $shop->expires_at->format('d/m/Y')]) }}</p>
    @else
        <p class="mt-3">{{ __('Échéance :') }} <b>{{ $shop->expires_at?->format('d/m/Y') ?? __('sans limite') }}</b></p>
    @endif

    <div class="mt-4">
        <div class="flex justify-between"><span>{{ __('Clients') }}</span><b class="text-navy">{{ $used }}{{ $max ? ' / '.$max : '' }}</b></div>
        @if ($max)
            <div class="mt-1 h-1.5 rounded bg-soft"><div class="h-1.5 rounded {{ $used >= $max ? 'bg-amber-500' : 'bg-brand' }}" style="width: {{ min(100, round($used / $max * 100)) }}%"></div></div>
            @if ($used >= $max)<p class="mt-1 text-xs font-semibold text-amber-700">{{ __('Limite atteinte : les nouveaux clients ne peuvent plus créer de carte.') }}</p>@endif
        @else
            <p class="text-xs text-muted">{{ __('illimité') }}</p>
        @endif
    </div>

    <ul class="mt-4 grid gap-1.5">
        @foreach ($features as [$label, $ok])
            <li class="flex items-center gap-2 {{ $ok ? '' : 'text-muted' }}"><span class="{{ $ok ? 'text-emerald-600' : 'text-[#b8c0cc]' }}" aria-hidden="true">{{ $ok ? '✓' : '✕' }}</span>{{ __($label) }}<span class="sr-only">{{ $ok ? ' : '.__('inclus') : ' : '.__('non inclus') }}</span></li>
        @endforeach
    </ul>

    @if ($shop->activePlan() !== 'pro')
        <div class="locked mt-4">
            <b>{{ __('Passez à la formule Pro') }}</b>{{ app()->getLocale() === 'ar' ? ':' : ' :' }} {{ __('clients illimités et relances WhatsApp des clients absents.') }}
            @php($wa = config('fidelite.vendor_whatsapp'))
            <a href="{{ $wa ? \App\Support\WhatsApp::link($wa, "Bonjour, je souhaite passer à la formule Pro pour {$shop->name}.") : config('fidelite.vendor_url') }}" target="_blank" rel="noopener" class="mt-1 block font-bold underline">{{ __('Contacter :vendor', ['vendor' => config('fidelite.vendor_name')]) }}</a>
        </div>
    @endif
</section>
