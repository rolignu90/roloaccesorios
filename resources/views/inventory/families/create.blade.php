@extends('layouts.app')

@section('title', 'Nueva familia')

@section('content')
<x-page-header title="Nueva familia" subtitle="Revisa los productos y elige qué datos quedan para todos." :back="route('inventory.families.index')" backLabel="Familias" />

<form method="POST" action="{{ route('inventory.families.store') }}" class="card">
    @csrf
    <x-field label="Nombre de la familia" for="name" required hint="Ej. ACELERADOR 1/4 ACERBIS. Cada producto conserva su nombre.">
        <input id="name" type="text" name="name" value="{{ old('name', $suggestedName) }}" maxlength="255" required>
    </x-field>

    <h2>Productos</h2>
    <x-table>
        <thead><tr><th>Incluir</th><th>Código</th><th>Nombre</th><th>Variante</th><th class="num">Stock</th></tr></thead>
        <tbody>
            @foreach ($products as $product)
                <tr>
                    <td><input type="checkbox" name="products[]" value="{{ $product->id }}" checked aria-label="Incluir {{ $product->code }}"></td>
                    <td class="mono">{{ $product->code }}</td>
                    <td>{{ $product->name }}</td>
                    <td>
                        <input type="text" name="variants[{{ $product->id }}]" maxlength="60" style="max-width:12rem"
                               value="{{ old('variants.'.$product->id, app(\App\Services\ProductFamilyService::class)->variantFromName($suggestedName, $product->name)) }}"
                               placeholder="Ej. AZUL" aria-label="Variante de {{ $product->code }}">
                    </td>
                    <td class="num">{{ (int) $product->stock_on_hand }}</td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
    @error('products') <p class="field-error">{{ $message }}</p> @enderror

    <h2 class="mt-4">¿Qué comparten?</h2>
    <p class="field-hint mt-0">Lo que marques se cambia una vez para todas. Lo que no, queda propio de cada variante (ej. espejos con precio distinto por color).</p>
    @include('inventory.families._shared', ['shared' => old('shared', array_keys(\App\Models\ProductFamily::GROUPS))])

    <h2 class="mt-4">Diferencias</h2>
    @include('inventory.families._differences', ['differences' => $differences, 'products' => $products])

    <p class="field-hint">Las promociones siguen siendo de cada variante. El stock, códigos de barras y lotes no cambian.</p>
    <div class="actions">
        <button class="btn" type="submit">Crear familia</button>
        <a class="btn btn-ghost" href="{{ route('inventory.families.index') }}">Cancelar</a>
    </div>
</form>
@endsection
