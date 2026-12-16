{{-- Consignment status pill: open=info, partial=warn, settled=ok, voided=neutral. Pass ['consignment' => $row]. --}}
@php
    $statusTone = [
        \App\Models\Consignment::STATUS_OPEN => 'info',
        \App\Models\Consignment::STATUS_PARTIAL => 'warn',
        \App\Models\Consignment::STATUS_SETTLED => 'ok',
        \App\Models\Consignment::STATUS_VOIDED => 'neutral',
    ][$consignment->status] ?? 'neutral';
@endphp
<x-badge :tone="$consignment->isVoided() ? 'neutral' : $statusTone">{{ $consignment->statusLabel() }}</x-badge>
