{{--
    Page « Paramètres » unique : réglages propres à une appli (celle-ci ou une appli reliée), au format commun
    décrit dans App\Apps\Settings. Fichier identique dans chaque appli.
    Variable : $app = ['key', 'name', 'icon', 'local', 'sections', 'error']
--}}
<div id="app-{{ $app['key'] }}" class="grid gap-6">
    <h2 class="flex items-center gap-2 text-xl font-extrabold text-navy">
        <span aria-hidden="true">{{ $app['icon'] }}</span> {{ $app['name'] }}
    </h2>

    @if ($app['error'])
        <div class="card grid gap-3 p-5">
            <p class="text-sm text-muted">{{ $app['error'] === 'unlinked' ? __('Ce compte :app n\'est plus relié à votre espace.', ['app' => $app['name']]) : __(':app ne répond pas. Réessayez dans quelques minutes.', ['app' => $app['name']]) }}</p>
            @if ($app['error'] === 'down')
                <form method="post" action="{{ route('apps.open', $app['key']) }}">@csrf<button class="btn btn-line btn-sm">{{ __('Ouvrir :app', ['app' => $app['name']]) }} ↗</button></form>
            @endif
        </div>
    @endif

    @foreach ($app['sections'] as $section)
        @php
            $formId = $app['key'].'-'.$section['id'];
            $bag = $errors->getBag('settings_'.$app['key'].'_'.$section['id']);
            $mine = old('_section') === $formId;
            $locked = filled($section['locked'] ?? null);
            $val = fn (array $f) => $mine ? old($f['name'], $f['value'] ?? null) : ($f['value'] ?? null);
            $hasInput = collect($section['fields'])->contains(fn ($f) => $f['type'] !== 'note');
        @endphp
        <form id="{{ $formId }}" method="post" action="{{ route('apps.settings', [$app['key'], $section['id']]) }}" class="card grid gap-5 p-5 sm:grid-cols-2">
            @csrf @method('put')
            <input type="hidden" name="_section" value="{{ $formId }}">
            <div class="sm:col-span-2">
                <h3 class="flex items-center gap-2 text-lg font-extrabold text-navy">{{ $section['title'] }} @if ($locked)<span class="pro">{{ $section['locked'] }}</span>@endif</h3>
                @if (! empty($section['hint']))<p class="mt-1 text-sm text-muted">{{ $section['hint'] }}</p>@endif
            </div>
            @php($other = collect($bag->getMessages())->reject(fn ($m, $k) => collect($section['fields'])->contains(fn ($f) => $k === $f['name'] || str_starts_with($k, $f['name'].'.')))->flatten())
            @if ($other->isNotEmpty())
                <div class="sm:col-span-2">@foreach ($other as $message)<p class="error">{{ $message }}</p>@endforeach</div>
            @endif

            @foreach ($section['fields'] as $f)
                @php($wide = in_array($f['type'], ['radio', 'hours', 'translations', 'note', 'checkboxes', 'coords'], true) || ! empty($f['wide']))
                <div @class(['sm:col-span-2' => $wide])>
                    @switch($f['type'])
                        @case('note')
                            @if (! empty($f['label']))<p class="label">{{ $f['label'] }}</p>@endif
                            <p class="text-sm text-muted">{{ $f['value'] ?? '' }}</p>
                            @break

                        @case('select')
                            <label><span class="label">{{ $f['label'] }}</span>
                                <select name="{{ $f['name'] }}" class="input" @disabled($locked)>
                                    @foreach ($f['options'] as $o)<option value="{{ $o['value'] }}" @selected((string) $val($f) === (string) $o['value'])>{{ $o['label'] }}</option>@endforeach
                                </select></label>
                            @break

                        @case('radio')
                            <fieldset><legend class="label">{{ $f['label'] }}</legend>
                                <div class="grid gap-3 sm:grid-cols-{{ min(3, count($f['options'])) }}">
                                    @foreach ($f['options'] as $o)
                                        <label class="relative"><input type="radio" name="{{ $f['name'] }}" value="{{ $o['value'] }}" class="peer sr-only" @checked((string) $val($f) === (string) $o['value']) @disabled($locked)>
                                            <span class="block h-full rounded-xl border-2 border-line p-3 peer-checked:border-brand peer-checked:bg-brand/5"><b class="block text-navy">{{ $o['label'] }}</b>@if (! empty($o['hint']))<span class="text-sm text-muted">{{ $o['hint'] }}</span>@endif</span></label>
                                    @endforeach
                                </div></fieldset>
                            @break

                        @case('checkboxes')
                            <fieldset><legend class="label">{{ $f['label'] }}</legend>
                                <div class="flex flex-wrap gap-4">
                                    @foreach ($f['options'] as $o)
                                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="{{ $f['name'] }}[]" value="{{ $o['value'] }}" class="check" @checked(in_array($o['value'], (array) $val($f), true)) @disabled($locked || ! empty($o['disabled']))> {{ $o['label'] }}</label>
                                    @endforeach
                                </div></fieldset>
                            @break

                        @case('color')
                            <span class="label">{{ $f['label'] }}</span>
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="color" name="{{ $f['name'] }}" value="{{ $val($f) }}" class="h-10 w-14 cursor-pointer rounded-lg border border-line" @disabled($locked)>
                            </div>
                            @break

                        @case('hours')
                            @php($week = $val($f) ?? [])
                            <p class="label">{{ $f['label'] }}</p>
                            @foreach ($f['days'] as [$d, $dayName])
                                @php($ranges = $mine ? [] : ($week[(string) $d] ?? []))
                                @php($oldDay = $mine ? (old($f['name'])[$d] ?? []) : null)
                                @php($open = $mine ? ! empty($oldDay['open']) : $ranges !== [])
                                <div class="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-0">
                                    <label class="flex w-32 items-center gap-2 font-bold text-navy"><input type="checkbox" name="{{ $f['name'] }}[{{ $d }}][open]" value="1" class="check" @checked($open) @disabled($locked)> {{ $dayName }}</label>
                                    @foreach ([0, 1] as $i)
                                        @php($from = $mine ? ($oldDay['ranges'][$i][0] ?? '') : ($ranges[$i][0] ?? ($i === 0 ? '09:00' : '')))
                                        @php($to = $mine ? ($oldDay['ranges'][$i][1] ?? '') : ($ranges[$i][1] ?? ($i === 0 ? '19:00' : '')))
                                        <span class="flex items-center gap-1" dir="ltr">
                                            <input type="time" name="{{ $f['name'] }}[{{ $d }}][ranges][{{ $i }}][0]" value="{{ $from }}" class="input w-30" step="900" @disabled($locked)>
                                            <span>–</span>
                                            <input type="time" name="{{ $f['name'] }}[{{ $d }}][ranges][{{ $i }}][1]" value="{{ $to }}" class="input w-30" step="900" @disabled($locked)>
                                        </span>
                                    @endforeach
                                </div>
                            @endforeach
                            @break

                        @case('coords')
                            @php($pos = (array) $val($f))
                            <p class="label">{{ $f['label'] }}</p>
                            <div class="grid gap-3 sm:grid-cols-2" data-coords>
                                <label><span class="text-xs font-bold text-muted">{{ __('Latitude') }}</span>
                                    <input class="input" name="latitude" inputmode="decimal" dir="ltr" placeholder="36.7538" value="{{ $mine ? old('latitude') : ($pos['latitude'] ?? '') }}" @disabled($locked)></label>
                                <label><span class="text-xs font-bold text-muted">{{ __('Longitude') }}</span>
                                    <input class="input" name="longitude" inputmode="decimal" dir="ltr" placeholder="3.0588" value="{{ $mine ? old('longitude') : ($pos['longitude'] ?? '') }}" @disabled($locked)></label>
                                @unless ($locked)
                                    <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                                        <button type="button" class="btn btn-line btn-sm" data-geolocate data-wait="{{ __('Recherche de la position…') }}" data-found="{{ __('Position trouvée (précision :m m). Enregistrez pour la garder.') }}" data-denied="{{ __('Position refusée : autorisez la localisation pour ce site, ou saisissez-la.') }}">{{ __('📍 Je suis dans mon commerce') }}</button>
                                        <span class="hint" data-geo-status></span>
                                    </div>
                                @endunless
                            </div>
                            @if ($bag->has('latitude') || $bag->has('longitude'))<p class="error">{{ $bag->first('latitude') ?: $bag->first('longitude') }}</p>@endif
                            @break

                        @case('translations')
                            <p class="label">{{ $f['label'] }}</p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($f['options'] as $o)
                                    <label><span class="text-xs font-bold text-muted">{{ $o['label'] }}</span>
                                        <input name="{{ $f['name'] }}[{{ $o['value'] }}]" class="input" dir="auto" maxlength="{{ $f['max'] ?? 190 }}" value="{{ ((array) $val($f))[$o['value']] ?? '' }}" @disabled($locked)></label>
                                @endforeach
                            </div>
                            @break

                        @default
                            <label><span class="label">{{ $f['label'] }}</span>
                                <input name="{{ $f['name'] }}" type="{{ in_array($f['type'], ['tel', 'url', 'number'], true) ? $f['type'] : 'text' }}" class="input" value="{{ $val($f) }}"
                                       @if ($f['type'] === 'number') inputmode="numeric" @endif
                                       @if ($f['type'] === 'tel') inputmode="tel" dir="ltr" @endif
                                       @if ($f['type'] === 'url') dir="ltr" placeholder="https://" @endif
                                       @isset($f['min']) min="{{ $f['min'] }}" @endisset @isset($f['max']) max="{{ $f['max'] }}" @endisset @isset($f['step']) step="{{ $f['step'] }}" @endisset
                                       @isset($f['placeholder']) placeholder="{{ $f['placeholder'] }}" @endisset
                                       @if (! empty($f['required'])) required @endif @disabled($locked)></label>
                    @endswitch
                    @if (! empty($f['hint']) && $f['type'] !== 'note')<p class="hint">{{ $f['hint'] }}</p>@endif
                    @if ($bag->has($f['name']) || $bag->has($f['name'].'.*'))<p class="error">{{ $bag->first($f['name']) ?: $bag->first($f['name'].'.*') }}</p>@endif
                </div>
            @endforeach

            @if ($hasInput && ! $locked)
                <div class="sm:col-span-2"><button class="btn">{{ __('Enregistrer') }}</button></div>
            @endif
        </form>
    @endforeach
</div>
@once
    <script>
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-geolocate]');
            if (!btn) return;
            const box = btn.closest('[data-coords]');
            const status = box.querySelector('[data-geo-status]');
            if (!navigator.geolocation) return;
            status.textContent = btn.dataset.wait;
            navigator.geolocation.getCurrentPosition((pos) => {
                box.querySelector('[name=latitude]').value = pos.coords.latitude.toFixed(7);
                box.querySelector('[name=longitude]').value = pos.coords.longitude.toFixed(7);
                status.textContent = btn.dataset.found.replace(':m', Math.round(pos.coords.accuracy));
            }, () => { status.textContent = btn.dataset.denied; }, { enableHighAccuracy: true, timeout: 15000 });
        });
    </script>
@endonce
