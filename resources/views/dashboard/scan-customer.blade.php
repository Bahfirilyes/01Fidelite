@extends('layouts.app', ['title' => $customer->name])
@section('content')
@php($ready = $customer->rewardReady())
<div class="mx-auto max-w-md">
    <a href="{{ route('scan.index') }}" class="text-sm font-semibold text-brand">← Scanner une autre carte</a>
    <section class="card mt-4 p-6 text-center">
        <p class="text-sm text-muted">Carte de</p>
        <h1 class="text-3xl font-extrabold text-navy">{{ $customer->name }}</h1>
        @if ($shop->isPoints())
            <p class="mt-4 text-5xl font-extrabold {{ $ready ? 'text-amber-600' : 'text-brand' }}" dir="ltr">{{ number_format($customer->points, 0, ',', ' ') }}<span class="text-2xl text-muted"> / {{ number_format($shop->goal(), 0, ',', ' ') }} pts</span></p>
            <div class="mx-auto mt-3 h-3 max-w-xs overflow-hidden rounded-full bg-soft" aria-hidden="true"><div class="h-3 rounded-full {{ $ready ? 'bg-amber-500' : 'bg-brand' }}" style="width: {{ min(100, round($customer->points / $shop->goal() * 100)) }}%"></div></div>
            <p class="mt-2 text-sm text-muted">{{ $ready ? 'Seuil atteint' : 'Encore '.number_format($customer->amountLeft(), 0, ',', ' ').' DA d\'achats avant le cadeau' }} · {{ number_format($shop->point_step, 0, ',', ' ') }} DA = {{ $shop->point_value }} pt</p>
            <p class="mt-2 text-sm text-muted">Dernier achat : {{ $customer->last_stamp_at?->format('d/m/Y à H:i') ?? 'aucun' }} · {{ number_format($customer->total_spent, 0, ',', ' ') }} DA d'achats · {{ $customer->rewards_redeemed }} cadeau(x) reçu(s)</p>
        @else
            <p class="mt-4 text-5xl font-extrabold {{ $ready ? 'text-amber-600' : 'text-brand' }}">{{ $customer->stamps }}<span class="text-2xl text-muted"> / {{ $shop->stamps_required }}</span></p>
            <div class="mx-auto mt-3 flex max-w-xs flex-wrap justify-center gap-1.5" aria-hidden="true">
                @for ($i = 1; $i <= $shop->stamps_required; $i++)<span class="size-5 rounded-full {{ $i <= $customer->stamps ? 'bg-brand' : 'border-2 border-dashed border-line' }}"></span>@endfor
            </div>
            <p class="mt-4 text-sm text-muted">Dernier tampon : {{ $customer->last_stamp_at?->format('d/m/Y à H:i') ?? 'aucun' }} · {{ $customer->rewards_redeemed }} cadeau(x) reçu(s)</p>
        @endif

        @if ($ready)
            <div class="mt-5 rounded-xl bg-amber-50 px-4 py-3 text-amber-900"><b>Cadeau prêt :</b> {{ $shop->tr('reward', $shop->activeDefaultLocale()) }}</div>
            <form method="post" action="{{ route('scan.redeem', $customer->token) }}" class="mt-4">@csrf<button class="btn w-full min-h-14 text-base">Remettre le cadeau</button></form>
        @endif
        @if ($shop->isPoints() || ! $ready)
            <form method="post" action="{{ route('scan.stamp', $customer->token) }}" class="mt-5 grid gap-3">
                @csrf
                @if ($shop->isPoints())
                    <label class="text-start"><span class="label">Montant de l'achat (DA)</span>
                        <input class="input text-center text-2xl font-extrabold" name="amount" type="number" min="1" inputmode="numeric" required autofocus></label>
                @endif
                @if ($nextAt)
                    <p class="rounded-xl bg-soft px-4 py-3 text-sm">Déjà enregistré à {{ $customer->last_stamp_at->format('H:i') }}.</p>
                    <label class="flex items-center justify-center gap-2 text-sm"><input type="checkbox" name="force" value="1" class="check"> Ajouter quand même (nouvelle visite)</label>
                @endif
                <button class="btn {{ $ready ? 'btn-line' : '' }} w-full min-h-14 text-base">{{ $shop->isPoints() ? 'Enregistrer l\'achat' : '+1 tampon' }}</button>
            </form>
        @endif
    </section>
</div>
@endsection
