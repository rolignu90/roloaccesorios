@extends('layouts.app')

@section('title', 'Invitaciones Express')

@section('content')
<x-page-header title="Invitaciones Express" subtitle="Enlaces de un solo uso para que otra tienda cree su cuenta en el conector de Express ({{ $conectorUrl }})." />

@if (session('invitation_link'))
    <div class="card">
        <x-field label="Enlace de invitación" for="invitation-link" hint="Mándaselo a la tienda. Sirve para registrar una sola tienda." class="mb-0">
            <div class="grid-2">
                <input id="invitation-link" type="text" value="{{ session('invitation_link') }}" readonly onclick="this.select()">
                <div>
                    <button type="button" class="btn" onclick="navigator.clipboard.writeText(document.getElementById('invitation-link').value); this.textContent='Copiado'">Copiar</button>
                    <a class="btn btn-secondary" target="_blank" rel="noopener"
                       href="https://wa.me/?text={{ rawurlencode('Te invito a conectar tu Express con IA. Crea tu cuenta aquí: '.session('invitation_link')) }}">WhatsApp</a>
                </div>
            </div>
        </x-field>
    </div>
@endif

<div class="card">
    <form method="POST" action="{{ route('settings.express-invitations.store') }}">
        @csrf
        <div class="grid-2">
            <x-field label="Para quién" for="nota" hint="Solo para tu referencia, ej. Tienda de Ana.">
                <input id="nota" type="text" name="nota" value="{{ old('nota') }}" maxlength="120">
            </x-field>
            <x-field label="Vence en (días)" for="dias">
                <input id="dias" type="number" name="dias" value="{{ old('dias', 7) }}" min="1" max="30" required>
            </x-field>
        </div>
        <button type="submit" class="btn" @disabled($error && ! $invitations)>Crear invitación</button>
    </form>
</div>

@if ($error)
    <div class="card"><x-badge tone="danger">No se pudo consultar el conector</x-badge> {{ $error }}</div>
@endif

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>#</th>
                <th>Para quién</th>
                <th>Estado</th>
                <th>Vence</th>
                <th>Creada</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invitations as $invitation)
                <tr @class(['row-muted' => in_array($invitation['estado'], ['anulada', 'vencida'], true)])>
                    <td class="mono">{{ $invitation['id'] }}</td>
                    <td>{{ $invitation['nota'] ?: '—' }}</td>
                    <td>
                        @switch($invitation['estado'])
                            @case('pendiente') <x-badge tone="warn">Pendiente</x-badge> @break
                            @case('usada') <x-badge tone="ok">Usada</x-badge> <span class="cell-sub">{{ $invitation['tienda'] }}</span> @break
                            @case('anulada') <x-badge tone="neutral">Anulada</x-badge> @break
                            @default <x-badge tone="neutral">Vencida</x-badge>
                        @endswitch
                    </td>
                    <td>{{ \Illuminate\Support\Carbon::parse($invitation['vence'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($invitation['creada'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                    <td class="actions-cell">
                        @if ($invitation['estado'] === 'pendiente')
                            <form method="POST" action="{{ route('settings.express-invitations.revoke', $invitation['id']) }}" onsubmit="return confirm('¿Anular esta invitación?')">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-secondary">Anular</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Aún no hay invitaciones">Crea una para invitar a otra tienda.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
@endsection
