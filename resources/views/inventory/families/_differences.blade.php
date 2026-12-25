{{-- Elegir qué valor queda cuando las variantes no coinciden. Requiere $differences, $products y opcionalmente $inputName. --}}
@php
    $labels = \App\Services\ProductFamilyService::FIELD_LABELS;
    $codes = $products->pluck('code', 'id');
    $groupOf = fn (string $field) => $field === 'suppliers' ? 'suppliers' : collect(\App\Models\ProductFamily::GROUPS)->search(fn ($fields) => in_array($field, $fields, true));
@endphp
@if ($differences === [])
    <x-alert tone="info">Todos tienen los mismos datos. No hay nada que elegir.</x-alert>
@else
    <p class="field-hint mt-0">Estos datos no coinciden. Si los compartes, elige cuál queda para toda la familia.</p>
    @foreach ($differences as $field => $options)
        <fieldset class="form-section" data-group="{{ $groupOf($field) }}">
            <legend class="form-section-title">{{ $labels[$field] ?? $field }}</legend>
            @foreach ($options as $i => $option)
                <label class="check">
                    <input type="radio" name="choices[{{ $field }}]" value="{{ $option['product_ids'][0] }}" @checked($i === 0)>
                    <span><strong>{{ $option['label'] }}</strong>
                        <span class="muted">— {{ collect($option['product_ids'])->map(fn ($id) => $codes[$id] ?? $id)->implode(', ') }}</span></span>
                </label>
            @endforeach
        </fieldset>
    @endforeach
@endif
