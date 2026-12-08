@extends('layouts.app')

@section('title', 'Pegar WhatsApp')

@section('content')
<div class="topbar">
    <div>
        <h1>Pegar pedidos WhatsApp</h1>
        <p class="muted">Mismo flujo que el CRM: FIFO, IVA, envío, duplicados y hold por devolución. No envía a Sistrack.</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('sales.sales.index') }}">Volver a ventas</a>
</div>

@php $results = session('whatsapp_results', []); @endphp
@if ($results)
    <div class="card" style="margin-bottom:1rem">
        <strong>Resultado</strong>
        <div class="table-wrap" style="margin-top:.75rem">
            <table>
                <thead>
                    <tr>
                        <th>Estado</th>
                        <th>Cliente</th>
                        <th>Venta</th>
                        <th>Total</th>
                        <th>Notas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($results as $row)
                        <tr>
                            <td>
                                @if (($row['status'] ?? '') === 'created')
                                    <span class="badge badge-ok">Subida</span>
                                @elseif (($row['status'] ?? '') === 'skipped')
                                    <span class="badge badge-warn">Omitida</span>
                                @elseif (($row['status'] ?? '') === 'hold')
                                    <span class="badge badge-off">Devolución</span>
                                @else
                                    <span class="badge badge-off">Fallida</span>
                                @endif
                            </td>
                            <td>{{ $row['customer_name'] ?? '—' }}</td>
                            <td>
                                @if (! empty($row['sale']['url']))
                                    <a href="{{ $row['sale']['url'] }}">{{ $row['sale']['number'] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ isset($row['sale']['total']) ? money($row['sale']['total']) : '—' }}</td>
                            <td>
                                <div>{{ $row['message'] ?? '' }}</div>
                                @foreach ($row['mappings'] ?? [] as $map)
                                    <div class="muted">{{ $map }}</div>
                                @endforeach
                                @foreach ($row['warnings'] ?? [] as $warning)
                                    <div class="muted">{{ $warning }}</div>
                                @endforeach
                                @foreach ($row['returned_sales'] ?? [] as $ret)
                                    <div class="muted">Devolución {{ $ret['number'] ?? '' }} · <a href="{{ $ret['url'] ?? '#' }}">ver</a></div>
                                @endforeach
                                @foreach ($row['duplicate_sales'] ?? [] as $dup)
                                    <div class="muted">Ya existía {{ $dup['number'] ?? '' }} · <a href="{{ $dup['url'] ?? '#' }}">ver</a></div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card">
    <form method="POST" action="{{ route('sales.whatsapp.preview') }}">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="seller">Vendedor *</label>
                <select id="seller" name="seller" required>
                    <option value="">— Selecciona —</option>
                    @foreach ($sellers as $seller)
                        <option value="{{ $seller->id }}" @selected((string) old('seller') === (string) $seller->id)>
                            {{ $seller->sale_prefix ?: '' }}{{ $seller->code }} — {{ $seller->name }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="field">
            <label for="text">Pedido pegado *</label>
            <textarea id="text" name="text" rows="16" placeholder="Nombre&#10;La Libertad&#10;San Juan Opico&#10;dirección&#10;+503 6996 8523&#10;kit protaper negro" required>{{ old('text') }}</textarea>
            <p class="muted">Puedes pegar un pedido o varios separados por línea en blanco (si cada uno trae teléfono).</p>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Revisar pedido</button>
        </div>
    </form>
</div>
@endsection
