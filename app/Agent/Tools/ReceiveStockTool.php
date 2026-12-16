<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Agent\Tools\Concerns\ResolvesCatalog;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Supplier;
use App\Services\FifoInventoryService;
use Illuminate\Support\Facades\DB;

class ReceiveStockTool extends Tool
{
    use ResolvesCatalog;

    public function __construct(private FifoInventoryService $fifo) {}

    public function name(): string
    {
        return 'receive_stock';
    }

    public function description(): string
    {
        return 'Registra una entrada de stock como lote FIFO. Si no indicas proveedor usa el preferido; si no indicas costo usa el último costo de ese proveedor. Primero cubre las ventas bajo pedido pendientes.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'code' => ['type' => 'string'],
                'quantity' => ['type' => 'integer', 'minimum' => 1],
                'supplier' => ['type' => 'string', 'description' => 'Nombre, código o id. Opcional.'],
                'purchase_price' => ['type' => 'number', 'description' => 'Costo por unidad en USD. Opcional.'],
                'invoice_reference' => ['type' => 'string'],
                'notes' => ['type' => 'string'],
                'received_at' => ['type' => 'string', 'description' => 'Fecha YYYY-MM-DD. Por defecto hoy.'],
            ],
            'required' => ['code', 'quantity'],
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'invoice_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'received_at' => ['nullable', 'date'],
        ];
    }

    public function permission(): string
    {
        return 'stock.manage';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function preview(array $args, ToolContext $ctx): array
    {
        [$product, $supplier, $link, $cost] = $this->resolve($args);
        $stock = $product->stockOnHand();
        $qty = (int) $args['quantity'];
        $pending = $this->fifo->pendingOnDemandQuantity($product->id);

        $summary = "Entrada de {$qty} × {$product->code} «{$product->name}» de {$supplier->name} a ".$this->money($cost)
            ." c/u (total ".$this->money($cost * $qty)."). Stock {$stock} → ".($stock + max(0, $qty - min($qty, $pending))).'.';
        if ($pending > 0) {
            $summary .= ' Cubre primero '.min($qty, $pending).' unidad(es) vendidas bajo pedido.';
        }
        if (! $link) {
            $summary .= ' El proveedor no estaba ligado al producto: se liga con ese costo.';
        }

        return [
            'summary' => $summary,
            'details' => [
                'code' => $product->code,
                'supplier' => $supplier->name,
                'quantity' => $qty,
                'unit_cost' => $cost,
                'stock_before' => $stock,
                'pending_on_demand' => $pending,
            ],
        ];
    }

    public function run(array $args, ToolContext $ctx): array
    {
        [$product, $supplier, $link, $cost] = $this->resolve($args);

        $lot = DB::transaction(function () use ($args, $product, $supplier, $link, $cost) {
            if (! $link) {
                ProductSupplier::query()->create([
                    'product_id' => $product->id,
                    'supplier_id' => $supplier->id,
                    'purchase_price' => $cost,
                    'is_preferred' => ! $product->productSuppliers()->exists(),
                ]);
            }

            return $this->fifo->receiveStock([
                'product_id' => $product->id,
                'supplier_id' => $supplier->id,
                'quantity' => (int) $args['quantity'],
                'purchase_price' => $cost,
                'received_at' => $args['received_at'] ?? now(),
                'invoice_reference' => $args['invoice_reference'] ?? null,
                'notes' => $args['notes'] ?? null,
            ]);
        });

        return [
            'lot' => $lot->lot_number,
            'code' => $product->code,
            'received' => (int) $lot->quantity_received,
            'covered_on_demand' => (int) ($lot->on_demand_covered ?? 0),
            'unit_cost' => round((float) $lot->purchase_price, 2),
            'stock_now' => $product->fresh()->stockOnHand(),
            'url' => $this->productUrl($product),
        ];
    }

    /**
     * @return array{0: Product, 1: Supplier, 2: ProductSupplier|null, 3: float}
     */
    private function resolve(array $args): array
    {
        $product = $this->productByCode($args['code']);
        $product->load('productSuppliers.supplier');

        if (! empty($args['supplier'])) {
            $supplier = $this->supplierByReference($args['supplier']);
        } else {
            $preferred = $product->productSuppliers->sortByDesc('is_preferred')->first();
            if (! $preferred || ! $preferred->supplier) {
                throw new ToolException("{$product->code} no tiene proveedor. Indica de quién es la compra.");
            }
            if ($product->productSuppliers->count() > 1 && ! $product->productSuppliers->contains('is_preferred', true)) {
                throw new ToolException("{$product->code} tiene varios proveedores y ninguno preferido: "
                    .$product->productSuppliers->map(fn ($r) => $r->supplier?->name)->filter()->implode(', ').'. Indica cuál.');
            }
            $supplier = $preferred->supplier;
        }

        $link = $product->productSuppliers->firstWhere('supplier_id', $supplier->id);
        $cost = isset($args['purchase_price']) ? round((float) $args['purchase_price'], 2) : ($link ? round((float) $link->purchase_price, 2) : null);
        if ($cost === null) {
            throw new ToolException("No sé el costo de {$product->code} con {$supplier->name}. Indica purchase_price.");
        }

        return [$product, $supplier, $link, $cost];
    }
}
