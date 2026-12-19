@extends('layouts.app', ['title' => 'Clients'])
@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-extrabold text-navy">Clients</h1>
        <p class="mt-1 text-muted">{{ $counts['all'] }} carte(s){{ $shop->limit('max_customers') ? ' sur '.$shop->limit('max_customers').' possibles' : '' }}</p>
    </div>
    <form method="get" class="flex gap-2">
        <input type="hidden" name="f" value="{{ $filter }}">
        <input class="input w-56" type="search" name="q" value="{{ request('q') }}" placeholder="Nom ou téléphone" aria-label="Rechercher un client">
        <button class="btn btn-line">Rechercher</button>
    </form>
</div>

<nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="Filtres">
    @foreach (['all' => 'Tous', 'ready' => 'Cadeau à remettre', 'relaunch' => 'À relancer'] as $k => $label)
        @if ($k === 'relaunch' && ! $shop->allows('relaunch'))
            <span class="pill border border-line bg-white px-3 py-1.5 text-muted">{{ $label }} <span class="pro ms-1">Pro</span></span>
        @else
            <a href="{{ route('customers.index', ['f' => $k]) }}" class="pill px-3 py-1.5 {{ $filter === $k ? 'bg-navy text-white' : 'border border-line bg-white text-navy' }}">{{ $label }} · {{ $counts[$k] }}</a>
        @endif
    @endforeach
</nav>

@if ($filter === 'relaunch')
    <p class="mt-4 text-sm text-muted">Clients avec un numéro, qui ont un cadeau prêt, sont à un tampon du cadeau ou ne sont pas venus depuis {{ config('fidelite.absent_days') }} jours. « Relancer » ouvre WhatsApp avec un message prêt ; le client disparaît de la liste pendant 7 jours.</p>
@endif

<section class="card mt-4 overflow-hidden">
    @if ($customers->isEmpty())
        <p class="p-6 text-sm text-muted">{{ request('q') ? 'Aucun client trouvé.' : 'Aucun client pour l\'instant. Imprimez votre affiche QR code pour que vos clients créent leur carte.' }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-soft text-muted"><tr>
                    <th class="px-5 py-2 text-start font-semibold">Client</th>
                    <th class="px-3 py-2 text-start font-semibold">Carte</th>
                    <th class="px-3 py-2 text-start font-semibold">Dernier tampon</th>
                    <th class="px-3 py-2 text-start font-semibold">Cadeaux</th>
                    <th class="px-5 py-2 text-end font-semibold">Actions</th>
                </tr></thead>
                <tbody>
                @foreach ($customers as $c)
                    @php($ready = $c->rewardReady())
                    <tr class="border-t border-line align-middle">
                        <td class="px-5 py-3"><b class="text-navy">{{ $c->name }}</b>@if ($c->has_push)<span class="ms-1" title="Notifications activées" aria-label="Notifications activées">🔔</span>@endif<span class="block text-xs text-muted" dir="ltr">{{ $c->phone ? '+'.$c->phone : 'sans numéro' }}</span></td>
                        <td class="px-3 py-3">
                            <div class="flex items-center gap-2">
                                <div class="h-2 w-24 rounded bg-soft"><div class="h-2 rounded {{ $ready ? 'bg-amber-500' : 'bg-brand' }}" style="width: {{ round($c->stamps / $shop->stamps_required * 100) }}%"></div></div>
                                <b class="text-navy">{{ $c->stamps }}/{{ $shop->stamps_required }}</b>
                            </div>
                            @if ($ready)<span class="pill mt-1 bg-amber-100 text-amber-800">Cadeau prêt</span>@endif
                        </td>
                        <td class="px-3 py-3 whitespace-nowrap">{{ $c->last_stamp_at ? $c->last_stamp_at->format('d/m/Y H:i') : '—' }}</td>
                        <td class="px-3 py-3">{{ $c->rewards_redeemed }}</td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($ready)
                                    <form method="post" action="{{ route('customers.redeem', $c) }}" data-confirm="Remettre le cadeau à {{ $c->name }} ? Sa carte repartira à zéro.">@csrf<button class="btn btn-sm">Remettre le cadeau</button></form>
                                @else
                                    <form method="post" action="{{ route('customers.stamp', $c) }}">@csrf<button class="btn btn-sm btn-line">+1 tampon</button></form>
                                @endif
                                @if ($c->has_push && $shop->canPush())
                                    <a class="btn btn-sm btn-line" href="{{ route('notifications.index', ['to' => $c->id]) }}">Notifier</a>
                                @endif
                                @if ($shop->allows('relaunch') && $c->phone)
                                    <form method="post" action="{{ route('customers.relaunch', $c) }}" target="_blank">@csrf<button class="btn btn-sm btn-line">Relancer</button></form>
                                @endif
                                <form method="post" action="{{ route('customers.destroy', $c) }}" data-confirm="Supprimer la carte de {{ $c->name }} et ses tampons ?">@csrf @method('delete')<button class="btn btn-sm btn-danger" aria-label="Supprimer {{ $c->name }}">Supprimer</button></form>
                            </div>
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
