@extends('card.layout')
@push('head')
    <link rel="manifest" href="{{ route('card.manifest', [$shop->slug, $customer->token]) }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $shop->name }}">
@endpush
@section('content')
    @php
        $points = $shop->isPoints();
        $required = $shop->goal();
        $ready = $customer->rewardReady();
        $reward = $shop->tr('reward', app()->getLocale(), $shop->activeDefaultLocale());
        $icon = $shop->stampIcon();
    @endphp

    @if ($points)
    <section class="loyalty points {{ $ready ? 'is-ready' : '' }} {{ session('celebrate') ? 'celebrate-'.session('celebrate') : '' }}">
        <div class="loyalty-head">
            <span>{{ __('card.hello', ['name' => $customer->name]) }}</span>
            <b dir="ltr">{{ __('card.points_count', ['n' => number_format($customer->points, 0, ',', "\u{00A0}"), 'total' => number_format($required, 0, ',', "\u{00A0}")]) }}</b>
        </div>
        <div class="points-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $required }}" aria-valuenow="{{ min($customer->points, $required) }}">
            <i style="width: {{ min(100, round($customer->points / $required * 100, 1)) }}%"></i>
        </div>
        <p class="points-rule">{{ __('card.points_rule', ['step' => number_format($shop->point_step, 0, ',', "\u{00A0}"), 'p' => $shop->point_value]) }}</p>
        <div class="reward">
            <small>{{ __('card.reward_at', ['total' => number_format($required, 0, ',', "\u{00A0}")]) }}</small>
            <b>{{ $reward }}</b>
        </div>
    </section>
    @else
    <section class="loyalty {{ $ready ? 'is-ready' : '' }} {{ session('celebrate') ? 'celebrate-'.session('celebrate') : '' }}">
        <div class="loyalty-head">
            <span>{{ __('card.hello', ['name' => $customer->name]) }}</span>
            <b>{{ __('card.stamps_count', ['n' => $customer->stamps, 'total' => $required]) }}</b>
        </div>
        <ol class="stamps" style="--cols: {{ $required <= 6 ? $required : ($required % 4 === 0 && $required < 10 ? 4 : 5) }}">
            @for ($i = 1; $i <= $required; $i++)
                <li class="stamp icon-{{ $icon }} {{ $i <= $customer->stamps ? 'on' : '' }} {{ $i === $required ? 'gift' : '' }} {{ session('celebrate') && $i === $customer->stamps ? 'new' : '' }}">
                    @if ($i === $required)
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z"/></svg>
                    @elseif ($i <= $customer->stamps)
                        @include('partials.stamp-icon', ['icon' => $icon])
                    @else
                        <span>{{ $i }}</span>
                    @endif
                    <span class="sr">{{ $i <= $customer->stamps ? '✓' : '' }}</span>
                </li>
            @endfor
        </ol>
        <div class="reward">
            <small>{{ __('card.your_reward') }}</small>
            <b>{{ $reward }}</b>
        </div>
    </section>
    @endif

    @if ($ready)
        <div class="ready">
            <b>{{ __('card.reward_ready_title') }}</b>
            <span>{{ __('card.reward_ready_text') }}</span>
        </div>
    @else
        <p class="center left">{{ $points ? __('card.amount_left', ['da' => number_format($customer->amountLeft(), 0, ',', "\u{00A0}")]) : trans_choice('card.stamps_left', $customer->stampsLeft(), ['n' => $customer->stampsLeft()]) }}</p>
    @endif

    @if ($shop->salonLinked())
        @include('card.salon-block')
    @endif

    @if ($shop->acceptsCode() && $points)
        {{-- Carte à points : le commerçant tape le montant de l'achat puis son code --}}
        @if ($nextAt)
            <p class="flash info">{{ __('card.next_purchase', ['time' => $nextAt->format('H:i')]) }}</p>
        @else
            <button type="button" class="btn big" data-open="#code-dialog" @disabled($lockedFor > 0)>{{ __('card.purchase_btn') }}</button>
        @endif
        @if ($ready)
            <button type="button" class="btn big gold" data-open="#redeem-dialog" @disabled($lockedFor > 0)>{{ __('card.get_reward') }}</button>
        @endif
        <p class="hint center">{{ __('card.purchase_hint') }}</p>

        <dialog id="code-dialog" class="dialog">
            <form method="post" action="{{ route('card.stamp', [$shop->slug, $customer->token]) }}">
                @csrf
                <label for="amount">{{ __('card.amount_label') }}</label>
                <input id="amount" name="amount" class="amount" type="number" min="1" max="10000000" step="1" inputmode="numeric" autocomplete="off" required dir="ltr" data-first>
                <label for="code">{{ __('card.code_label') }}</label>
                <input id="code" name="code" class="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" required dir="ltr" data-autosubmit>
                <div class="pad" dir="ltr">
                    @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, '', 0, '⌫'] as $k)
                        @if ($k === '')<span></span>@else<button type="button" data-key="{{ $k }}">{{ $k }}</button>@endif
                    @endforeach
                </div>
                <div class="row">
                    <button type="button" class="btn ghost" data-close>{{ __('card.cancel') }}</button>
                    <button class="btn">{{ __('card.validate') }}</button>
                </div>
            </form>
        </dialog>
        @if ($ready)
            <dialog id="redeem-dialog" class="dialog">
                <form method="post" action="{{ route('card.redeem', [$shop->slug, $customer->token]) }}">
                    @csrf
                    <p class="dialog-title">{{ __('card.get_reward') }} : {{ $reward }}</p>
                <label for="code-r">{{ __('card.code_label') }}</label>
                <input id="code-r" name="code" class="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" required dir="ltr" data-autosubmit>
                <div class="pad" dir="ltr">
                    @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, '', 0, '⌫'] as $k)
                        @if ($k === '')<span></span>@else<button type="button" data-key="{{ $k }}">{{ $k }}</button>@endif
                    @endforeach
                </div>
                <div class="row">
                    <button type="button" class="btn ghost" data-close>{{ __('card.cancel') }}</button>
                    <button class="btn">{{ __('card.validate') }}</button>
                </div>
                </form>
            </dialog>
        @endif
    @elseif ($shop->acceptsCode())
        @if (! $ready && $nextAt)
            <p class="flash info">{{ __('card.next_stamp', ['time' => $nextAt->format('H:i')]) }}</p>
        @else
            <button type="button" class="btn big" data-open="#code-dialog" @disabled($lockedFor > 0)>{{ $ready ? __('card.get_reward') : __('card.stamp_btn') }}</button>
            <p class="hint center">{{ __('card.stamp_hint') }}</p>
        @endif

        <dialog id="code-dialog" class="dialog">
            <form method="post" action="{{ $ready ? route('card.redeem', [$shop->slug, $customer->token]) : route('card.stamp', [$shop->slug, $customer->token]) }}">
                @csrf
                <label for="code">{{ __('card.code_label') }}</label>
                <input id="code" name="code" class="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" required dir="ltr" data-autosubmit>
                <div class="pad" dir="ltr">
                    @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, '', 0, '⌫'] as $k)
                        @if ($k === '')<span></span>@else<button type="button" data-key="{{ $k }}">{{ $k }}</button>@endif
                    @endforeach
                </div>
                <div class="row">
                    <button type="button" class="btn ghost" data-close>{{ __('card.cancel') }}</button>
                    <button class="btn">{{ __('card.validate') }}</button>
                </div>
            </form>
        </dialog>
    @endif

    @if ($shop->acceptsScan())
        <section class="scan">
            <h2>{{ $shop->acceptsCode() ? __('card.scan_title') : ($ready ? __('card.get_reward') : ($points ? __('card.purchase_btn') : __('card.stamp_btn'))) }}</h2>
            <div class="qr">{!! \App\Services\QrCode::svg($customer->scanUrl(), 220, 1) !!}</div>
            <p class="hint">{{ __('card.scan_hint') }}</p>
            @if (! $shop->acceptsCode() && ($points || ! $ready) && $nextAt)<p class="hint">{{ __('card.next_stamp', ['time' => $nextAt->format('H:i')]) }}</p>@endif
        </section>
    @endif

    @php($ios = (bool) preg_match('/iPhone|iPad|iPod/i', (string) request()->userAgent()))
    {{-- Android : la carte s'ouvre souvent hors de Chrome (appareil photo Samsung ou Xiaomi, Google Lens, Facebook…) ;
         seul Chrome propose l'installation directe : on propose alors de rouvrir la carte dans Chrome --}}
    @php($installBrowser = \App\Support\InstallBrowser::detect((string) request()->userAgent()))
    {{-- Installer la carte sur l'écran d'accueil : bouton direct quand le navigateur le propose,
         sinon les gestes adaptés au navigateur du client (Chrome, Samsung, autres, Facebook/Instagram, iPhone) --}}
    @php($ib = $installBrowser)
    @php($cardLink = $customer->cardUrl())
    <section class="install" data-install data-sw="{{ asset('sw.js') }}" data-scope="{{ $cardLink }}" data-log="{{ route('card.install.log', [$shop->slug, $customer->token]) }}" data-csrf="{{ csrf_token() }}" data-browser="{{ $ib }}">
        <div class="install-head">
            <img src="{{ $shop->appIconUrl(192) }}" alt="" width="48" height="48">
            <div><b>{{ __('card.install_title') }}</b><p>{{ __('card.install_text', ['shop' => $shop->name]) }}</p></div>
        </div>

        @if (in_array($ib, ['chrome', 'desktop'], true))
            <button type="button" class="btn install-btn" data-install-btn>{{ __('card.install_btn') }}</button>
            <p class="install-wait hint" data-install-wait hidden>{{ __('card.install_wait') }}</p>
            <div data-install-android hidden>
                <ol class="install-steps">
                    <li><span>1</span>{{ __('card.install_chrome_1') }} <b class="install-key">⋮</b></li>
                    <li><span>2</span>{{ __('card.install_chrome_2') }}</li>
                    <li><span>3</span>{{ __('card.install_chrome_3') }}</li>
                </ol>
                @if ($ib === 'chrome')
                    <p class="hint">{{ __('card.install_chrome_tab') }}</p>
                    <a class="btn ghost install-btn" href="{{ \App\Support\InstallBrowser::chromeIntent($cardLink) }}" data-install-open-chrome>{{ __('card.install_open_chrome') }}</a>
                @endif
            </div>
        @elseif (in_array($ib, ['samsung', 'other', 'inapp'], true))
            <div class="install-chrome" data-install-chrome>
                <p>{{ __($ib === 'inapp' ? 'card.install_inapp' : 'card.install_other') }}</p>
                <a class="btn install-btn" href="{{ \App\Support\InstallBrowser::chromeIntent($cardLink) }}" data-install-open-chrome>{{ __('card.install_open_chrome') }}</a>
                @if ($ib === 'samsung')
                    <p class="hint">{{ __('card.install_samsung') }}</p>
                @elseif ($ib === 'other')
                    <p class="hint">{{ __('card.install_other_menu') }}</p>
                @endif
            </div>
        @elseif ($ib === 'ios' || $ib === 'ios-other')
            <ol class="install-steps install-ios" data-install-ios>
                <li><span>1</span>{{ __($ib === 'ios' ? 'card.install_ios_1' : 'card.install_ios_other_1') }} <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M8 7l4-4 4 4M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg></li>
                <li><span>2</span>{{ __('card.install_ios_2') }} <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8v8M8 12h8"/></svg></li>
                <li><span>3</span>{{ __('card.install_ios_3') }}</li>
            </ol>
            @if ($ib === 'ios')<p class="hint">{{ __('card.install_ios_more') }}</p>@endif
        @else
            {{-- iPhone dans Facebook / Instagram / Google, ou ancien iOS hors de Safari --}}
            <div class="install-chrome" data-install-safari>
                <p>{{ __($ib === 'ios-inapp' ? 'card.install_ios_inapp' : 'card.install_ios_old') }}</p>
                <a class="btn install-btn" href="{{ \App\Support\InstallBrowser::safariLink($cardLink) }}" data-install-open-safari>{{ __('card.install_open_safari') }}</a>
                <button type="button" class="btn ghost install-btn" data-copy="{{ $cardLink }}" data-copied="{{ __('card.install_copied') }}">{{ __('card.install_copy') }}</button>
            </div>
        @endif
        <p class="install-pending hint" data-install-pending hidden>{{ __('card.install_pending') }}</p>
        <p class="install-done" data-install-done hidden>✓ {{ __('card.install_done') }}</p>
    </section>

    @if ($shop->referralOn())
        @php($refUrl = $customer->referralUrl())
        @php($refText = __('card.referral_share', ['shop' => $shop->name, 'url' => $refUrl]))
        @php($refDone = $customer->referrals()->whereNotNull('referral_rewarded_at')->count())
        <section class="referral" data-referral data-text="{{ $refText }}" data-url="{{ $refUrl }}" data-title="{{ $shop->name }}">
            <div class="referral-head">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M22 11h-6"/></svg>
                <div><b>{{ $points ? __('card.referral_title_points', ['p' => $shop->bonus_points]) : __('card.referral_title') }}</b><p>{{ $points ? __('card.referral_text_points', ['p' => $shop->bonus_points]) : __('card.referral_text') }}</p></div>
            </div>
            <div class="referral-btns">
                <a class="btn wa" href="https://wa.me/?text={{ rawurlencode($refText) }}" target="_blank" rel="noopener">{{ __('card.referral_whatsapp') }}</a>
                <button type="button" class="btn ghost" data-referral-share>{{ __('card.referral_share_btn') }}</button>
            </div>
            <p class="referral-copied" data-referral-copied hidden>✓ {{ __('card.referral_copied') }}</p>
            @if ($refDone)<p class="referral-count">{{ trans_choice('card.referral_count', $refDone, ['n' => $refDone]) }}</p>@endif
        </section>
    @endif

    {{-- Google Wallet n'existe pas sur iPhone : sans Apple Wallet configuré, pas de section sur iPhone --}}
    @php($wallets = array_values(array_filter($ios ? ['apple'] : ['google', 'apple'], fn ($w) => $w === 'apple' ? \App\Services\Wallet\Wallet::apple($shop) : \App\Services\Wallet\Wallet::google($shop))))
    @if ($wallets)
        <section class="wallet">
            <b>{{ __('card.wallet_title') }}</b>
            <p>{{ __('card.wallet_text', ['shop' => $shop->name]) }}</p>
            <div class="wallet-btns">
                @foreach ($wallets as $w)
                    @if ($w === 'apple' && \App\Services\Wallet\Wallet::apple($shop))
                        <a class="wallet-btn" href="{{ route('card.wallet.apple', [$shop->slug, $customer->token]) }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#fff" d="M16.4 12.6c0-2.5 2-3.7 2.1-3.8-1.2-1.7-3-1.9-3.6-1.9-1.5-.2-3 .9-3.8.9s-2-.9-3.3-.9C6.1 7 4.5 8 3.6 9.5c-1.8 3.2-.5 7.9 1.3 10.4.9 1.3 1.9 2.7 3.2 2.6 1.3-.1 1.8-.8 3.3-.8s2 .8 3.3.8c1.4 0 2.3-1.3 3.1-2.5 1-1.4 1.4-2.8 1.4-2.9-.1 0-2.8-1.1-2.8-4.5zM14 5.2c.7-.8 1.2-2 1-3.2-1 .1-2.2.7-3 1.5-.6.7-1.2 1.9-1 3.1 1.1.1 2.3-.6 3-1.4z"/></svg>
                            {{ __('card.wallet_apple') }}
                        </a>
                    @elseif ($w === 'google' && \App\Services\Wallet\Wallet::google($shop))
                        <a class="wallet-btn" href="{{ route('card.wallet.google', [$shop->slug, $customer->token]) }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="15" rx="3" fill="#4285f4"/><rect x="2" y="8" width="20" height="4" fill="#34a853"/><rect x="2" y="12" width="20" height="4" fill="#fbbc04"/><rect x="2" y="16" width="20" height="4" rx="2" fill="#ea4335"/></svg>
                            {{ __('card.wallet_google') }}
                        </a>
                    @endif
                @endforeach
            </div>
        </section>
    @endif


    @if ($links = $shop->links())
        <section class="links">
            @isset($links['google'])<a class="btn ghost" href="{{ $links['google'] }}" target="_blank" rel="noopener">★ {{ __('card.review') }}</a>@endisset
            @php($social = array_intersect_key($links, array_flip(['instagram', 'facebook', 'tiktok', 'website'])))
            @if ($social)
                <p class="muted">{{ __('card.follow') }}</p>
                <div class="social">
                    @foreach ($social as $k => $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener">{{ $k === 'website' ? __('card.website') : ucfirst($k) }}</a>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($shop->canPush())
        <section class="push" data-push hidden
                 data-key="{{ config('fidelite.push.public_key') }}" data-sw="{{ asset('sw.js') }}" data-scope="{{ $customer->cardUrl() }}"
                 data-url="{{ route('card.push', [$shop->slug, $customer->token]) }}" data-log="{{ route('card.push.log', [$shop->slug, $customer->token]) }}" data-csrf="{{ csrf_token() }}"
                 data-welcome="{{ __('card.push_welcome', ['shop' => $shop->name]) }}" data-title="{{ $shop->name }}">
            <div class="push-state" data-state="off">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                <div><b>{{ __('card.push_title') }} <em class="push-req">{{ __('card.push_required') }}</em></b><span>{{ __('card.push_text') }}</span></div>
                <button type="button" class="btn ghost" data-push-on>{{ __('card.push_enable') }}</button>
            </div>
            <p class="push-state push-ok" data-state="on" hidden>🔔 {{ __('card.push_on') }} · <button type="button" class="linkish" data-push-off>{{ __('card.push_disable') }}</button></p>
            <p class="push-state hint" data-state="ios" hidden>{{ __('card.push_ios') }}</p>
            <div class="push-state hint" data-state="denied" hidden>{{ __('card.push_denied') }} <button type="button" class="linkish" data-push-retry>{{ __('card.push_retry') }}</button></div>
            <div class="push-state hint" data-state="denied-app" hidden>{{ __('card.push_denied_app', ['shop' => $shop->name]) }} <button type="button" class="linkish" data-push-retry>{{ __('card.push_retry') }}</button></div>
            <p class="push-state hint" data-state="inapp" hidden>{{ __('card.push_inapp') }}</p>
            <p class="push-state hint push-warn" data-state="dismissed" hidden>{{ __('card.push_dismissed') }}</p>
            <p class="push-state hint push-warn" data-state="error" hidden>{{ __('card.push_error') }}</p>
        </section>
    @endif


    <footer class="meta">
        <span>{{ __('card.member_since', ['date' => $customer->created_at->format('d/m/Y')]) }}</span>
        <span>{{ trans_choice('card.rewards_count', $customer->rewards_redeemed, ['n' => $customer->rewards_redeemed]) }}</span>
        <a href="{{ route('card.recover', $shop->slug) }}">{{ __('card.not_you') }}</a>
    </footer>
@endsection
