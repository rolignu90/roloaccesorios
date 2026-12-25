@extends('layouts.app')

@section('title', 'Agregar a '.$family->name)

@section('content')
<x-page-header :title="'Agregar '.$product->code" :subtitle="'A la familia '.$family->name" :back="route('inventory.families.show', $family)" backLabel="Familia" />

<form method="POST" action="{{ route('inventory.families.merge.store', $family) }}" class="card">
    @csrf
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    <x-field label="Variante" for="variant" hint="Ej. TORNASOL">
        <input id="variant" type="text" name="variant" value="{{ old('variant', $variant) }}" maxlength="60">
    </x-field>

    @if ($differences === [])
        <x-alert tone="info">{{ $product->code }} ya tiene el mismo precio, envío y proveedores que la familia.</x-alert>
        <input type="hidden" name="keep" value="family">
    @else
        <p>Estos datos no coinciden con la familia:</p>
        <x-table>
            <thead><tr><th>Dato</th><th>Familia</th><th>{{ $product->code }}</th></tr></thead>
            <tbody>
                @foreach ($differences as $field => $options)
                    @php
                        $familyOption = collect($options)->first(fn ($o) => ! in_array($product->id, $o['product_ids'], true));
                        $productOption = collect($options)->first(fn ($o) => in_array($product->id, $o['product_ids'], true));
                    @endphp
                    <tr>
                        <td>{{ \App\Services\ProductFamilyService::FIELD_LABELS[$field] ?? $field }}</td>
                        <td>{{ $familyOption['label'] ?? '—' }}</td>
                        <td>{{ $productOption['label'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
        <fieldset class="form-section mt-4">
            <legend class="form-section-title">¿Cuáles quedan?</legend>
            <label class="check"><input type="radio" name="keep" value="family" checked> Los de la familia ({{ $product->code }} se iguala)</label>
            <label class="check"><input type="radio" name="keep" value="product"> Los de {{ $product->code }} (toda la familia cambia)</label>
        </fieldset>
    @endif

    <div class="actions">
        <button class="btn" type="submit">Agregar a la familia</button>
        <a class="btn btn-ghost" href="{{ route('inventory.families.show', $family) }}">Cancelar</a>
    </div>
</form>
@endsection
