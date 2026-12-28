@extends('layouts.app', ['title' => 'Notifications'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">{{ __('Notifications') }}</h1>
<p class="mt-1 text-muted">{{ __('Un message qui s\'affiche sur le téléphone de vos clients, comme une application.') }}</p>

@if (! $shop->allows('push'))
    <section class="card mt-8 p-6">
        <span class="pro">{{ __('Formule Essentiel ou Pro') }}</span>
        <h2 class="mt-3 text-xl font-extrabold text-navy">{{ __('Faites revenir vos clients') }}</h2>
        <p class="mt-2 text-muted">{{ __('Envoyez un message à tous vos clients (nouveauté, promotion, fermeture exceptionnelle) et laissez partir tout seuls les rappels : cadeau prêt, plus qu\'un tampon, client absent.') }}</p>
        <a class="btn mt-4" href="{{ route('settings.edit') }}#plan">{{ __('Voir mon abonnement') }}</a>
    </section>
@elseif (! $shop->canPush())
    <section class="card mt-8 p-6"><p class="text-muted">{{ __('Les notifications ne sont pas encore configurées sur le serveur. Contactez 01Consulting.') }}</p></section>
@else
<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_340px]">
    <div class="grid content-start gap-6">
        <form method="post" action="{{ route('notifications.send') }}" class="card grid gap-4 p-6" @unless ($to) data-confirm="{{ __('Envoyer ce message à :n client(s) ?', ['n' => $subscribers]) }}" @endunless>
            @csrf
            @if ($to)
                <input type="hidden" name="to" value="{{ $to->id }}">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-extrabold text-navy">{{ __('Message à :name', ['name' => $to->name]) }}</h2>
                    <a class="text-sm font-semibold text-brand" href="{{ route('notifications.index') }}">{{ __('Écrire à tous les clients') }}</a>
                </div>
            @else
                <div>
                    <h2 class="font-extrabold text-navy">{{ __('Message à tous les clients') }}</h2>
                    <p class="text-sm text-muted">{{ __(':n client(s) sur :total ont activé les notifications', ['n' => $subscribers, 'total' => $customersCount]) }} · {{ __($broadcastsLeft > 0 ? 'message du jour disponible' : 'message du jour déjà envoyé') }}</p>
                </div>
            @endif
            <div>
                <label class="label" for="body">{{ __('Votre message') }}</label>
                <textarea class="input min-h-28" id="body" name="body" maxlength="160" required data-count="#body-count" placeholder="{{ __('Ex. : Nouveau ! Les msemen au miel sont de retour ce week-end. Double tampon samedi matin.') }}">{{ old('body') }}</textarea>
                <p class="hint flex justify-between"><span>{{ __('Titre de la notification : « :name ». Un clic ouvre la carte du client.', ['name' => $shop->name]) }}</span><span id="body-count">0 / 160</span></p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button class="btn" @disabled(! $to && ($broadcastsLeft <= 0 || ! $subscribers))>{{ __('Envoyer') }}</button>
                @if (! $to)<span class="text-sm text-muted">{{ __(':n message par jour à tous les clients, pour ne pas les lasser.', ['n' => config('fidelite.push.broadcast_per_day')]) }}</span>@endif
            </div>
        </form>

        <section class="card overflow-hidden">
            <h2 class="px-6 pt-6 font-extrabold text-navy">{{ __('Derniers envois') }}</h2>
            @if ($messages->isEmpty())
                <p class="p-6 text-sm text-muted">{{ __('Aucune notification envoyée pour l\'instant.') }}</p>
            @else
                {{-- Téléphone : une fiche par envoi --}}
                <ul class="mt-3 divide-y divide-line border-t border-line md:hidden">
                    @foreach ($messages as $m)
                        <li class="grid gap-1 px-5 py-4 text-sm">
                            <div class="flex items-baseline justify-between gap-3">
                                <b class="min-w-0 truncate text-navy">{{ $m->kind === 'all' ? __('Tous') : ($m->customer->name ?? __('Client supprimé')) }}</b>
                                <span class="shrink-0 text-xs text-muted">{{ $m->created_at->format("d/m\u{00A0}H:i") }}</span>
                            </div>
                            <span class="text-xs text-muted">{{ __($m->kindLabel()) }} · {{ __('reçu par :n', ['n' => $m->sent]) }}</span>
                            <p class="mt-1">{{ $m->body }}</p>
                        </li>
                    @endforeach
                </ul>

                {{-- Écran large : tableau --}}
                <div class="mt-3 overflow-x-auto max-md:hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-soft text-muted"><tr>
                            <th class="px-6 py-2 text-start font-semibold">{{ __('Date') }}</th>
                            <th class="px-3 py-2 text-start font-semibold">{{ __('Destinataire') }}</th>
                            <th class="px-3 py-2 text-start font-semibold">{{ __('Message') }}</th>
                            <th class="px-6 py-2 text-end font-semibold">{{ __('Reçu') }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($messages as $m)
                            <tr class="border-t border-line align-top">
                                <td class="px-6 py-3 whitespace-nowrap">{{ $m->created_at->format("d/m\u{00A0}H:i") }}</td>
                                <td class="px-3 py-3"><b class="text-navy">{{ $m->kind === 'all' ? __('Tous') : ($m->customer->name ?? __('Client supprimé')) }}</b><span class="block text-xs text-muted">{{ __($m->kindLabel()) }}</span></td>
                                <td class="px-3 py-3">{{ $m->body }}</td>
                                <td class="px-6 py-3 text-end">{{ $m->sent }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <form method="post" action="{{ route('notifications.texts') }}" class="card grid gap-5 p-6" id="textes">
            @csrf @method('put')
            <div>
                <h2 class="font-extrabold text-navy">{{ __('Textes des rappels automatiques') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Chaque champ contient le texte proposé : modifiez-le comme vous voulez, dans chaque langue de votre carte. Videz un champ pour revenir au texte proposé. 160 caractères maximum.') }}</p>
                @php
                    $tokenExamples = [
                        '{prénom}' => app()->getLocale() === 'ar' ? 'أمال' : 'Amel',
                        '{tampons}' => (string) ($shop->isPoints() ? (int) floor($shop->goal() * 0.4) : max(1, $shop->stamps_required - 4)),
                        '{total}' => (string) $shop->goal(),
                        '{reste_da}' => number_format($shop->isPoints() ? (int) ceil($shop->goalAmount() * 0.6) : 0, 0, ',', "\u{00A0}"),
                        '{cadeau}' => $shop->tr('reward', $shop->activeDefaultLocale(), $shop->activeDefaultLocale()),
                        '{commerce}' => $shop->name,
                    ];
                @endphp
                @php
                    $ar = app()->getLocale() === 'ar';
                    // exemple concret : le texte « client absent » tel qu'écrit, puis tel que la cliente le reçoit
                    $exLoc = in_array(app()->getLocale(), $shop->activeLocales(), true) ? app()->getLocale() : $shop->activeDefaultLocale();
                    $exDemo = (new \App\Models\Customer(['name' => $tokenExamples['{prénom}'], 'locale' => $exLoc]))->setRelation('shop', $shop);
                    $exDemo->{$shop->balanceColumn()} = (int) $tokenExamples['{tampons}'];
                    $exText = trim((string) ($shop->push_texts['absent'][$exLoc] ?? '')) ?: \App\Models\Customer::defaultAutoText('absent', $exLoc, $shop->isPoints());
                @endphp
                <div class="mt-3 rounded-xl bg-soft p-3">
                    <p class="text-sm font-bold text-navy">{{ __('Variables') }}</p>
                    <p class="text-xs text-muted">{{ __('Les mots entre accolades { } sont remplacés automatiquement par les informations de chaque client. Touchez une variable pour l\'ajouter dans le dernier champ utilisé.') }}</p>
                    <dl class="mt-2 grid gap-2 text-sm">
                        @foreach (\App\Models\Customer::PUSH_TOKENS as $token => $help)
                            @continue($token === '{reste_da}' && ! $shop->isPoints())
                            <div class="grid gap-x-3 gap-y-0.5 sm:grid-cols-[110px_1fr]">
                                <dt><button type="button" class="rounded-md border border-line bg-white px-1.5 py-0.5 text-xs font-semibold text-navy hover:border-brand {{ $ar ? '' : 'font-mono' }}" data-insert-token="{{ $token }}" data-token-ar="{{ \App\Models\Customer::arToken($token, $shop->isPoints()) }}">{{ $ar ? \App\Models\Customer::arToken($token, $shop->isPoints()) : $token }}</button></dt>
                                <dd class="text-muted">{{ __($help) }} <span class="whitespace-nowrap text-xs">{{ __('Ex. :') }} <b class="text-navy" dir="auto">{{ $tokenExamples[$token] }}</b></span></dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="mt-3 grid gap-1 text-xs">
                        <p class="font-bold text-navy">{{ __('Exemple') }}</p>
                        <p class="text-muted">{{ __('Vous écrivez :') }} <span class="rounded bg-white px-1.5 py-0.5 text-navy" dir="auto">{{ $exText }}</span></p>
                        <p class="text-muted">{{ __('La cliente Amel reçoit :') }} <span class="rounded bg-white px-1.5 py-0.5 font-semibold text-navy" dir="auto">{{ $exDemo->autoPushBody('absent') }}</span></p>
                    </div>
                </div>
            </div>
            @foreach ($examples as $kind => [$title, $when, $text])
                <fieldset class="grid gap-2 rounded-xl border border-line p-4">
                    <legend class="px-1"><b class="text-navy">{{ __($title) }}</b> <span class="text-xs text-muted">· {{ $when }}</span></legend>
                    @foreach ($shop->activeLocales() as $l)
                        @php
                            $default = \App\Models\Customer::defaultAutoText($kind, $l, $shop->isPoints());
                            $id = "text-$kind-$l";
                        @endphp
                        <div class="flex items-start gap-2">
                            <label for="{{ $id }}" class="mt-2.5 w-7 shrink-0 text-xs font-bold uppercase text-muted">{{ $l }}</label>
                            <div class="min-w-0 flex-1">
                                <textarea class="input min-h-16 [field-sizing:content]" id="{{ $id }}" name="texts[{{ $kind }}][{{ $l }}]" rows="2" maxlength="160" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}" placeholder="{{ $default }}" data-count="#{{ $id }}-count" data-token-target>{{ old("texts.$kind.$l", $shop->push_texts[$kind][$l] ?? $default) }}</textarea>
                                <div class="mt-0.5 flex justify-between gap-2 text-[11px] text-muted"><button type="button" class="font-semibold text-brand hover:underline" data-fill-default="#{{ $id }}">{{ __('Remettre le texte proposé') }}</button><span id="{{ $id }}-count"></span></div>
                                @error("texts.$kind.$l")<p class="error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
            <div><button class="btn">{{ __('Enregistrer les textes') }}</button></div>
        </form>
    </div>

    <aside class="grid content-start gap-6">
        <form method="post" action="{{ route('notifications.auto') }}" class="card grid gap-4 p-6">
            @csrf @method('put')
            <h2 class="font-extrabold text-navy">{{ __('Rappels automatiques') }}</h2>
            <label class="flex items-start gap-2"><input type="hidden" name="push_auto" value="0"><input type="checkbox" name="push_auto" value="1" class="check mt-0.5" @checked($shop->push_auto) onchange="this.form.requestSubmit()">
                <span><b class="text-navy">{{ __('Activés') }}</b><span class="block text-sm text-muted">{{ __('Envoyés chaque jour vers :h h, dans la langue du client. Un seul rappel par client entre deux visites.', ['h' => config('fidelite.push.auto_hour')]) }}</span></span></label>
            <ul class="grid gap-3 text-sm">
                @foreach ($examples as [$title, $when, $text])
                    <li class="rounded-xl border border-line p-3"><b class="text-navy">{{ __($title) }}</b><span class="block text-xs text-muted">{{ $when }}</span><span class="mt-1 block italic">« {{ $text }} »</span></li>
                @endforeach
            </ul>
            @if ($lastRun)<p class="text-xs text-muted">{{ __('Dernier passage : :d', ['d' => \Illuminate\Support\Carbon::parse($lastRun['at'])->format("d/m/Y\u{00A0}H:i")]) }}</p>@endif
        </form>
        <section class="card p-6 text-sm">
            <h2 class="font-extrabold text-navy">{{ __('Comment vos clients s\'abonnent') }}</h2>
            <p class="mt-2 text-muted">{{ __('Sur leur carte, un bouton « Activer les notifications ». Sur iPhone, ils doivent d\'abord ajouter la carte à l\'écran d\'accueil.') }}</p>
            <p class="mt-2 text-muted">{{ __('Pour écrire à un seul client, cliquez sur « Notifier » dans la liste des clients (🔔 = notifications activées).') }}</p>
        </section>
    </aside>
</div>
@endif
@endsection
