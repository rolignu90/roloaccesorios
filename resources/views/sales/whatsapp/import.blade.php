@extends('layouts.app')

@section('title', 'Pegar WhatsApp')

@section('content')
<x-page-header title="Pegar pedidos WhatsApp" subtitle="Mismo flujo que el CRM: FIFO, IVA, envío, duplicados y hold por devolución. No envía a Sistrack.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.sales.index') }}">Volver a ventas</a>
    </x-slot:actions>
</x-page-header>

@php $results = session('whatsapp_results', []); @endphp
@if ($results)
    <section class="card card-flush mb-4" aria-labelledby="wa-results-title">
        <div class="card-header"><h2 id="wa-results-title">Resultado</h2></div>
        <x-table>
            <thead>
                <tr>
                    <th>Estado</th>
                    <th>Cliente</th>
                    <th>Venta</th>
                    <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                    <th>Notas</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($results as $row)
                    <tr>
                        <td>
                            @if (($row['status'] ?? '') === 'created')
                                <x-badge tone="ok">Subida</x-badge>
                            @elseif (($row['status'] ?? '') === 'skipped')
                                <x-badge tone="warn">Omitida</x-badge>
                            @elseif (($row['status'] ?? '') === 'hold')
                                <x-badge tone="danger">Devolución</x-badge>
                            @else
                                <x-badge tone="danger">Fallida</x-badge>
                            @endif
                        </td>
                        <td>{{ $row['customer_name'] ?? '—' }}</td>
                        <td>
                            @if (! empty($row['sale']['url']))
                                <a class="strong nowrap" href="{{ $row['sale']['url'] }}">{{ $row['sale']['number'] }}</a>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="num">
                            @if (isset($row['sale']['total']))
                                <x-money :value="$row['sale']['total']" />
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td>
                            <div>{{ $row['message'] ?? '' }}</div>
                            @foreach ($row['mappings'] ?? [] as $map)
                                <span class="cell-sub">{{ $map }}</span>
                            @endforeach
                            @foreach ($row['warnings'] ?? [] as $warning)
                                <span class="cell-sub">{{ $warning }}</span>
                            @endforeach
                            @foreach ($row['returned_sales'] ?? [] as $ret)
                                <span class="cell-sub">Devolución {{ $ret['number'] ?? '' }} · <a href="{{ $ret['url'] ?? '#' }}">ver</a></span>
                            @endforeach
                            @foreach ($row['duplicate_sales'] ?? [] as $dup)
                                <span class="cell-sub">Ya existía {{ $dup['number'] ?? '' }} · <a href="{{ $dup['url'] ?? '#' }}">ver</a></span>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </section>
@endif

<section class="card" aria-label="Pegar pedido">
    <form method="POST" action="{{ route('sales.whatsapp.preview') }}">
        @csrf
        <div class="grid-2">
            <x-field label="Vendedor" for="seller" required>
                <select id="seller" name="seller" required>
                    <option value="">— Selecciona —</option>
                    @foreach ($sellers as $seller)
                        <option value="{{ $seller->id }}" @selected((string) old('seller') === (string) $seller->id)>
                            {{ $seller->sale_prefix ?: '' }}{{ $seller->code }} — {{ $seller->name }}
                        </option>
                    @endforeach
                </select>
            </x-field>
        </div>
        <x-field label="Pedido pegado" for="text" required hint="Puedes pegar un pedido o varios separados por línea en blanco (si cada uno trae teléfono).">
            <textarea id="text" name="text" rows="16" placeholder="Nombre&#10;La Libertad&#10;San Juan Opico&#10;dirección&#10;+503 6996 8523&#10;kit protaper negro" required>{{ old('text') }}</textarea>
        </x-field>
        <div class="form-actions">
            <button class="btn" type="submit">Revisar pedido</button>
        </div>
    </form>
</section>
@endsection
