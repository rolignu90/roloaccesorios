@extends('layouts.app')

@section('title', 'Gastos')

@section('content')
<x-page-header title="Contabilidad · Gastos" subtitle="Costos operativos fuera del COGS de inventario.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard') }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard') }}">Resultado</a>
        <a class="btn" href="{{ route('costs.expenses.create') }}">Nuevo gasto</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods', [
        'from' => request()->filled('from') ? \Carbon\Carbon::parse(request('from')) : null,
        'to' => request()->filled('to') ? \Carbon\Carbon::parse(request('to')) : null,
    ])
    <form method="GET" action="{{ route('costs.expenses.index') }}" role="search" aria-label="Filtrar gastos">
        <div class="filters">
            <x-field label="Desde" for="f-from"><input id="f-from" type="date" name="from" value="{{ request('from') }}"></x-field>
            <x-field label="Hasta" for="f-to"><input id="f-to" type="date" name="to" value="{{ request('to') }}"></x-field>
            <x-field label="Concepto" for="f-concept">
                <select id="f-concept" name="concept_id">
                    <option value="">Todos los conceptos</option>
                    @foreach ($concepts as $concept)
                        <option value="{{ $concept->id }}" @selected((string) request('concept_id') === (string) $concept->id)>{{ $concept->name }}</option>
                    @endforeach
                    <option value="none" @selected(request('concept_id') === 'none')>Sin concepto</option>
                </select>
            </x-field>
            <x-field label="Categoría" for="f-category">
                <select id="f-category" name="category_id">
                    <option value="">Todas las categorías</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <div class="filters-actions">
                <button class="btn" type="submit">Filtrar</button>
                @if (request()->hasAny(['from', 'to', 'concept_id', 'category_id']))
                    <a class="btn btn-ghost" href="{{ route('costs.expenses.index') }}">Limpiar</a>
                @endif
            </div>
        </div>
    </form>
</section>

<div class="grid-2 mb-4">
    <section class="card">
        <div class="card-header">
            <h2>Gastos más grandes por concepto</h2>
            <span class="muted">
                {{ $grandCount }} gastos · {{ money($grandTotal) }}
                @if (! request()->filled('from') && ! request()->filled('to')) · todo el historial @endif
            </span>
        </div>
        <div class="stack-sm">
            @forelse ($byConcept as $row)
                <div>
                    <div class="between small mb-1">
                        <a href="{{ route('costs.expenses.index', array_filter(['from' => request('from'), 'to' => request('to'), 'concept_id' => $row->concept_id])) }}">
                            <strong>{{ $row->name }}</strong>
                        </a>
                        <span class="tabular">
                            <strong>{{ money($row->total) }}</strong>
                            <span class="muted">· {{ number_format($row->share, 1) }}% · {{ $row->count }} {{ $row->count === 1 ? 'pago' : 'pagos' }} · prom. {{ money($row->average) }}</span>
                        </span>
                    </div>
                    <x-bar :value="$row->share" :tone="$row->concept_id === 'none' ? 'warn' : 'accent'" :label="$row->name.' '.number_format($row->share, 1).'%'" />
                </div>
            @empty
                <x-empty title="Sin gastos">No hay gastos en este período.</x-empty>
            @endforelse
        </div>
    </section>

    <section class="card card-flush">
        <div class="card-header"><h2>Los 5 pagos más altos</h2></div>
        <x-table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Concepto</th>
                    <th class="num">Monto pagado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($topExpenses as $expense)
                    <tr>
                        <td class="nowrap">{{ $expense->expense_date->format('d/m/Y') }}</td>
                        <td>
                            {{ $expense->conceptLabel() }}
                            @if ($expense->description && $expense->description !== $expense->concept?->name)
                                <span class="cell-sub">{{ $expense->description }}</span>
                            @endif
                        </td>
                        <td class="num strong"><x-money :value="$expense->amount" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="3" title="Sin gastos">No hay pagos en este período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
</div>

<section class="card card-flush">
    <div class="card-header"><h2>Gastos registrados</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Concepto</th>
                <th>Categoría</th>
                <th>Detalle</th>
                <th>Referencia</th>
                <th class="num">Monto pagado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($expenses as $expense)
                <tr>
                    <td class="nowrap">{{ $expense->expense_date->format('d/m/Y') }}</td>
                    <td>
                        @if ($expense->concept)
                            {{ $expense->concept->name }}
                        @else
                            <x-badge tone="warn">Sin concepto</x-badge>
                        @endif
                    </td>
                    <td>{{ $expense->category?->name }}</td>
                    <td>{{ $expense->description !== $expense->concept?->name ? $expense->description : '—' }}</td>
                    <td>{{ $expense->reference ?: '—' }}</td>
                    <td class="num"><x-money :value="$expense->amount" /></td>
                    <td class="actions-cell"><a class="btn btn-sm btn-ghost" href="{{ route('costs.expenses.edit', $expense) }}">Editar</a></td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin gastos registrados">Registra uno con “Nuevo gasto”.</x-empty>
            @endforelse
        </tbody>
        @if ($grandCount > 0)
            <tfoot>
                <tr>
                    <td colspan="5">Total <span class="muted small">({{ $grandCount }} gastos{{ $expenses->hasPages() ? ', todas las páginas' : '' }})</span></td>
                    <td class="num"><x-money :value="$grandTotal" /></td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
    @if ($expenses->hasPages())
        <div class="card-footer">{{ $expenses->links() }}</div>
    @endif
</section>
@endsection
