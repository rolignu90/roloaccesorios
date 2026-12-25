@extends('layouts.app')

@section('title', $store['nombre'].' · Tiendas Express')

@php
    $date = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d/m/Y H:i') : '—';
    $statusLabels = ['pending' => 'Pendiente', 'sent' => 'En Express', 'failed' => 'Error'];
@endphp

@section('content')
<x-page-header :title="$store['nombre']" subtitle="Usuario de tienda: {{ $store['tienda'] }}" :back="route('settings.express-stores.index')" back-label="Tiendas Express" />

@if (session('new_password'))
    <div class="card">
        <x-field label="Contraseña nueva" for="new-password" hint="Dásela al usuario. No se vuelve a mostrar; puede cambiarla después." class="mb-0">
            <div class="grid-2">
                <input id="new-password" type="text" class="mono" value="{{ session('new_password') }}" readonly onclick="this.select()">
                <div>
                    <button type="button" class="btn" onclick="navigator.clipboard.writeText(document.getElementById('new-password').value); this.textContent='Copiado'">Copiar</button>
                </div>
            </div>
        </x-field>
    </div>
@endif

<div class="card">
    <h2>Conectar IA</h2>
    <x-field label="URL del MCP" for="mcp-url" hint="La misma para Claude y ChatGPT. Al conectar pide entrar con la tienda y usuario, y autorizar.">
        <div class="grid-2">
            <input id="mcp-url" type="text" class="mono" value="{{ $store['mcp_url'] }}" readonly onclick="this.select()">
            <div>
                <button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('mcp-url').value); this.textContent='Copiado'">Copiar</button>
            </div>
        </div>
    </x-field>
    <form method="POST" action="{{ route('settings.express-stores.support', $store['id']) }}" target="_blank">
        @csrf
        <button type="submit" class="btn">Entrar como la tienda</button>
        <span class="field-hint">Abre el conector con la sesión de {{ $store['dueno']['usuario'] ?? 'la tienda' }} para revisar Mi Express o autorizar Claude/ChatGPT. Enlace de un solo uso.</span>
    </form>
</div>

<div class="card">
    <dl class="dl-stack">
        <div><dt>Express</dt><dd>@include('settings.express-stores.partials.express-badge', ['estado' => $store['express_estado']])</dd></div>
        <div><dt>Verificada</dt><dd>{{ $date($store['express_verificada']) }}</dd></div>
        <div><dt>Envíos</dt><dd>{{ $store['enviados'] }} en Express de {{ $store['envios'] }}</dd></div>
        <div><dt>Registrada</dt><dd>{{ $date($store['creada']) }}</dd></div>
    </dl>
    @if ($store['express_error'])
        <p class="mb-0"><x-badge tone="danger">Último error</x-badge> {{ $store['express_error'] }}</p>
    @endif
</div>

