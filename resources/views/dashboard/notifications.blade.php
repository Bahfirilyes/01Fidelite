@extends('layouts.app', ['title' => 'Notifications'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">Notifications</h1>
<p class="mt-1 text-muted">Un message qui s'affiche sur le téléphone de vos clients, comme une application.</p>

@if (! $shop->allows('push'))
    <section class="card mt-8 p-6">
        <span class="pro">Formule Essentiel ou Pro</span>
        <h2 class="mt-3 text-xl font-extrabold text-navy">Faites revenir vos clients</h2>
        <p class="mt-2 text-muted">Envoyez un message à tous vos clients (nouveauté, promotion, fermeture exceptionnelle) et laissez partir tout seuls les rappels : cadeau prêt, plus qu'un tampon, client absent.</p>
        <a class="btn mt-4" href="{{ route('settings.edit') }}#plan">Voir mon abonnement</a>
    </section>
@elseif (! $shop->canPush())
    <section class="card mt-8 p-6"><p class="text-muted">Les notifications ne sont pas encore configurées sur le serveur. Contactez 01Solutions.</p></section>
@else
<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_340px]">
    <div class="grid content-start gap-6">
        <form method="post" action="{{ route('notifications.send') }}" class="card grid gap-4 p-6" @unless ($to) data-confirm="Envoyer ce message à {{ $subscribers }} client(s) ?" @endunless>
            @csrf
            @if ($to)
                <input type="hidden" name="to" value="{{ $to->id }}">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-extrabold text-navy">Message à {{ $to->name }}</h2>
                    <a class="text-sm font-semibold text-brand" href="{{ route('notifications.index') }}">Écrire à tous les clients</a>
                </div>
            @else
                <div>
                    <h2 class="font-extrabold text-navy">Message à tous les clients</h2>
                    <p class="text-sm text-muted">{{ $subscribers }} client(s) sur {{ $customersCount }} ont activé les notifications · {{ $broadcastsLeft > 0 ? 'message du jour disponible' : 'message du jour déjà envoyé' }}</p>
                </div>
            @endif
            <div>
                <label class="label" for="body">Votre message</label>
                <textarea class="input min-h-28" id="body" name="body" maxlength="160" required data-count="#body-count" placeholder="Ex. : Nouveau ! Les msemen au miel sont de retour ce week-end. Double tampon samedi matin.">{{ old('body') }}</textarea>
                <p class="hint flex justify-between"><span>Titre de la notification : « {{ $shop->name }} ». Un clic ouvre la carte du client.</span><span id="body-count">0 / 160</span></p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button class="btn" @disabled(! $to && ($broadcastsLeft <= 0 || ! $subscribers))>Envoyer</button>
                @if (! $to)<span class="text-sm text-muted">{{ config('fidelite.push.broadcast_per_day') }} message par jour à tous les clients, pour ne pas les lasser.</span>@endif
            </div>
        </form>

        <section class="card overflow-hidden">
            <h2 class="px-6 pt-6 font-extrabold text-navy">Derniers envois</h2>
            @if ($messages->isEmpty())
                <p class="p-6 text-sm text-muted">Aucune notification envoyée pour l'instant.</p>
            @else
                {{-- Téléphone : une fiche par envoi --}}
                <ul class="mt-3 divide-y divide-line border-t border-line md:hidden">
                    @foreach ($messages as $m)
                        <li class="grid gap-1 px-5 py-4 text-sm">
                            <div class="flex items-baseline justify-between gap-3">
                                <b class="min-w-0 truncate text-navy">{{ $m->kind === 'all' ? 'Tous' : ($m->customer->name ?? 'Client supprimé') }}</b>
                                <span class="shrink-0 text-xs text-muted">{{ $m->created_at->format('d/m H:i') }}</span>
                            </div>
                            <span class="text-xs text-muted">{{ $m->kindLabel() }} · reçu par {{ $m->sent }}</span>
                            <p class="mt-1">{{ $m->body }}</p>
                        </li>
                    @endforeach
                </ul>

                {{-- Écran large : tableau --}}
                <div class="mt-3 overflow-x-auto max-md:hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-soft text-muted"><tr>
                            <th class="px-6 py-2 text-start font-semibold">Date</th>
                            <th class="px-3 py-2 text-start font-semibold">Destinataire</th>
                            <th class="px-3 py-2 text-start font-semibold">Message</th>
                            <th class="px-6 py-2 text-end font-semibold">Reçu</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($messages as $m)
                            <tr class="border-t border-line align-top">
                                <td class="px-6 py-3 whitespace-nowrap">{{ $m->created_at->format('d/m H:i') }}</td>
                                <td class="px-3 py-3"><b class="text-navy">{{ $m->kind === 'all' ? 'Tous' : ($m->customer->name ?? 'Client supprimé') }}</b><span class="block text-xs text-muted">{{ $m->kindLabel() }}</span></td>
                                <td class="px-3 py-3">{{ $m->body }}</td>
                                <td class="px-6 py-3 text-end">{{ $m->sent }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <aside class="grid content-start gap-6">
        <form method="post" action="{{ route('notifications.auto') }}" class="card grid gap-4 p-6">
            @csrf @method('put')
            <h2 class="font-extrabold text-navy">Rappels automatiques</h2>
            <label class="flex items-start gap-2"><input type="hidden" name="push_auto" value="0"><input type="checkbox" name="push_auto" value="1" class="check mt-0.5" @checked($shop->push_auto) onchange="this.form.requestSubmit()">
                <span><b class="text-navy">Activés</b><span class="block text-sm text-muted">Envoyés chaque jour vers {{ config('fidelite.push.auto_hour') }} h, dans la langue du client. Un seul rappel par client entre deux visites.</span></span></label>
            <ul class="grid gap-3 text-sm">
                @foreach ($examples as [$title, $when, $text])
                    <li class="rounded-xl border border-line p-3"><b class="text-navy">{{ $title }}</b><span class="block text-xs text-muted">{{ $when }}</span><span class="mt-1 block italic">« {{ $text }} »</span></li>
                @endforeach
            </ul>
            @if ($lastRun)<p class="text-xs text-muted">Dernier passage : {{ \Illuminate\Support\Carbon::parse($lastRun['at'])->format('d/m/Y à H:i') }}</p>@endif
        </form>
        <section class="card p-6 text-sm">
            <h2 class="font-extrabold text-navy">Comment vos clients s'abonnent</h2>
            <p class="mt-2 text-muted">Sur leur carte, un bouton « Activer les notifications ». Sur iPhone, ils doivent d'abord ajouter la carte à l'écran d'accueil.</p>
            <p class="mt-2 text-muted">Pour écrire à un seul client, cliquez sur « Notifier » dans la liste des clients (🔔 = notifications activées).</p>
        </section>
    </aside>
</div>
@endif
@endsection
