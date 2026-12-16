@extends('layouts.app')

@section('title', 'Estados de cuenta')

@section('content')
<x-page-header title="Estados de cuenta" subtitle="Elige cliente o vendedor y el período. Se listan las ventas (sin anuladas) con saldo abierto vs entregado.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Resultado</a>
    </x-slot:actions>
</x-page-header>

<section class="card">
    @include('accounting._periods')
    <form method="GET" action="{{ route('accounting.statements.redirect') }}" aria-label="Elegir estado de cuenta">
        <div class="filters">
            <x-field label="Tipo" for="type">
                <select id="type" name="type" required data-no-search>
                    <option value="customer">Cliente</option>
                    <option value="seller">Vendedor</option>
                </select>
            </x-field>
            <x-field label="Cliente" for="customer_id" id="customer-field" class="filter-wide">
                <select id="customer_id" name="id" data-placeholder="Buscar cliente…">
                    <option value="">— Selecciona —</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}">{{ $customer->code }} — {{ $customer->name }}@if($customer->phone) · {{ $customer->phone }}@endif</option>
                    @endforeach
                </select>
            </x-field>
            {{-- display is toggled from JS via style.display --}}
            <x-field label="Vendedor" for="seller_id" id="seller-field" class="filter-wide" style="display:none">
                <select id="seller_id" data-placeholder="Buscar vendedor…">
                    <option value="">— Selecciona —</option>
                    @foreach ($sellers as $seller)
                        <option value="{{ $seller->id }}">{{ $seller->code }} — {{ $seller->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Desde" for="from">
                <input id="from" type="date" name="from" value="{{ $from->toDateString() }}">
            </x-field>
            <x-field label="Hasta" for="to">
                <input id="to" type="date" name="to" value="{{ $to->toDateString() }}">
            </x-field>
            <div class="filters-actions">
                <button class="btn" type="submit">Ver estado de cuenta</button>
            </div>
        </div>
    </form>
</section>

<script>
(() => {
    const type = document.getElementById('type');
    const customerField = document.getElementById('customer-field');
    const sellerField = document.getElementById('seller-field');
    const customerSelect = document.getElementById('customer_id');
    const sellerSelect = document.getElementById('seller_id');

    const sync = () => {
        const isSeller = type.value === 'seller';
        customerField.style.display = isSeller ? 'none' : '';
        sellerField.style.display = isSeller ? '' : 'none';
        if (isSeller) {
            customerSelect.removeAttribute('name');
            customerSelect.removeAttribute('required');
            sellerSelect.setAttribute('name', 'id');
            sellerSelect.setAttribute('required', 'required');
        } else {
            sellerSelect.removeAttribute('name');
            sellerSelect.removeAttribute('required');
            customerSelect.setAttribute('name', 'id');
            customerSelect.setAttribute('required', 'required');
        }
    };

    type?.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
