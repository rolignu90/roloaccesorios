{{-- Labelled field wrapper. <x-field label="Desde" for="from" hint="…"><input id="from" …></x-field> --}}
@props(['label' => null, 'for' => null, 'hint' => null, 'error' => null, 'required' => false])
<div {{ $attributes->class('field') }}>
    @if ($label)
        <label @if ($for) for="{{ $for }}" @endif @class(['required' => $required])>{{ $label }}</label>
    @endif
    {{ $slot }}
    @if ($error)
        <span class="field-error">{{ $error }}</span>
    @elseif ($for && $errors->has($for))
        <span class="field-error">{{ $errors->first($for) }}</span>
    @endif
    @if ($hint)
        <span class="field-hint">{{ $hint }}</span>
    @endif
</div>
