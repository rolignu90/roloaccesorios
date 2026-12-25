<form method="POST" action="{{ route('settings.online-store.categories.toggle', $category) }}" class="m-0">
    @csrf
    @method('PATCH')
    <button class="switch" type="submit" role="switch" aria-checked="{{ $category->is_active ? 'true' : 'false' }}" aria-label="Mostrar {{ $category->name }} en la tienda">
        <span class="switch-track" aria-hidden="true"></span>
        {{ $category->is_active ? 'Visible' : 'Oculta' }}
    </button>
</form>
