<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Models\Supplier;

class ListSuppliersTool extends Tool
{
    public function name(): string
    {
        return 'list_suppliers';
    }

    public function description(): string
    {
        return 'Lista proveedores (id, código, nombre). Úsala para saber el nombre exacto antes de crear un producto o registrar stock.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['query' => ['type' => 'string', 'description' => 'Parte del nombre. Vacío = todos.']],
        ];
    }

    public function rules(): array
    {
        return ['query' => ['nullable', 'string', 'max:100']];
    }

    public function permission(): string
    {
        return 'inventory.view';
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $term = trim((string) ($args['query'] ?? ''));

        $suppliers = Supplier::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($inner) => $inner->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')))
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'code', 'name', 'is_active']);

        return [
            'count' => $suppliers->count(),
            'suppliers' => $suppliers->map(fn (Supplier $s) => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'is_active' => (bool) $s->is_active,
            ])->all(),
        ];
    }
}
