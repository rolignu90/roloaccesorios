@extends('layouts.app')

@section('title', 'Bandeja WhatsApp')

@section('content')
<div class="topbar">
    <div>
        <h1>Bandeja WhatsApp</h1>
        <p class="muted">Mensajes de la Cloud API oficial. No se crean ventas solas ni se envía a T&amp;T.</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('sales.whatsapp.create') }}">Pegar chat</a>
</div>

@if (! $configured)
    <div class="card" style="margin-bottom:1rem">
        <strong>Falta configurar Meta</strong>
        <p class="muted" style="margin:.5rem 0 0">Webhook: <code>{{ url('/api/whatsapp/webhook') }}</code>. Guía: <code>docs/whatsapp-cloud-api.md</code>.</p>
    </div>
@endif

<div class="card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Contacto</th>
                    <th>Teléfono</th>
                    <th>Último mensaje</th>
                    <th>Msgs</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($conversations as $row)
                    <tr>
                        <td>{{ $row->contact_name ?: '—' }}</td>
                        <td>{{ $row->localPhone() ?: $row->wa_from ?: $row->conversation_key }}</td>
                        <td>
                            <div>{{ $row->received_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
                            <div class="muted">{{ \Illuminate\Support\Str::limit($row->body ?: '['.$row->type.']', 80) }}</div>
                        </td>
                        <td>{{ $counts[$row->conversation_key] ?? 0 }}</td>
                        <td><a href="{{ route('sales.whatsapp.inbox.show', $row->conversation_key) }}">Abrir</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="muted">Todavía no llega ningún mensaje. Cuando Meta verifique el webhook, aparecen aquí.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
