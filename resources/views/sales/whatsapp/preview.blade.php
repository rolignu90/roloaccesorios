@extends('layouts.app')

@section('title', 'Revisar WhatsApp')

@section('content')
<x-page-header title="Revisar pedidos" subtitle="Corrige nombre, geo o productos antes de crear. Las ventas no se envían a Sistrack.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.whatsapp.create') }}">Volver a pegar</a>
    </x-slot:actions>
</x-page-header>

@if (! empty($parsed['warnings']))
    <x-alert tone="warn">
        @foreach ($parsed['warnings'] as $warning)
            <div>{{ $warning }}</div>
        @endforeach
    </x-alert>
@endif

<form method="POST" action="{{ route('sales.whatsapp.store') }}">
    @csrf
    <input type="hidden" name="seller" value="{{ $seller }}">

    <section class="card mb-4" aria-label="Autorizaciones">
        <div class="cluster">
            <label class="check">
                <input type="checkbox" name="authorize_return" value="1">
                Autorizar aunque haya devolución
            </label>
            <label class="check">
                <input type="checkbox" name="authorize_duplicate" value="1">
                Autorizar duplicado del mismo día
            </label>
            <label class="check">
                <input type="checkbox" name="match_total" value="1">
                Igualar total de WhatsApp (precio ganado)
            </label>
        </div>
    </section>

    @foreach ($parsed['orders'] as $index => $order)
        @php
            $customer = $order['customer'] ?? [];
            $items = $order['items'] ?? [];
            $fid = 'wa-o'.$index;
        @endphp
        <section class="card mb-4" aria-labelledby="{{ $fid }}-title">
            <div class="card-header"><h2 id="{{ $fid }}-title">Pedido {{ $index + 1 }}</h2></div>
            <input type="hidden" name="orders[{{ $index }}][walk_in]" value="{{ ! empty($order['walk_in']) ? 1 : 0 }}">

            <h3 class="form-section-title">Cliente</h3>
            <div class="grid-2">
                <x-field label="Nombre" for="{{ $fid }}-name" required>
                    <input id="{{ $fid }}-name" type="text" name="orders[{{ $index }}][customer][name]" value="{{ $customer['name'] ?? '' }}" required>
                </x-field>
                <x-field label="Teléfono" for="{{ $fid }}-phone">
                    <input id="{{ $fid }}-phone" type="text" name="orders[{{ $index }}][customer][phone]" value="{{ $customer['phone'] ?? '' }}">
                </x-field>
                <x-field label="Departamento" for="{{ $fid }}-department">
                    <input id="{{ $fid }}-department" type="text" name="orders[{{ $index }}][customer][department]" value="{{ $customer['department'] ?? '' }}">
                </x-field>
                <x-field label="Municipio" for="{{ $fid }}-municipality">
                    <input id="{{ $fid }}-municipality" type="text" name="orders[{{ $index }}][customer][municipality]" value="{{ $customer['municipality'] ?? '' }}">
                </x-field>
            </div>
            <x-field label="Dirección" for="{{ $fid }}-address">
                <textarea id="{{ $fid }}-address" name="orders[{{ $index }}][customer][address]" rows="2">{{ $customer['address'] ?? '' }}</textarea>
            </x-field>
            <div class="grid-2">
                <x-field label="Notas" for="{{ $fid }}-notes">
                    <input id="{{ $fid }}-notes" type="text" name="orders[{{ $index }}][notes]" value="{{ $order['notes'] ?? '' }}">
                </x-field>
                <x-field label="Total WhatsApp c/IVA (opcional)" for="{{ $fid }}-target" hint="Monto que dice el chat. Con «Igualar total» se aplica como total de productos c/IVA (sin envío).">
                    <input id="{{ $fid }}-target" type="number" step="0.01" name="orders[{{ $index }}][target_total]" value="{{ $order['target_total'] ?? '' }}">
                </x-field>
            </div>

            @if (! empty($order['unresolved_lines']))
                <x-alert tone="danger">
                    Sin mapear: {{ implode(' · ', $order['unresolved_lines']) }}
                </x-alert>
            @endif

            <h3 class="form-section-title">Productos</h3>
            @forelse ($items as $itemIndex => $item)
                <div class="grid-3">
                    <x-field label="Texto / código" for="{{ $fid }}-i{{ $itemIndex }}-query" :hint="$item['combo_code'] ? 'Combo '.$item['combo_code'] : ($item['code'] ?? 'sin código')">
                        <input id="{{ $fid }}-i{{ $itemIndex }}-query" type="text" name="orders[{{ $index }}][items][{{ $itemIndex }}][query]" value="{{ $item['query'] ?? '' }}">
                        <input type="hidden" name="orders[{{ $index }}][items][{{ $itemIndex }}][code]" value="{{ $item['code'] ?? '' }}">
                        <input type="hidden" name="orders[{{ $index }}][items][{{ $itemIndex }}][combo_code]" value="{{ $item['combo_code'] ?? '' }}">
                    </x-field>
                    <x-field label="Cantidad" for="{{ $fid }}-i{{ $itemIndex }}-qty">
                        <input id="{{ $fid }}-i{{ $itemIndex }}-qty" type="number" min="1" name="orders[{{ $index }}][items][{{ $itemIndex }}][quantity]" value="{{ $item['quantity'] ?? 1 }}">
                    </x-field>
                    <x-field label="Precio unit. c/IVA" for="{{ $fid }}-i{{ $itemIndex }}-price" hint="Vacío = precio de catálogo.">
                        <input id="{{ $fid }}-i{{ $itemIndex }}-price" type="number" step="0.01" name="orders[{{ $index }}][items][{{ $itemIndex }}][unit_price_with_vat]" value="{{ $item['unit_price_with_vat'] ?? '' }}">
                    </x-field>
                </div>
            @empty
                <x-empty title="Sin productos">No se detectaron productos. Vuelve atrás y corrige el texto.</x-empty>
            @endforelse
        </section>
    @endforeach

    <div class="form-actions">
        <button class="btn" type="submit">Crear ventas</button>
    </div>
</form>
@endsection
