@extends('layouts.app')

@section('title', 'Mi cuenta')

@section('content')
<x-page-header title="Mi cuenta">
    <p class="page-header-sub">
        {{ $user->name }} · usuario <strong>{{ $user->username }}</strong> · {{ $user->role?->name ?? 'Sin rol' }}
        @if ($user->seller) · Vendedor: {{ $user->seller->name }} ({{ $user->seller->sale_prefix }})@endif
        @if ($user->stores->isNotEmpty()) · Tiendas: {{ $user->stores->pluck('name')->join(', ') }}@endif
    </p>
</x-page-header>

@if ($user->must_change_password)
    <x-alert tone="warn">Es tu primer ingreso o un administrador restableció tu contraseña. Elige una nueva para continuar.</x-alert>
@endif

<div class="grid-2">
    <section class="card m-0" aria-labelledby="account-password-title">
        <div class="card-header"><h2 id="account-password-title">Cambiar contraseña</h2></div>
        <form method="POST" action="{{ route('account.password') }}">
            @csrf
            @method('PUT')
            {{-- Plain field, not x-field: the PIN form also posts current_password, so an automatic error here would show under the wrong card. --}}
            <div class="field">
                <label for="current_password">Contraseña actual</label>
                <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
            </div>
            <x-field label="Nueva contraseña" for="password" hint="Mínimo 8 caracteres.">
                <input id="password" type="password" name="password" autocomplete="new-password" required>
            </x-field>
            <x-field label="Confirmar nueva contraseña" for="password_confirmation" class="mb-0">
                <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
            </x-field>
            <div class="form-actions">
                <button class="btn" type="submit">Guardar contraseña</button>
            </div>
        </form>
    </section>

    @unless ($user->must_change_password)
        <section class="card m-0" aria-labelledby="account-pin-title">
            <div class="card-header">
                <h2 id="account-pin-title">PIN de caja</h2>
                @if ($user->pos_pin)
                    <x-badge tone="ok">Configurado</x-badge>
                @else
                    <x-badge tone="neutral">Sin PIN</x-badge>
                @endif
            </div>
            <p class="muted small">Sirve para cambiar de cajero rápido en el punto de venta sin cerrar sesión. 4 a 6 dígitos, distinto al de los demás.</p>
            <form method="POST" action="{{ route('account.pin') }}">
                @csrf
                @method('PUT')
                <div class="grid-2">
                    <x-field label="Nuevo PIN" for="pos_pin" hint="Déjalo vacío para eliminarlo.">
                        <input id="pos_pin" type="password" name="pos_pin" inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off">
                    </x-field>
                    <x-field label="Confirmar PIN" for="pos_pin_confirmation">
                        <input id="pos_pin_confirmation" type="password" name="pos_pin_confirmation" inputmode="numeric" maxlength="6" autocomplete="off">
                    </x-field>
                </div>
                <x-field label="Tu contraseña" for="pin_current_password" class="mb-0">
                    <input id="pin_current_password" type="password" name="current_password" autocomplete="current-password" required>
                </x-field>
                <div class="form-actions">
                    <button class="btn btn-secondary" type="submit">Guardar PIN</button>
                </div>
            </form>
        </section>
    @endunless
</div>
@endsection
