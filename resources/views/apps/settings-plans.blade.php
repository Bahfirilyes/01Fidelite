{{--
    Page « Paramètres » unique : formule et échéance des applis reliées (celle-ci a sa propre carte d'abonnement).
    Fichier identique dans chaque appli. Variable : $apps (App\Apps\Settings::all)
--}}
@php($others = collect($apps)->reject(fn ($a) => $a['local'] || ! $a['plan']))
@if ($others->isNotEmpty())
    <section class="card grid gap-3 p-5 text-sm">
        <h3 class="font-extrabold text-navy">{{ __('Vos autres applications') }}</h3>
        @foreach ($others as $a)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3 first-of-type:border-0 first-of-type:pt-0">
                <div>
                    <b class="text-navy"><span aria-hidden="true">{{ $a['icon'] }}</span> {{ $a['name'] }}</b> · {{ $a['plan']['name'] }}
                    <p class="text-muted">
                        @if ($a['plan']['expired'])<span class="font-bold text-red-700">{{ __('Expirée le :date', ['date' => $a['plan']['until']]) }}</span>
                        @else{{ __('Échéance :') }} <b>{{ $a['plan']['until'] ?? __('sans limite') }}</b>@endif
                    </p>
                </div>
                <form method="post" action="{{ route('apps.open', $a['key']) }}">@csrf<button class="btn btn-line btn-sm">{{ __('Ouvrir :app', ['app' => $a['name']]) }} ↗</button></form>
            </div>
        @endforeach
    </section>
@endif
