{{-- Parrainage d'un client : qui l'a invité, combien d'amis il a fait venir --}}
@if ($c->referrer || $c->friends)
    <span class="block text-xs text-muted">
        @if ($c->referrer)🤝 invité par {{ $c->referrer->name }}@unless ($c->referral_rewarded_at) <span class="text-[#9aa6b6]">(pas encore venu)</span>@endunless @endif
        @if ($c->friends){{ $c->referrer ? '· ' : '🤝 ' }}{{ $c->friends }} ami{{ $c->friends > 1 ? 's' : '' }} invité{{ $c->friends > 1 ? 's' : '' }}@endif
    </span>
@endif
