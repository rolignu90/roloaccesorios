@extends('layouts.app')

@section('title', 'Gastos')

@section('content')
<div class="topbar">
    <div>
        <h1>Contabilidad · Gastos</h1>
        <p class="muted">Costos operativos fuera del COGS de inventario</p>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard') }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard') }}">Resultado</a>
        <a class="btn" href="{{ route('costs.expenses.create') }}">Nuevo gasto</a>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    @include('accounting._periods', [
        'from' => request()->filled('from') ? \Carbon\Carbon::parse(request('from')) : null,
        'to' => request()->filled('to') ? \Carbon\Carbon::parse(request('to')) : null,
    ])
    <form class="search" method="GET" action="{{ route('costs.expenses.index') }}" style="flex-wrap:wrap">
        <input type="date" name="from" value="{{ request('from') }}">
        <input type="date" name="to" value="{{ request('to') }}">
        <select name="concept_id">
            <option value="">Todos los conceptos</option>
            @foreach ($concepts as $concept)
                <option value="{{ $concept->id }}" @selected((string) request('concept_id') === (string) $concept->id)>{{ $concept->name }}</option>
            @endforeach
            <option value="none" @selected(request('concept_id') === 'none')>Sin concepto</option>
        </select>
        <select name="category_id">
            <option value="">Todas las categorías</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <button class="btn" type="submit">Filtrar</button>
    </form>
</div>

<div class="grid-2" style="margin-bottom:1rem;align-items:start">
    <div class="card">
        <h2 style="margin-top:0;font-size:1.05rem">Gastos más grandes por concepto</h2>
        <p class="muted" style="margin:.25rem 0 .75rem">
            {{ $grandCount }} gastos · {{ money($grandTotal) }}
            @if (! request()->filled('from') && ! request()->filled('to')) · todo el historial @endif
        </p>
        <div style="display:grid;gap:.6rem">
            @forelse ($byConcept as $row)
                <div>
                    <div style="display:flex;justify-content:space-between;gap:1rem;font-size:.9rem;margin-bottom:.25rem;flex-wrap:wrap">
                        <a href="{{ route('costs.expenses.index', array_filter(['from' => request('from'), 'to' => request('to'), 'concept_id' => $row->concept_id])) }}">
                            <strong>{{ $row->name }}</strong>
                        </a>
                        <span>
                            <strong>{{ money($row->total) }}</strong>
                            <span class="muted">· {{ number_format($row->share, 1) }}% · {{ $row->count }} {{ $row->count === 1 ? 'pago' : 'pagos' }} · prom. {{ money($row->average) }}</span>
                        </span>
                    </div>
                    <div style="height:.55rem;background:#eee;border-radius:999px;overflow:hidden" role="img" aria-label="{{ $row->name }} {{ number_format($row->share, 1) }}%">
                        <div style="height:100%;width:{{ $row->share }}%;background:{{ $row->concept_id === 'none' ? '#9ca3af' : 'var(--accent,#e85d04)' }}"></div>
                    </div>
                </div>
            @empty
                <p class="muted" style="margin:0">Sin gastos en este período.</p>
            @endforelse
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:1.05rem">Los 5 pagos más altos</h2>
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Concepto</th>
                    <th style="text-align:right">Monto</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($topExpenses as $expense)
                    <tr>
                        <td>{{ $expense->expense_date->format('d/m/Y') }}</td>
                        <td>
                            {{ $expense->conceptLabel() }}
                            @if ($expense->description && $expense->description !== $expense->concept?->name)
                                <div class="muted" style="font-size:.8rem">{{ $expense->description }}</div>
                            @endif
                        </td>
                        <td style="text-align:right"><strong>{{ money($expense->amount) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted">Sin gastos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Concepto</th>
                <th>Categoría</th>
                <th>Detalle</th>
                <th>Referencia</th>
                <th style="text-align:right">Monto</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($expenses as $expense)
                <tr>
                    <td>{{ $expense->expense_date->format('d/m/Y') }}</td>
                    <td>
                        @if ($expense->concept)
                            {{ $expense->concept->name }}
                        @else
                            <span class="badge badge-warn">Sin concepto</span>
                        @endif
                    </td>
                    <td>{{ $expense->category?->name }}</td>
                    <td>{{ $expense->description !== $expense->concept?->name ? $expense->description : '—' }}</td>
                    <td>{{ $expense->reference ?: '—' }}</td>
                    <td style="text-align:right">{{ money($expense->amount) }}</td>
                    <td><a href="{{ route('costs.expenses.edit', $expense) }}">Editar</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Sin gastos registrados.</td></tr>
            @endforelse
        </tbody>
        @if ($grandCount > 0)
            <tfoot>
                <tr>
                    <td colspan="5"><strong>Total</strong> <span class="muted">({{ $grandCount }} gastos{{ $expenses->hasPages() ? ', todas las páginas' : '' }})</span></td>
                    <td style="text-align:right"><strong>{{ money($grandTotal) }}</strong></td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </table>
    <div style="margin-top:1rem">{{ $expenses->links() }}</div>
</div>
@endsection
