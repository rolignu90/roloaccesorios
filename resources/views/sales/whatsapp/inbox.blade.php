@extends('layouts.app')

@section('title', 'Bandeja WhatsApp')

@section('content')
<x-page-header title="Bandeja WhatsApp" subtitle="Mensajes de la Cloud API oficial. No se crean ventas solas ni se envía a T&T.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.whatsapp.create') }}">Pegar chat</a>
    </x-slot:actions>
</x-page-header>

@if (! $configured)
    <x-alert tone="warn">
        <strong>Falta configurar Meta.</strong>
        Webhook: <code>{{ url('/api/whatsapp/webhook') }}</code>. Guía: <code>docs/whatsapp-cloud-api.md</code>.
    </x-alert>
@endif

<section class="card card-flush" aria-label="Conversaciones">
    <x-table>
        <thead>
            <tr>
                <th>Contacto</th>
                <th>Teléfono</th>
                <th>Último mensaje</th>
                <th class="num">Mensajes</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($conversations as $row)
                <tr>
                    <td><span class="cell-title">{{ $row->contact_name ?: '—' }}</span></td>
                    <td class="tabular nowrap">{{ $row->localPhone() ?: $row->wa_from ?: $row->conversation_key }}</td>
                    <td>
                        <span class="nowrap">{{ $row->received_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</span>
                        <span class="cell-sub">{{ \Illuminate\Support\Str::limit($row->body ?: '['.$row->type.']', 80) }}</span>
                    </td>
                    <td class="num">{{ $counts[$row->conversation_key] ?? 0 }}</td>
                    <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('sales.whatsapp.inbox.show', $row->conversation_key) }}">Abrir</a></td>
                </tr>
            @empty
                <x-empty :colspan="5" title="Sin mensajes">Todavía no llega ningún mensaje. Cuando Meta verifique el webhook, aparecen aquí.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
