@switch($estado)
    @case('verificada') <x-badge tone="ok">Conectada</x-badge> @break
    @case('con_error') <x-badge tone="danger">Con error</x-badge> @break
    @default <x-badge tone="neutral">Sin configurar</x-badge>
@endswitch
