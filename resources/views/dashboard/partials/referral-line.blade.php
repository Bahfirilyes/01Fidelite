{{-- Parrainage d'un client : qui l'a invité, combien d'amis il a fait venir --}}
@if ($c->referrer || $c->friends)
    <span class="block text-xs text-muted">
        @if ($c->referrer)🤝 {{ __('invité par :name', ['name' => $c->referrer->name]) }}@unless ($c->referral_rewarded_at) <span class="text-[#9aa6b6]">{{ __('(pas encore venu)') }}</span>@endunless @endif
        @if ($c->friends){{ $c->referrer ? '· ' : '🤝 ' }}{{ trans_choice(':n ami invité|:n amis invités', $c->friends, ['n' => $c->friends]) }}@endif
    </span>
@endif
