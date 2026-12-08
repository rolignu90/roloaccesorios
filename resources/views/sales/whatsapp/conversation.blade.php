@extends('layouts.app')

@section('title', 'Chat WhatsApp')

@section('content')
<div class="topbar">
    <div>
        <h1>{{ $latest->contact_name ?: 'Conversación' }}</h1>
        <p class="muted">{{ $latest->localPhone() ?: $conversation }} · no se envían respuestas desde aquí</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('sales.whatsapp.inbox') }}">Bandeja</a>
</div>

<div class="card" style="margin-bottom:1rem">
    @foreach ($messages as $message)
        <div style="margin-bottom:.85rem;{{ $message->direction === 'outbound' ? 'opacity:.7' : '' }}">
            <div class="muted">
                {{ $message->received_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                · {{ $message->direction === 'outbound' ? 'Tú' : ($message->contact_name ?: 'Contacto') }}
                · {{ $message->type }}
            </div>
            <div>{{ $message->body ?: '['.$message->type.']' }}</div>
        </div>
    @endforeach
</div>

<div class="card">
    <form method="POST" action="{{ route('sales.whatsapp.inbox.import', $conversation) }}">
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
            <label for="text">Texto a revisar</label>
            <textarea id="text" name="text" rows="12">{{ old('text', $text) }}</textarea>
            <p class="muted">Revisa y edita antes de crear ventas. Mismo flujo que pegar WhatsApp.</p>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Revisar pedido</button>
        </div>
    </form>
</div>
@endsection
