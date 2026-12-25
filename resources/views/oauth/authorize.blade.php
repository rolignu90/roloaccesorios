@extends('layouts.app')

@section('title', 'Conectar IA')

@section('content')
<x-page-header title="Conectar una IA al CRM" />

<div class="card oauth-card">
    @if ($allowed)
        <p class="m-0"><strong>{{ $client->name ?: 'Una aplicación' }}</strong> quiere conectarse al CRM con tu usuario <strong>{{ auth()->user()->username }}</strong>.</p>
        <ul class="oauth-list">
            <li>Podrá consultar productos, stock y ventas según tus permisos.</li>
            <li>Podrá preparar cambios (productos, stock, pedidos, entregas), pero cada uno te pide confirmación antes de guardarse.</li>
            <li>No puede borrar ni anular nada.</li>
            <li>Puedes revocar el acceso cuando quieras en Asistente IA → Apps conectadas.</li>
        </ul>
        <p class="small muted m-0">Volverá a: {{ parse_url($params['redirect_uri'] ?? '', PHP_URL_HOST) }}</p>
        <form method="POST" action="{{ route('oauth.approve') }}" class="cluster">
            @csrf
            @foreach ($params as $key => $value)
                @if (is_string($value))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <button class="btn" type="submit" name="decision" value="approve">Autorizar</button>
            <button class="btn btn-ghost" type="submit" name="decision" value="deny">Cancelar</button>
        </form>
    @else
        <x-alert tone="warn">Tu usuario no tiene el permiso «Asistente IA». Pídele a un administrador que se lo agregue a tu rol.</x-alert>
        <form method="POST" action="{{ route('oauth.approve') }}">
            @csrf
            @foreach ($params as $key => $value)
                @if (is_string($value))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <button class="btn btn-secondary" type="submit" name="decision" value="deny">Volver a la app</button>
        </form>
    @endif
</div>
@endsection
