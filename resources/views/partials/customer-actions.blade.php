{{-- Actions sur un client (liste mobile et tableau) --}}
<div class="flex flex-wrap gap-2 {{ $class ?? '' }}">
    @if ($shop->isPoints())
        <form method="post" action="{{ route('customers.stamp', $c) }}" class="flex gap-1">@csrf
            <input name="amount" type="number" min="1" inputmode="numeric" required placeholder="{{ __('Montant DA') }}" aria-label="{{ __('Montant de l\'achat de :name, en DA', ['name' => $c->name]) }}" class="input h-9 w-28 py-1 text-sm">
            <button class="btn btn-sm btn-line">+ {{ __('Achat') }}</button>
        </form>
        @if ($ready)
            <form method="post" action="{{ route('customers.redeem', $c) }}" data-confirm="{{ __('Remettre le cadeau à :name ? :p points seront retirés de sa carte.', ['name' => $c->name, 'p' => $shop->goal()]) }}">@csrf<button class="btn btn-sm">{{ __('Remettre le cadeau') }}</button></form>
        @endif
    @elseif ($ready)
        <form method="post" action="{{ route('customers.redeem', $c) }}" data-confirm="{{ __('Remettre le cadeau à :name ? Sa carte repartira à zéro.', ['name' => $c->name]) }}">@csrf<button class="btn btn-sm">{{ __('Remettre le cadeau') }}</button></form>
    @else
        <form method="post" action="{{ route('customers.stamp', $c) }}">@csrf<button class="btn btn-sm btn-line">{{ __('+1 tampon') }}</button></form>
    @endif
    @if ($c->has_push && $shop->canPush())
        <a class="btn btn-sm btn-line" href="{{ route('notifications.index', ['to' => $c->id]) }}">{{ __('Notifier') }}</a>
    @endif
    @if ($shop->allows('relaunch') && $c->phone)
        <form method="post" action="{{ route('customers.relaunch', $c) }}" target="_blank">@csrf<button class="btn btn-sm btn-line">{{ __('Relancer') }}</button></form>
    @endif
    <form method="post" action="{{ route('customers.destroy', $c) }}" data-confirm="{{ __('Supprimer la carte de :name et ses tampons ?', ['name' => $c->name]) }}">@csrf @method('delete')<button class="btn btn-sm btn-danger" aria-label="{{ __('Supprimer') }} {{ $c->name }}">{{ __('Supprimer') }}</button></form>
</div>
