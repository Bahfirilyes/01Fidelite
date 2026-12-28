@extends('layouts.app', ['title' => 'Clients'])
@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-extrabold text-navy">{{ __('Clients') }}</h1>
        <p class="mt-1 text-muted">{{ __(':n carte(s)', ['n' => $counts['all']]) }}{{ $shop->limit('max_customers') ? ' '.__('sur :max possibles', ['max' => $shop->limit('max_customers')]) : '' }}</p>
    </div>
    <form method="get" class="flex w-full gap-2 sm:w-auto">
        <input type="hidden" name="f" value="{{ $filter }}">
        <input class="input min-w-0 flex-1 sm:w-56 sm:flex-none" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Nom ou téléphone') }}" aria-label="{{ __('Rechercher un client') }}">
        <button class="btn btn-line">{{ __('Rechercher') }}</button>
    </form>
</div>

<nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('Filtres') }}">
    @foreach (['all' => 'Tous', 'ready' => 'Cadeau à remettre', 'relaunch' => 'À relancer'] as $k => $label)
        @if ($k === 'relaunch' && ! $shop->allows('relaunch'))
            <span class="pill border border-line bg-white px-3 py-1.5 text-muted">{{ __($label) }} <span class="pro ms-1">Pro</span></span>
        @else
            <a href="{{ route('customers.index', ['f' => $k]) }}" class="pill px-3 py-1.5 {{ $filter === $k ? 'bg-navy text-white' : 'border border-line bg-white text-navy' }}">{{ __($label) }} · {{ $counts[$k] }}</a>
        @endif
    @endforeach
</nav>

@if ($filter === 'relaunch')
    <p class="mt-4 text-sm text-muted">{{ __('Clients avec un numéro, qui ont un cadeau prêt, sont à un tampon du cadeau ou ne sont pas venus depuis :n jours. « Relancer » ouvre WhatsApp avec un message prêt ; le client disparaît de la liste pendant 7 jours.', ['n' => config('fidelite.absent_days')]) }}</p>
@endif

<section class="card mt-4 overflow-hidden">
    @if ($customers->isEmpty())
        <p class="p-6 text-sm text-muted">{{ request('q') ? __('Aucun client trouvé.') : __('Aucun client pour l\'instant. Imprimez votre affiche QR code pour que vos clients créent leur carte.') }}</p>
    @else
        {{-- Téléphone : une fiche par client --}}
        <ul class="divide-y divide-line md:hidden">
            @foreach ($customers as $c)
                @php($ready = $c->rewardReady())
                <li class="grid gap-3 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <b class="block truncate text-navy">{{ $c->name }}@if ($c->has_push)<span class="ms-1" title="{{ __('Notifications activées') }}" aria-label="{{ __('Notifications activées') }}">🔔</span>@endif @if ($c->wallet_google_at || $c->wallet_apple_at)<span class="ms-1" title="{{ __('Carte dans Apple / Google Wallet') }}" aria-label="{{ __('Carte dans Apple / Google Wallet') }}">💳</span>@endif</b>
                            <span class="block text-xs text-muted" dir="ltr">{{ $c->phone ? '+'.$c->phone : __('sans numéro') }}</span>
                            @include('dashboard.partials.referral-line', ['c' => $c])
                        </div>
                        @if ($ready)
                            <span class="pill shrink-0 bg-amber-100 text-amber-800">{{ __('Cadeau prêt') }}</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="h-2 flex-1 rounded bg-soft"><div class="h-2 rounded {{ $ready ? 'bg-amber-500' : 'bg-brand' }}" style="width: {{ min(100, round($c->balance() / $shop->goal() * 100)) }}%"></div></div>
                        <b class="text-sm text-navy">{{ $c->balance() }}/{{ $shop->goal() }}{{ $shop->isPoints() ? ' '.__('pts') : '' }}</b>
                    </div>
                    <p class="text-xs text-muted">{{ __($shop->isPoints() ? 'Dernier achat :' : 'Dernier tampon :') }} {{ $c->last_stamp_at ? $c->last_stamp_at->format("d/m/Y\u{00A0}H:i") : '—' }} · {{ __('Cadeaux reçus :') }} {{ $c->rewards_redeemed }}{{ $shop->isPoints() ? ' · '.__('Achats :').' '.number_format($c->total_spent, 0, ',', "\u{00A0}").' '.__('DA') : '' }}</p>
                    @include('partials.customer-actions', ['c' => $c, 'ready' => $ready])
                </li>
            @endforeach
        </ul>

        {{-- Écran large : tableau --}}
        <div class="overflow-x-auto max-md:hidden">
            <table class="w-full text-sm">
                <thead class="bg-soft text-muted"><tr>
                    <th class="px-5 py-2 text-start font-semibold">{{ __('Client') }}</th>
                    <th class="px-3 py-2 text-start font-semibold">{{ __('Carte') }}</th>
                    <th class="px-3 py-2 text-start font-semibold">{{ __($shop->isPoints() ? 'Dernier achat' : 'Dernier tampon') }}</th>
                    <th class="px-3 py-2 text-start font-semibold">{{ __('Cadeaux') }}</th>
                    <th class="px-5 py-2 text-end font-semibold">{{ __('Actions') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($customers as $c)
                    @php($ready = $c->rewardReady())
                    <tr class="border-t border-line align-middle">
                        <td class="px-5 py-3"><b class="text-navy">{{ $c->name }}</b>@if ($c->has_push)<span class="ms-1" title="{{ __('Notifications activées') }}" aria-label="{{ __('Notifications activées') }}">🔔</span>@endif @if ($c->wallet_google_at || $c->wallet_apple_at)<span class="ms-1" title="{{ __('Carte dans Apple / Google Wallet') }}" aria-label="{{ __('Carte dans Apple / Google Wallet') }}">💳</span>@endif<span class="block text-xs text-muted" dir="ltr">{{ $c->phone ? '+'.$c->phone : __('sans numéro') }}</span>@include('dashboard.partials.referral-line', ['c' => $c])</td>
                        <td class="px-3 py-3">
                            <div class="flex items-center gap-2">
                                <div class="h-2 w-24 rounded bg-soft"><div class="h-2 rounded {{ $ready ? 'bg-amber-500' : 'bg-brand' }}" style="width: {{ min(100, round($c->balance() / $shop->goal() * 100)) }}%"></div></div>
                                <b class="text-navy">{{ $c->balance() }}/{{ $shop->goal() }}{{ $shop->isPoints() ? ' '.__('pts') : '' }}</b>
                            </div>
                            @if ($ready)<span class="pill mt-1 bg-amber-100 text-amber-800">{{ __('Cadeau prêt') }}</span>@endif
                        </td>
                        <td class="px-3 py-3 whitespace-nowrap">{{ $c->last_stamp_at ? $c->last_stamp_at->format("d/m/Y\u{00A0}H:i") : '—' }}</td>
                        <td class="px-3 py-3">{{ $c->rewards_redeemed }}@if ($shop->isPoints())<span class="block text-xs text-muted whitespace-nowrap">{{ __(':a DA d\'achats', ['a' => number_format($c->total_spent, 0, ',', "\u{00A0}")]) }}</span>@endif</td>
                        <td class="px-5 py-3">
                            @include('partials.customer-actions', ['c' => $c, 'ready' => $ready, 'class' => 'justify-end'])
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
<div class="mt-4">{{ $customers->links() }}</div>
@endsection
