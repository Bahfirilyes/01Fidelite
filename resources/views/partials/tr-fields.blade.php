{{-- Champ traduit : $field, $label, $values (array), $textarea (bool), $required (bool), $max --}}
@php
    $locales = config('fidelite.locales');
    $enabled = $shop->locales ?? array_keys($locales);
    $order = array_unique(array_merge([$shop->default_locale], $enabled, array_keys($locales)));
@endphp
<fieldset>
    <legend class="label">{{ $label }}</legend>
    <div class="grid gap-2">
        @foreach ($order as $l)
            @php($id = $field.'-'.$l)
            <div class="flex items-start gap-2 {{ in_array($l, $enabled) ? '' : 'opacity-60' }}">
                <label for="{{ $id }}" class="mt-3 w-8 shrink-0 text-xs font-bold uppercase text-muted">{{ $l }}</label>
                <div class="flex-1">
                    @if (! empty($textarea))
                        <textarea class="input min-h-16 [field-sizing:content]" id="{{ $id }}" name="{{ $field }}[{{ $l }}]" rows="2" maxlength="{{ $max ?? 300 }}" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}">{{ old("$field.$l", $values[$l] ?? '') }}</textarea>
                    @else
                        <input class="input" id="{{ $id }}" name="{{ $field }}[{{ $l }}]" value="{{ old("$field.$l", $values[$l] ?? '') }}" maxlength="{{ $max ?? 120 }}" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}" @if(! empty($required) && $l === $shop->default_locale) required @endif>
                    @endif
                    @error("$field.$l")<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        @endforeach
    </div>
    @if (count($enabled) < count($locales))
        <p class="hint">{{ __('Les langues grisées ne sont pas activées sur votre carte (voir Paramètres).') }}</p>
    @endif
</fieldset>
