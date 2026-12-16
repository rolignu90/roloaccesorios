@php $selectedStores = collect(old('store_ids', $user->exists ? $user->stores->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all(); @endphp
<section class="form-section">
    <h2 class="form-section-title">Acceso</h2>
    <div class="grid-2">
        <x-field label="Nombre" for="name" required>
            <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" maxlength="120" required>
        </x-field>
        <x-field label="Usuario" for="username" required>
            <input id="username" type="text" name="username" value="{{ old('username', $user->username) }}" maxlength="50" autocapitalize="none" autocomplete="off" required placeholder="ej. marve">
        </x-field>
    </div>
    <div class="grid-2">
        <x-field label="Correo (opcional)" for="email" class="mb-0">
            <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255">
        </x-field>
        <x-field :label="$user->exists ? 'Restablecer contraseña' : 'Contraseña inicial'" for="password" hint="Se le pedirá cambiarla al iniciar sesión." class="mb-0">
            <input id="password" type="text" name="password" autocomplete="new-password" minlength="8" placeholder="{{ $user->exists ? 'Dejar vacío para no cambiar' : 'Vacío = se genera una temporal' }}">
        </x-field>
    </div>
</section>

<section class="form-section">
    <h2 class="form-section-title">Rol y vendedor</h2>
    <div class="grid-2">
        <x-field label="Rol" for="role_id" required class="mb-0">
            <select id="role_id" name="role_id" required data-no-search>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}" @selected((string) old('role_id', $user->role_id) === (string) $role->id)>{{ $role->name }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Vendedor vinculado" for="seller_id" hint="Sus ventas salen a nombre de este vendedor y será el cajero al abrir caja." class="mb-0">
            <select id="seller_id" name="seller_id">
                <option value="">— Ninguno —</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((string) old('seller_id', $user->seller_id) === (string) $seller->id)>{{ $seller->name }} ({{ $seller->sale_prefix }})</option>
                @endforeach
            </select>
        </x-field>
    </div>
</section>

<section class="form-section" role="group" aria-labelledby="user-stores-title">
    <h2 class="form-section-title" id="user-stores-title">Tiendas donde puede vender / operar caja</h2>
    <div class="cluster">
        @forelse ($stores as $store)
            <label class="check mb-0">
                <input type="checkbox" name="store_ids[]" value="{{ $store->id }}" @checked(in_array($store->id, $selectedStores, true))>
                {{ $store->name }}@unless ($store->is_active) <span class="muted">(inactiva)</span>@endunless
            </label>
        @empty
            <span class="muted">No hay tiendas.</span>
        @endforelse
    </div>
    <span class="field-hint">Roles con "Ver y operar cajas de todas las tiendas" no necesitan asignación.</span>
</section>

<section class="form-section">
    <h2 class="form-section-title">Estado</h2>
    <div class="cluster">
        <input type="hidden" name="is_active" value="0">
        <label class="check">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))>
            Usuario activo
        </label>
        @if ($user->exists && $user->pos_pin)
            <label class="check">
                <input type="checkbox" name="reset_pin" value="1">
                Eliminar su PIN de caja
            </label>
        @endif
    </div>
</section>
