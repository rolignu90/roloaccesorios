@extends('layouts.app')

@section('title', 'Chat WhatsApp')

@section('content')
<x-page-header :title="$latest->contact_name ?: 'Conversación'" :subtitle="($latest->localPhone() ?: $conversation).' · no se envían respuestas desde aquí'">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.whatsapp.inbox') }}">Bandeja</a>
    </x-slot:actions>
</x-page-header>

<div class="grid-main-side">
    <section class="card" aria-labelledby="wa-messages-title">
        <div class="card-header"><h2 id="wa-messages-title">Mensajes</h2></div>
        <div class="stack">
            @foreach ($messages as $message)
                <article @class(['faint' => $message->direction === 'outbound'])>
                    <span class="cell-sub">
                        {{ $message->received_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                        · <strong>{{ $message->direction === 'outbound' ? 'Tú' : ($message->contact_name ?: 'Contacto') }}</strong>
                        · {{ $message->type }}
                    </span>
                    <div>{{ $message->body ?: '['.$message->type.']' }}</div>
                </article>
            @endforeach
        </div>
    </section>

    <section class="card sticky-side" aria-labelledby="wa-import-title">
        <div class="card-header"><h2 id="wa-import-title">Crear venta desde el chat</h2></div>
        <form method="POST" action="{{ route('sales.whatsapp.inbox.import', $conversation) }}">
            @csrf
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
            <x-field label="Texto a revisar" for="text" hint="Revisa y edita antes de crear ventas. Mismo flujo que pegar WhatsApp.">
                <textarea id="text" name="text" rows="12">{{ old('text', $text) }}</textarea>
            </x-field>
            <div class="form-actions">
                <button class="btn" type="submit">Revisar pedido</button>
            </div>
        </form>
    </section>
</div>
@endsection
