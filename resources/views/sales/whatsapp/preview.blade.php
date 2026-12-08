@extends('layouts.app')

@section('title', 'Revisar WhatsApp')

@section('content')
<div class="topbar">
    <div>
        <h1>Revisar pedidos</h1>
        <p class="muted">Corrige nombre, geo o productos antes de crear. Las ventas no se envían a Sistrack.</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('sales.whatsapp.create') }}">Volver a pegar</a>
</div>

@if (! empty($parsed['warnings']))
    <div class="flash" style="background:#fff7ed;color:#9a3412;border-color:#fed7aa">
        @foreach ($parsed['warnings'] as $warning)
            <div>{{ $warning }}</div>
        @endforeach
    </div>
@endif

<form method="POST" action="{{ route('sales.whatsapp.store') }}">
    @csrf
    <input type="hidden" name="seller" value="{{ $seller }}">

    <div class="card" style="margin-bottom:1rem">
        <div class="grid-2">
            <label style="display:flex;align-items:center;gap:.4rem;font-weight:500">
                <input type="checkbox" name="authorize_return" value="1">
                Autorizar aunque haya devolución
            </label>
            <label style="display:flex;align-items:center;gap:.4rem;font-weight:500">
                <input type="checkbox" name="authorize_duplicate" value="1">
                Autorizar duplicado del mismo día
            </label>
            <label style="display:flex;align-items:center;gap:.4rem;font-weight:500">
                <input type="checkbox" name="match_total" value="1">
                Igualar total de WhatsApp (precio ganado)
            </label>
        </div>
    </div>

    @foreach ($parsed['orders'] as $index => $order)
        @php
            $customer = $order['customer'] ?? [];
            $items = $order['items'] ?? [];
        @endphp
        <div class="card" style="margin-bottom:1rem">
            <strong>Pedido {{ $index + 1 }}</strong>
            <input type="hidden" name="orders[{{ $index }}][walk_in]" value="{{ ! empty($order['walk_in']) ? 1 : 0 }}">
            <div class="grid-2" style="margin-top:.75rem">
                <div class="field">
                    <label>Nombre *</label>
                    <input type="text" name="orders[{{ $index }}][customer][name]" value="{{ $customer['name'] ?? '' }}" required>
                </div>
                <div class="field">
                    <label>Teléfono</label>
                    <input type="text" name="orders[{{ $index }}][customer][phone]" value="{{ $customer['phone'] ?? '' }}">
                </div>
                <div class="field">
                    <label>Departamento</label>
                    <input type="text" name="orders[{{ $index }}][customer][department]" value="{{ $customer['department'] ?? '' }}">
                </div>
                <div class="field">
                    <label>Municipio</label>
                    <input type="text" name="orders[{{ $index }}][customer][municipality]" value="{{ $customer['municipality'] ?? '' }}">
                </div>
            </div>
            <div class="field">
                <label>Dirección</label>
                <textarea name="orders[{{ $index }}][customer][address]" rows="2">{{ $customer['address'] ?? '' }}</textarea>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Notas</label>
                    <input type="text" name="orders[{{ $index }}][notes]" value="{{ $order['notes'] ?? '' }}">
                </div>
                <div class="field">
                    <label>Total WhatsApp (opcional)</label>
                    <input type="number" step="0.01" name="orders[{{ $index }}][target_total]" value="{{ $order['target_total'] ?? '' }}">
                </div>
            </div>

            @if (! empty($order['unresolved_lines']))
                <div class="flash" style="background:#fef2f2;color:#991b1b;border-color:#fecaca">
                    Sin mapear: {{ implode(' · ', $order['unresolved_lines']) }}
                </div>
            @endif

            <div class="muted" style="margin:.5rem 0">Productos</div>
            @forelse ($items as $itemIndex => $item)
                <div class="grid-3" style="align-items:end">
                    <div class="field">
                        <label>Texto / código</label>
                        <input type="text" name="orders[{{ $index }}][items][{{ $itemIndex }}][query]" value="{{ $item['query'] ?? '' }}">
                        <input type="hidden" name="orders[{{ $index }}][items][{{ $itemIndex }}][code]" value="{{ $item['code'] ?? '' }}">
                        <input type="hidden" name="orders[{{ $index }}][items][{{ $itemIndex }}][combo_code]" value="{{ $item['combo_code'] ?? '' }}">
                    </div>
                    <div class="field">
                        <label>Cantidad</label>
                        <input type="number" min="1" name="orders[{{ $index }}][items][{{ $itemIndex }}][quantity]" value="{{ $item['quantity'] ?? 1 }}">
                    </div>
                    <div class="field">
                        <label>Precio c/IVA (vacío = catálogo)</label>
                        <input type="number" step="0.01" name="orders[{{ $index }}][items][{{ $itemIndex }}][unit_price_with_vat]" value="{{ $item['unit_price_with_vat'] ?? '' }}">
                    </div>
                </div>
                <p class="muted" style="margin-top:-.4rem">
                    {{ $item['combo_code'] ? 'Combo '.$item['combo_code'] : ($item['code'] ?? 'sin código') }}
                </p>
            @empty
                <p class="muted">No se detectaron productos. Vuelve atrás y corrige el texto.</p>
            @endforelse
        </div>
    @endforeach

    <div class="actions">
        <button class="btn" type="submit">Crear ventas</button>
    </div>
</form>
@endsection
