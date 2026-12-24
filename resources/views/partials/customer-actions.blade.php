{{-- Actions sur un client (liste mobile et tableau) --}}
<div class="flex flex-wrap gap-2 {{ $class ?? '' }}">
    @if ($shop->isPoints())
        <form method="post" action="{{ route('customers.stamp', $c) }}" class="flex gap-1">@csrf
            <input name="amount" type="number" min="1" inputmode="numeric" required placeholder="Montant DA" aria-label="Montant de l'achat de {{ $c->name }}, en DA" class="input h-9 w-28 py-1 text-sm">
            <button class="btn btn-sm btn-line">+ Achat</button>
        </form>
        @if ($ready)
            <form method="post" action="{{ route('customers.redeem', $c) }}" data-confirm="Remettre le cadeau à {{ $c->name }} ? {{ $shop->goal() }} points seront retirés de sa carte.">@csrf<button class="btn btn-sm">Remettre le cadeau</button></form>
        @endif
    @elseif ($ready)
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
