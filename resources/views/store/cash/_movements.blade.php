<x-table class="table-compact">
    <thead>
        <tr><th>Hora</th><th>Tipo</th><th>Motivo</th><th>Usuario</th><th class="num">Monto</th></tr>
    </thead>
    <tbody>
        @forelse ($movements as $movement)
            <tr>
                <td class="nowrap">
                    {{ $movement->occurred_at?->format('d/m/Y') }}
                    <span class="cell-sub">{{ $movement->occurred_at?->format('H:i') }}</span>
                </td>
                <td><x-badge :tone="$movement->type === 'in' ? 'ok' : 'warn'">{{ $movement->typeLabel() }}</x-badge></td>
                <td>{{ $movement->reason }}</td>
                <td>{{ $movement->user?->name ?? '—' }}</td>
                <td class="num">
                    <span @class(['money', 'text-ok' => $movement->type === 'in', 'text-warn' => $movement->type !== 'in'])>{{ $movement->type === 'in' ? '+' : '−' }}{{ money($movement->amount) }}</span>
                </td>
            </tr>
        @empty
            <x-empty :colspan="5" title="Sin movimientos" />
        @endforelse
    </tbody>
</x-table>
