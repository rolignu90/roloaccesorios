<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\Tools\Concerns\ScopesSales;
use App\Models\Customer;
use App\Models\Sale;

class FindSalesTool extends Tool
{
    use ScopesSales;

    public function name(): string
    {
        return 'find_sales';
    }

    public function description(): string
    {
        return 'Busca ventas por teléfono (lo más confiable: hay muchos nombres repetidos), número de venta, nombre del cliente, estado, vendedor o fechas. Devuelve estado del CRM, estado del courier, guía y productos.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'phone' => ['type' => 'string'],
                'number' => ['type' => 'string', 'description' => 'Por ejemplo O-20261213-0001.'],
                'customer' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => array_keys(Sale::STATUS_LABELS)],
                'seller' => ['type' => 'string'],
                'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
            ],
        ];
    }

    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:40'],
            'number' => ['nullable', 'string', 'max:40'],
            'customer' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(Sale::STATUS_LABELS))],
            'seller' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function permission(): string
    {
        return 'sales.view_all';
    }

    public function allowed(ToolContext $ctx): bool
    {
        return $ctx->canAny('sales.view_all', 'sales.create');
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $phone = Customer::normalizePhone($args['phone'] ?? null);
        $sellerId = ! empty($args['seller']) ? $this->sellerByReference($args['seller'])->id : null;

        $query = $this->scopeVisible(Sale::query(), $ctx)
            ->with(['customer', 'seller', 'items.product'])
            ->when($phone, fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('phone', 'like', '%'.$phone.'%')))
            ->when(! empty($args['number']), fn ($q) => $q->where('number', 'like', '%'.strtoupper(trim($args['number'])).'%'))
            ->when(! empty($args['customer']), fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('name', 'like', '%'.trim($args['customer']).'%')))
            ->when(! empty($args['status']), fn ($q) => $q->where('status', $args['status']))
            ->when($sellerId, fn ($q) => $q->where('seller_id', $sellerId))
            ->when(! empty($args['from']), fn ($q) => $q->where('sold_at', '>=', $args['from'].' 00:00:00'))
            ->when(! empty($args['to']), fn ($q) => $q->where('sold_at', '<=', $args['to'].' 23:59:59'))
            ->orderByDesc('sold_at')
            ->orderByDesc('id');

        $sales = $query->limit((int) ($args['limit'] ?? 20))->get();

        return [
            'count' => $sales->count(),
            'sales' => $sales->map(fn (Sale $sale) => $this->saleRow($sale))->all(),
        ];
    }
}
