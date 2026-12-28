@extends('layouts.app', ['title' => 'Tableau de bord'])
@section('content')
@php($max = max(1, $chart->max('count')))
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-extrabold text-navy">{{ $shop->name }}</h1>
        <p class="mt-1 text-muted">{{ __('Carte :') }} {{ $shop->isPoints() ? __(':p points (:a DA d\'achats)', ['p' => number_format($shop->goal(), 0, ',', ' '), 'a' => number_format($shop->goalAmount(), 0, ',', ' ')]) : __(':n tampons', ['n' => $shop->stamps_required]) }} = {{ $shop->tr('reward', app()->getLocale()) }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a class="btn btn-line" href="{{ route('poster.index') }}">{{ __('Affiche QR code') }}</a>
        <a class="btn" href="{{ route('scan.index') }}">{{ __('Scanner une carte') }}</a>
    </div>
</div>

@if ($stats['customers'] === 0)
    <div class="card mt-8 p-6 sm:p-8">
        <h2 class="text-xl font-extrabold text-navy">{{ __('Lancez votre carte de fidélité en trois étapes') }}</h2>
        <ol class="mt-5 grid gap-4 sm:grid-cols-3">
            @foreach ([
                [filled($shop->reward), 'Choisissez le cadeau', 'Nombre de tampons, cadeau, méthode de tampon.', route('card.edit')],
                [false, 'Imprimez l\'affiche', 'Posez le QR code sur votre comptoir.', route('poster.index')],
                [false, 'Premier client', 'Il scanne, crée sa carte, vous tamponnez.', $shop->publicUrl()],
            ] as $i => [$done, $t, $d, $url])
                <li><a href="{{ $url }}" class="block h-full rounded-xl border border-line p-4 hover:border-brand" @if($i === 2) target="_blank" rel="noopener" @endif>
                    <b class="text-navy">{{ $i + 1 }}. {{ __($t) }}</b><span class="mt-1 block text-sm text-muted">{{ __($d) }}</span>
                </a></li>
            @endforeach
        </ol>
    </div>
@endif

{{-- Code commerçant : toujours visible, à taper sur le téléphone du client --}}
<div class="card mt-8 flex flex-wrap items-center justify-between gap-4 p-5">
    <div>
        <p class="text-sm font-bold text-navy">{{ __('Votre code commerçant') }}</p>
        <p class="text-xs text-muted">{{ __('À taper sur le téléphone du client pour donner un tampon ou remettre le cadeau. Ne le donnez qu\'à votre équipe.') }}</p>
    </div>
    <div class="flex items-center gap-3">
        <b class="rounded-xl bg-soft px-4 py-2 text-3xl font-extrabold tracking-[.35em] text-navy" dir="ltr">{{ $shop->stamp_code }}</b>
        <a class="text-sm font-semibold text-brand hover:underline" href="{{ route('card.edit') }}">{{ __('Changer le code') }}</a>
    </div>
</div>

<div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
    @foreach (array_filter([
        ['Tampons aujourd\'hui', $stats['stamps_today'], null],
        ['Clients', $stats['customers'], $stats['new_30'] ? __('+:n en 30 jours', ['n' => $stats['new_30']]).($stats['referrals_30'] ? __(', dont :n parrainé(s)', ['n' => $stats['referrals_30']]) : '') : null],
        $fullStats ? ['Clients actifs (30 j)', $stats['active_30'], null] : null,
        $fullStats ? ['Cadeaux remis (30 j)', $stats['rewards_30'], null] : ['Cadeaux à remettre', $stats['ready'], null],
    ]) as [$l, $v, $sub])
        <div class="card p-4 sm:p-5"><p class="text-xs text-muted sm:text-sm">{{ __($l) }}</p><p class="mt-1 text-2xl font-extrabold sm:text-3xl text-navy">{{ $v }}</p>@if($sub)<p class="text-xs font-semibold text-emerald-700">{{ $sub }}</p>@endif</div>
    @endforeach
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    @if ($fullStats)
        <section class="card p-6 lg:col-span-2">
            <h2 class="font-extrabold text-navy">{{ __('Tampons par jour') }}</h2>
            <p class="text-sm text-muted">{{ __(':n tampons sur 30 jours', ['n' => $stats['stamps_30']]) }}</p>
            <div class="mt-6 flex h-48 items-end gap-1.5 sm:gap-2" role="img" aria-label="{{ __('Tampons par jour sur 14 jours') }}">
                @foreach ($chart as $d)
                    <div class="flex h-full flex-1 flex-col justify-end">
                        <span class="mb-1 text-center text-[11px] font-bold text-navy {{ $d['count'] ? '' : 'invisible' }}">{{ $d['count'] }}</span>
                        <div class="rounded-t {{ $loop->last ? 'bg-brand' : 'bg-[#cfe4f6]' }}" style="height: {{ max(2, round($d['count'] / $max * 100)) }}%"></div>
                        <span class="mt-2 text-center text-[11px] text-muted">{{ $d['date']->format('d') }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @else
        <section class="card p-6 lg:col-span-2">
            <span class="pro">{{ __('Formule Essentiel ou Pro') }}</span>
            <h2 class="mt-3 text-xl font-extrabold text-navy">{{ __('Suivez la fidélité de vos clients') }}</h2>
            <p class="mt-2 text-muted">{{ __('Tampons par jour, clients actifs, cadeaux remis, et avec Pro la liste des clients à relancer sur WhatsApp.') }}</p>
            <a class="btn mt-4" href="{{ route('settings.edit') }}#plan">{{ __('Voir mon abonnement') }}</a>
        </section>
    @endif
    <section class="card p-6">
        <h2 class="font-extrabold text-navy">{{ __('Dernière activité') }}</h2>
        <ul class="mt-3 grid gap-3 text-sm">
            @forelse ($recent as $e)
                <li class="flex items-center justify-between gap-3">
                    <span class="truncate"><b class="text-navy">{{ $e->customer?->name ?? '—' }}</b> · {{ $e->type === 'reward' ? '🎁 '.__('cadeau remis') : ($e->method === 'referral' ? '🤝 '.__('tampon de parrainage') : __('tampon')) }}</span>
                    <span class="whitespace-nowrap text-muted">{{ $e->created_at->isToday() ? $e->created_at->format('H:i') : $e->created_at->format('d/m') }}</span>
                </li>
            @empty
                <li class="text-muted">{{ __('Aucune activité pour l\'instant.') }}</li>
            @endforelse
        </ul>
        @if ($stats['ready'])
            <a class="mt-4 block rounded-xl bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900" href="{{ route('customers.index', ['f' => 'ready']) }}">{{ __(':n client(s) ont un cadeau à recevoir', ['n' => $stats['ready']]) }} {{ app()->getLocale() === 'ar' ? '←' : '→' }}</a>
        @endif
    </section>
</div>
@endsection
