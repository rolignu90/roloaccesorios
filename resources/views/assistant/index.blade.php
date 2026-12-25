@extends('layouts.app')

@section('title', 'Asistente IA')

@section('content')
<x-page-header title="Asistente IA" subtitle="Pídele crear o editar productos, ingresar stock, subir pedidos de WhatsApp, marcar entregas o devoluciones y consultar ventas. Antes de guardar algo te muestra un resumen y espera tu confirmación.">
    <x-slot:actions>
        @if ($entries !== [])
            <form method="POST" action="{{ route('assistant.reset') }}">
                @csrf
                <button class="btn btn-secondary" type="submit">Conversación nueva</button>
            </form>
        @endif
    </x-slot:actions>
</x-page-header>

@unless ($configured)
    <x-alert tone="warn">
        El asistente no está configurado. Hay que definir <span class="mono">AI_API_KEY</span> y <span class="mono">AI_MODEL</span>
        (y <span class="mono">AI_BASE_URL</span> si no es xAI) en el <span class="mono">.env</span> del servidor. Ver <span class="mono">docs/AI.md</span>.
    </x-alert>
@endunless

<div class="card chat">
    <div class="chat-log" id="chat-log">
        @forelse ($entries as $entry)
            @if ($entry['kind'] === 'user')
                <div class="chat-msg chat-msg-user">{!! nl2br(e($entry['text'])) !!}</div>
            @elseif ($entry['kind'] === 'assistant')
                <div class="chat-msg chat-msg-ai">{!! $entry['html'] !!}</div>
            @elseif ($entry['kind'] === 'error')
                <x-alert tone="danger">{!! $entry['html'] !!}</x-alert>
            @elseif ($entry['kind'] === 'action')
                @php
                    $action = $entry['action'];
                    $status = $action?->status;
                    $isOpen = $action && $status === \App\Models\AgentAction::STATUS_PENDING && ! $action->isExpired();
                    [$tone, $label] = match (true) {
                        $isOpen => ['warn', 'Esperando tu confirmación'],
                        $status === \App\Models\AgentAction::STATUS_DONE => ['ok', 'Hecho'],
                        $status === \App\Models\AgentAction::STATUS_FAILED => ['danger', 'Falló'],
                        $status === \App\Models\AgentAction::STATUS_RUNNING => ['info', 'En proceso'],
                        default => ['neutral', $status === \App\Models\AgentAction::STATUS_PENDING ? 'Venció' : 'Cancelada'],
                    };
                @endphp
                <div class="chat-action chat-action-{{ $tone }}">
                    <div class="between">
                        <span class="chat-action-label">Acción · {{ str_replace('_', ' ', $entry['meta']['tool'] ?? '') }}</span>
                        <x-badge :tone="$tone">{{ $label }}</x-badge>
                    </div>
                    <p class="m-0">{{ $entry['meta']['summary'] ?? '' }}</p>
                    @if (! empty($entry['meta']['warnings']))
                        <ul class="chat-warnings">
                            @foreach ($entry['meta']['warnings'] as $warning)
                                <li>{{ $warning }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($status === \App\Models\AgentAction::STATUS_FAILED && $action?->error)
                        <p class="m-0 small text-danger">{{ $action->error }}</p>
                    @endif
                    @if ($isOpen)
                        <div class="cluster">
                            <form method="POST" action="{{ route('assistant.confirm', $action) }}" data-chat-busy>
                                @csrf
                                <button class="btn btn-sm" type="submit">Confirmar</button>
                            </form>
                            <form method="POST" action="{{ route('assistant.cancel', $action) }}">
                                @csrf
                                <button class="btn btn-sm btn-ghost" type="submit">Cancelar</button>
                            </form>
                            <span class="small muted">Vence {{ $action->expires_at->format('H:i') }}</span>
                        </div>
                    @endif
                </div>
            @endif
        @empty
            <div class="chat-empty">
                <p class="strong m-0">Ejemplos</p>
                <ul class="m-0">
                    <li>Crea el producto PORT-P-002 «Porta celular metálico» a $9.99, proveedor Importadora X a $3.50, con 10 unidades.</li>
                    <li>Entraron 24 unidades de PROY-CR-002 a $1.80.</li>
                    <li>Sube estos pedidos de Fatima: (pega el texto del chat)</li>
                    <li>Marca entregadas las ventas del teléfono 7007 1911.</li>
                    <li>¿Cuánto vendimos este mes por vendedor y cuál fue el margen real?</li>
                </ul>
            </div>
        @endforelse
        <span id="fin"></span>
    </div>

    <form class="chat-form" method="POST" action="{{ route('assistant.send') }}" data-chat-busy>
        @csrf
        <label for="chat-message" class="sr-only">Mensaje</label>
        <textarea id="chat-message" name="message" rows="3" required maxlength="20000"
            placeholder="Escribe o pega aquí… (Enter envía, Shift+Enter nueva línea)" @disabled(! $configured)>{{ old('message') }}</textarea>
        <div class="between">
            <span class="small muted">{{ $model ? 'Modelo: '.$model : '' }}</span>
            <button class="btn" type="submit" @disabled(! $configured)>Enviar</button>
        </div>
    </form>
</div>

<div class="card card-flush mt-4">
    <div class="card-header"><h2>Apps conectadas</h2></div>
    <x-table class="table-compact">
        <thead><tr><th>App</th><th>Conectada</th><th>Último uso</th><th></th></tr></thead>
        <tbody>
            @forelse ($connections as $connection)
                <tr>
                    <td>{{ $connection->client?->name ?: 'App MCP' }}</td>
                    <td>{{ $connection->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $connection->last_used_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    <td class="actions-cell">
                        <form method="POST" action="{{ route('oauth.revoke', $connection) }}">
                            @csrf
                            <button class="btn btn-sm btn-danger-outline" type="submit">Revocar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="4" title="Sin apps conectadas">Agrega el conector en Claude o ChatGPT con la URL https://ventas.roloaccesorios.com/api/mcp e inicia sesión con tu usuario del CRM.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const log = document.getElementById('chat-log');
    if (log) log.scrollTop = log.scrollHeight;

    const box = document.getElementById('chat-message');
    box?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            if (box.value.trim() !== '') box.form.requestSubmit();
        }
    });

    document.querySelectorAll('form[data-chat-busy]').forEach((form) => {
        form.addEventListener('submit', () => {
            form.querySelectorAll('button[type=submit]').forEach((b) => {
                b.disabled = true;
                b.textContent = 'Pensando…';
            });
            if (box && form.contains(box)) box.readOnly = true;
        });
    });
})();
</script>
@endpush
