@extends('layouts.app', ['title' => 'Ma carte de fidélité'])
@section('content')
<h1 class="text-3xl font-extrabold text-navy">Ma carte de fidélité</h1>
<p class="mt-1 text-muted">Ce que vos clients collectent, et comment vous tamponnez.</p>

<div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_340px]">
    <form method="post" action="{{ route('card.update') }}" class="grid content-start gap-6">
        @csrf @method('put')
        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">Le cadeau</h2>
            <div>
                <label class="label" for="stamps_required">Nombre de tampons pour le cadeau</label>
                <select class="input w-40" id="stamps_required" name="stamps_required">
                    @for ($n = 3; $n <= 20; $n++)<option value="{{ $n }}" @selected(old('stamps_required', $shop->stamps_required) == $n)>{{ $n }} tampons</option>@endfor
                </select>
                <p class="hint">Conseil : 8 à 10 pour un café, 5 à 6 pour un coiffeur. Le dernier tampon est le cadeau.</p>
            </div>
            @include('partials.tr-fields', ['field' => 'reward', 'label' => 'Cadeau offert (ex. : un café offert, -50 % sur la coupe)', 'values' => $shop->reward ?? [], 'required' => true, 'max' => 80])
            <label class="flex items-start gap-2"><input type="hidden" name="welcome_stamp" value="0"><input type="checkbox" name="welcome_stamp" value="1" class="check mt-0.5" @checked(old('welcome_stamp', $shop->welcome_stamp))>
                <span><b class="text-navy">Premier tampon offert</b><span class="block text-sm text-muted">Le client reçoit un tampon dès la création de sa carte : il a envie de revenir.</span></span></label>
        </section>

        <section class="card grid gap-5 p-6">
            <h2 class="font-extrabold text-navy">Comment tamponner</h2>
            <div class="grid gap-3">
                @foreach ([
                    'both' => ['Code ou scan', 'Le client choisit : vous saisissez votre code sur son téléphone, ou vous scannez sa carte.'],
                    'code' => ['Code commerçant', 'Vous tapez votre code à 4 chiffres sur le téléphone du client. Rien à sortir.'],
                    'scan' => ['Scan de la carte', 'Vous scannez le QR de la carte du client avec votre téléphone. Le plus sûr.'],
                ] as $k => [$t, $d])
                    <label class="flex items-start gap-3 rounded-xl border p-4 {{ old('stamp_method', $shop->stamp_method) === $k ? 'border-brand bg-[#f0f8fe]' : 'border-line' }}">
                        <input type="radio" name="stamp_method" value="{{ $k }}" class="mt-1 accent-brand" @checked(old('stamp_method', $shop->stamp_method) === $k)>
                        <span><b class="text-navy">{{ $t }}</b><span class="block text-sm text-muted">{{ $d }}</span></span>
                    </label>
                @endforeach
            </div>
            <div>
                <label class="label" for="cooldown_minutes">Délai entre deux tampons d'un même client</label>
                <select class="input w-60" id="cooldown_minutes" name="cooldown_minutes">
                    @foreach ([0 => 'Aucun', 30 => '30 minutes', 60 => '1 heure', 180 => '3 heures', 360 => '6 heures', 720 => '12 heures', 1440 => '24 heures'] as $m => $l)
                        <option value="{{ $m }}" @selected(old('cooldown_minutes', $shop->cooldown_minutes) == $m)>{{ $l }}</option>
                    @endforeach
                </select>
                <p class="hint">Évite les tampons en double lors d'une même visite.</p>
            </div>
        </section>
        <div><button class="btn">Enregistrer</button></div>
    </form>

    <aside class="grid content-start gap-6">
        <section class="card p-6">
            <h2 class="font-extrabold text-navy">Code commerçant</h2>
            <p class="mt-1 text-sm text-muted">À saisir sur le téléphone du client pour ajouter un tampon ou remettre le cadeau. Ne le donnez qu'à votre équipe.</p>
            <p class="mt-4 rounded-xl bg-soft py-4 text-center text-4xl font-extrabold tracking-[.4em] text-navy" dir="ltr">{{ $shop->stamp_code }}</p>
            <form method="post" action="{{ route('card.code') }}" class="mt-3" data-confirm="Créer un nouveau code ? L'ancien ne fonctionnera plus.">@csrf<button class="btn btn-line w-full">Changer le code</button></form>
            <p class="hint">Changez-le si un employé part ou si le code a été vu.</p>
        </section>
        <section class="card p-6">
            <h2 class="font-extrabold text-navy">Aperçu client</h2>
            <p class="mt-1 text-sm text-muted">Ouvrez la page que vos clients voient en scannant votre affiche.</p>
            <a class="btn btn-line mt-4 w-full" href="{{ $shop->publicUrl() }}" target="_blank" rel="noopener">Voir la page client ↗</a>
        </section>
    </aside>
</div>
@endsection