<div class="card">
    <h2>Configuración</h2>
    <form method="POST" action="{{ route('settings.express-stores.update', $store['id']) }}">
        @csrf
        @method('PUT')
        <div class="grid-2">
            <x-field label="Nombre de la tienda" for="nombre" required>
                <input id="nombre" type="text" name="nombre" value="{{ old('nombre', $store['nombre']) }}" maxlength="120" required>
            </x-field>
            <x-field label="Correo de Express" for="express_email" hint="Déjalo vacío para quitar el acceso a Express.">
                <input id="express_email" type="email" name="express_email" value="{{ old('express_email', $store['express_email']) }}" maxlength="190" autocomplete="off">
            </x-field>
            <x-field label="Contraseña de Express" for="express_password"
                     :hint="$store['tiene_password'] ? 'Guardada. Déjala vacía para no cambiarla.' : 'No hay contraseña guardada.'">
                <input id="express_password" type="password" name="express_password" maxlength="190" autocomplete="new-password">
            </x-field>
            <x-field label="Agencia de origen" for="origin_agency_id">
                <select id="origin_agency_id" name="origin_agency_id">
                    <option value="">— Sin agencia —</option>
                    @foreach ($store['opciones']['agencias'] as $agency)
                        <option value="{{ $agency['id'] }}" @selected((string) old('origin_agency_id', $store['origin_agency_id']) === (string) $agency['id'])>{{ $agency['nombre'] }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Tipo de entrega por defecto" for="default_delivery_type">
                <select id="default_delivery_type" name="default_delivery_type">
                    @foreach ($store['opciones']['tipos_entrega'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('default_delivery_type', $store['default_delivery_type']) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-field>
        </div>
        <x-field label="Instrucciones para la IA" for="ai_instructions" hint="Reglas propias de la tienda. Tienen prioridad sobre las generales.">
            <textarea id="ai_instructions" name="ai_instructions" rows="4" maxlength="3000">{{ old('ai_instructions', $store['ai_instructions']) }}</textarea>
        </x-field>
        <div class="cluster">
            <button type="submit" class="btn">Guardar</button>
            <button type="submit" name="probar" value="1" class="btn btn-secondary">Guardar y probar Express</button>
        </div>
    </form>
    @if ($store['express_email'] || $store['tiene_password'])
        <form method="POST" action="{{ route('settings.express-stores.clear-credentials', $store['id']) }}" class="mt-3"
              onsubmit="return confirm('¿Borrar el correo y la contraseña de Express de esta tienda? No podrá enviar pedidos hasta que los vuelva a poner.')">
            @csrf
            <button type="submit" class="btn btn-sm btn-danger-outline">Borrar credenciales de Express</button>
        </form>
    @endif
</div>

<div class="card card-flush">
    <div class="card-header"><h2>Usuarios</h2></div>
    <x-table>
        <thead><tr><th>Nombre</th><th>Usuario</th><th>Rol</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
            @foreach ($store['lista_usuarios'] as $user)
                <tr>
                    <td>{{ $user['nombre'] }}</td>
                    <td class="mono">{{ $user['usuario'] }}</td>
                    <td>{{ $user['dueno'] ? 'Dueño' : 'Usuario' }}</td>
                    <td class="actions-cell">
                        <form method="POST" action="{{ route('settings.express-stores.reset-password', [$store['id'], $user['id']]) }}"
                              onsubmit="return confirm(@js('¿Generar una contraseña nueva para '.$user['usuario'].'? La actual deja de funcionar.'))">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-secondary">Nueva contraseña</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
</div>

<div class="card card-flush">
    <div class="card-header"><h2>Apps conectadas</h2></div>
    <x-table>
        <thead><tr><th>App</th><th>Usuario</th><th>Conectada</th><th>Último uso</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
            @forelse ($store['apps'] as $app)
                <tr>
                    <td>{{ $app['nombre'] }}</td>
                    <td class="mono">{{ $app['usuario'] }}</td>
                    <td>{{ $date($app['conectada']) }}</td>
                    <td>{{ $date($app['ultimo_uso']) }}</td>
                    <td class="actions-cell">
                        <form method="POST" action="{{ route('settings.express-stores.revoke-app', [$store['id'], $app['id']]) }}" onsubmit="return confirm('¿Desconectar esta app?')">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-danger-outline">Desconectar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="5" title="Sin apps conectadas">La tienda aún no conecta Claude ni ChatGPT.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>

<div class="card card-flush" id="envios">
    <div class="card-header"><h2>Envíos</h2><span class="muted">{{ $shipments->total() }} en total</span></div>
    <form method="GET" action="{{ route('settings.express-stores.show', $store['id']) }}#envios" class="card-body" role="search" aria-label="Buscar envíos">
        <div class="filters">
            <x-field label="Buscar" for="buscar" class="filter-wide" hint="Referencia, cliente, teléfono, guía, municipio, producto o dirección.">
                <input id="buscar" type="search" name="buscar" value="{{ $filters['buscar'] ?? '' }}" maxlength="100">
            </x-field>
            <x-field label="Estado" for="estado">
                <select id="estado" name="estado" data-no-search>
                    <option value="">Todos</option>
                    @foreach ($statusLabels as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['estado'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-field>
            <div class="filters-actions">
                <button class="btn" type="submit">Buscar</button>
                @if (! empty($filters['buscar']) || ! empty($filters['estado']))
                    <a class="btn btn-secondary" href="{{ route('settings.express-stores.show', $store['id']) }}#envios">Limpiar</a>
                @endif
            </div>
        </div>
    </form>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Cliente</th>
                <th>Destino</th>
                <th>Descripción</th>
                <th class="num">Cobro</th>
                <th>Estado</th>
                <th>Guía</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($shipments as $shipment)
                <tr>
                    <td>
                        {{ $date($shipment['enviado'] ?? $shipment['creado']) }}
                        <span class="cell-sub mono">{{ $shipment['referencia'] }}</span>
                    </td>
                    <td>
                        {{ $shipment['destinatario'] }}
                        <span class="cell-sub mono">{{ $shipment['telefono'] }}</span>
                    </td>
                    <td>
                        {{ $shipment['municipio'] }}, {{ $shipment['departamento'] }}
                        <span class="cell-sub">{{ $shipment['direccion'] }}@if ($shipment['punto_referencia']) · {{ $shipment['punto_referencia'] }}@endif</span>
                        <span class="cell-sub">{{ $shipment['tipo_entrega'] }}@if ($shipment['agencia_destino']) · {{ $shipment['agencia_destino'] }}@endif</span>
                    </td>
                    <td>
                        {{ $shipment['descripcion'] }}
                        @if ($shipment['notas']) <span class="cell-sub">Notas: {{ $shipment['notas'] }}</span> @endif
                    </td>
                    <td class="num"><x-money :value="$shipment['cobro']" /></td>
                    <td>
                        <x-badge :tone="match ($shipment['estado']) { 'sent' => 'ok', 'failed' => 'danger', default => 'warn' }">{{ $statusLabels[$shipment['estado']] ?? $shipment['estado'] }}</x-badge>
                        @if ($shipment['estado_express']) <span class="cell-sub">{{ $shipment['estado_express'] }}</span> @endif
                        @if ($shipment['error']) <span class="cell-sub">{{ $shipment['error'] }}</span> @endif
                    </td>
                    <td class="mono">
                        @if ($shipment['guia'] && $shipment['rastreo'] && preg_match('#^https://#i', $shipment['rastreo']))
                            <a href="{{ $shipment['rastreo'] }}" target="_blank" rel="noopener">{{ $shipment['guia'] }}</a>
                        @else
                            {{ $shipment['guia'] ?: '—' }}
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty :colspan="7" :title="! empty($filters['buscar']) || ! empty($filters['estado']) ? 'Sin resultados' : 'Sin envíos'">
                    {{ ! empty($filters['buscar']) || ! empty($filters['estado']) ? 'Prueba con otra búsqueda.' : 'Todavía no ha mandado pedidos.' }}
                </x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($shipments->hasPages())
        <div class="card-footer m-0">{{ $shipments->links() }}</div>
    @endif
</div>

<div class="card">
    <h2>Eliminar tienda</h2>
    <p>Borra la tienda, sus usuarios, envíos guardados y apps conectadas en el conector. Los pedidos que ya están en Express no se tocan. No se puede deshacer.</p>
    <form method="POST" action="{{ route('settings.express-stores.destroy', $store['id']) }}"
          onsubmit="return confirm(@js('¿Eliminar '.$store['nombre'].' para siempre?'))">
        @csrf
        @method('DELETE')
        <div class="grid-2">
            <x-field label="Escribe {{ $store['tienda'] }} para confirmar" for="confirmar" class="mb-0">
                <input id="confirmar" type="text" name="confirmar" autocomplete="off" required>
            </x-field>
            <div class="cluster" style="align-items: flex-end">
                <button type="submit" class="btn btn-danger">Eliminar tienda</button>
            </div>
        </div>
    </form>
</div>
@endsection
