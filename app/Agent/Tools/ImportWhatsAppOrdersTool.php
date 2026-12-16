<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Agent\Tools\Concerns\ScopesSales;
use App\Http\Requests\Api\Agent\StoreWhatsAppOrdersRequest;
use App\Models\Combo;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Services\WhatsAppOrderImportService;
use App\Support\WhatsAppGeoCatalog;
use App\Support\WhatsAppProductCatalog;

class ImportWhatsAppOrdersTool extends Tool
{
    use ScopesSales;

    public function __construct(private WhatsAppOrderImportService $import) {}

    public function name(): string
    {
        return 'import_whatsapp_orders';
    }

    public function description(): string
    {
        return 'Crea ventas a partir de pedidos de WhatsApp con las reglas del CRM (Express por defecto, precio de catálogo, FIFO, duplicados, devoluciones previas). '
            .'Cada pedido: customer{name, phone, department, municipality, address}, items[{code o query, quantity}], notes. '
            .'Opcional: has_shipping, shipping_carrier_id (1 Express, 2 Pedro Méndez, 3 El Gordito), shipping_amount, match_total + target_total (total de productos con IVA, sin envío), '
            .'match_prices + items.unit_price_with_vat, authorize_duplicate, authorize_return. No manda nada a Sistrack.';
    }

    public function inputSchema(): array
    {
        $item = [
            'type' => 'object',
            'properties' => [
                'code' => ['type' => 'string', 'description' => 'Código de producto (preferido).'],
                'combo_code' => ['type' => 'string'],
                'query' => ['type' => 'string', 'description' => 'Texto del chat si no sabes el código.'],
                'quantity' => ['type' => 'integer', 'minimum' => 1],
                'unit_price_with_vat' => ['type' => 'number'],
                'notes' => ['type' => 'string'],
            ],
        ];

        return [
            'type' => 'object',
            'properties' => [
                'seller' => ['type' => 'string', 'description' => 'marve, fatima, samantha, osvaldo o id del vendedor.'],
                'orders' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'customer' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => ['type' => 'string'],
                                    'phone' => ['type' => 'string', 'description' => '8 dígitos.'],
                                    'department' => ['type' => 'string'],
                                    'municipality' => ['type' => 'string'],
                                    'address' => ['type' => 'string'],
                                ],
                                'required' => ['name'],
                            ],
                            'items' => ['type' => 'array', 'items' => $item],
                            'notes' => ['type' => 'string'],
                            'payment_method' => ['type' => 'string', 'enum' => ['cash', 'card', 'transfer', 'credit', 'other']],
                            'has_shipping' => ['type' => 'boolean'],
                            'shipping_carrier_id' => ['type' => 'integer'],
                            'shipping_amount' => ['type' => 'number'],
                            'match_total' => ['type' => 'boolean'],
                            'target_total' => ['type' => 'number'],
                            'match_prices' => ['type' => 'boolean'],
                            'walk_in' => ['type' => 'boolean'],
                            'authorize_duplicate' => ['type' => 'boolean'],
                            'authorize_return' => ['type' => 'boolean'],
                        ],
                        'required' => ['customer', 'items'],
                    ],
                ],
            ],
            'required' => ['seller', 'orders'],
        ];
    }

    public function rules(): array
    {
        $rules = (new StoreWhatsAppOrdersRequest)->rules();
        unset($rules['seller_id']);
        $rules['seller'] = ['required', 'string', 'max:50'];
        $rules['orders'] = ['required', 'array', 'min:1', 'max:80'];

        return $rules;
    }

    public function permission(): string
    {
        return 'sales.create';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function preview(array $args, ToolContext $ctx): array
    {
        $this->guardSeller($args['seller'], $ctx);
        $orders = [];
        $grand = 0.0;
        $problems = 0;

        foreach ($args['orders'] as $i => $order) {
            $row = $this->previewOrder($order);
            $orders[] = ['index' => $i] + $row;
            $grand += $row['estimated_total'];
            $problems += count($row['warnings']);
        }

        $count = count($orders);
        $summary = "Crear {$count} venta(s) de ".strtolower($args['seller']).', total estimado '.'$'.number_format($grand, 2).'.';
        if ($problems > 0) {
            $summary .= " Hay {$problems} aviso(s): revísalos antes de confirmar.";
        }
        $summary .= ' '.collect($orders)->map(fn ($o) => ($o['customer'] ?: '¿sin nombre?').' $'.number_format($o['estimated_total'], 2))->implode(' · ');

        return [
            'summary' => $summary,
            'details' => ['orders' => $orders, 'estimated_total' => round($grand, 2)],
        ];
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $this->guardSeller($args['seller'], $ctx);
        $results = $this->import->import(['seller' => $args['seller'], 'orders' => $args['orders']]);
        if ($results === []) {
            throw new ToolException('No se procesó ningún pedido.');
        }

        return [
            'created' => collect($results)->where('status', 'created')->count(),
            'results' => $results,
        ];
    }

    private function guardSeller(string $reference, ToolContext $ctx): void
    {
        $seller = $this->sellerByReference($reference);
        $own = $ctx->user?->seller_id;
        if (! $ctx->can('sales.view_all') && $own && $own !== $seller->id) {
            throw new ToolException('Solo puedes subir ventas a tu propio vendedor.');
        }
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function previewOrder(array $order): array
    {
        $customer = $order['customer'] ?? [];
        $warnings = [];
        $walkIn = ! empty($order['walk_in']) || WhatsAppOrderImportService::isWalkInName((string) ($customer['name'] ?? ''));
        $phone = Customer::normalizePhone($customer['phone'] ?? null);

        if (! $walkIn && (! $phone || strlen($phone) < 8)) {
            $warnings[] = 'Falta un teléfono de 8 dígitos.';
        }
        $geo = WhatsAppGeoCatalog::resolve($customer['department'] ?? null, $customer['municipality'] ?? null);
        if (! $walkIn && ! $geo) {
            $warnings[] = 'Departamento/municipio no reconocido: '.($customer['department'] ?? '—').' / '.($customer['municipality'] ?? '—').'.';
        }

        $lines = [];
        $productsTotal = 0.0;
        $allFreeShipping = true;
        $codes = [];

        foreach ($order['items'] ?? [] as $item) {
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            [$type, $code] = $this->resolveItem($item);
            if (! $code) {
                $warnings[] = 'No reconozco el producto «'.($item['query'] ?? $item['code'] ?? '').'».';

                continue;
            }

            if ($type === 'combo') {
                $combo = Combo::query()->where('code', $code)->where('is_active', true)->first();
                if (! $combo) {
                    $warnings[] = "No existe el combo {$code}.";

                    continue;
                }
                $unit = isset($item['unit_price_with_vat']) && ! empty($order['match_prices']) ? (float) $item['unit_price_with_vat'] : $combo->salePriceWithVat();
                $allFreeShipping = $allFreeShipping && (bool) ($combo->free_shipping ?? false);
                $lines[] = ['code' => $code, 'name' => $combo->name, 'quantity' => $qty, 'unit_price_with_vat' => round($unit, 2)];
                $productsTotal += $unit * $qty;
                $codes[] = $code;

                continue;
            }

            $product = Product::query()->where('code', $code)->where('is_active', true)->first();
            if (! $product) {
                $warnings[] = "No existe el producto {$code}.";

                continue;
            }
            $stock = $product->stockOnHand();
            $restock = in_array($product->code, config('whatsapp.restock_on_sale', []), true);
            if ($stock < $qty && ! $product->on_demand && ! $restock) {
                $warnings[] = "{$code} tiene {$stock} en stock y piden {$qty}: el CRM omitirá ese producto.";
            }
            $unit = isset($item['unit_price_with_vat']) && ! empty($order['match_prices'])
                ? (float) $item['unit_price_with_vat']
                : $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_SHIPPING);
            $allFreeShipping = $allFreeShipping && (bool) $product->free_shipping;
            $lines[] = ['code' => $code, 'name' => $product->name, 'quantity' => $qty, 'unit_price_with_vat' => round($unit, 2), 'stock' => $stock];
            $productsTotal += $unit * $qty;
            $codes[] = $code;
        }

        if (! empty($order['match_total']) && isset($order['target_total'])) {
            $productsTotal = (float) $order['target_total'];
        }

        $hasShipping = $walkIn ? false : ($order['has_shipping'] ?? true);
        $shipping = 0.0;
        if ($hasShipping) {
            $shipping = isset($order['shipping_amount'])
                ? (float) $order['shipping_amount']
                : (($allFreeShipping && $lines !== []) ? 0.0 : (float) config('sales.default_shipping_amount', 3));
        }

        if ($phone && $codes !== []) {
            $recent = Sale::query()
                ->whereHas('customer', fn ($q) => $q->where('phone', 'like', '%'.$phone.'%'))
                ->whereNotIn('status', [Sale::STATUS_VOIDED])
                ->where('sold_at', '>=', now()->subDays(max(2, (int) config('whatsapp.duplicate_days', 2)) + 5))
                ->orderByDesc('id')
                ->limit(3)
                ->get(['number', 'status', 'total', 'sold_at']);
            foreach ($recent as $sale) {
                $warnings[] = "Ese teléfono ya tiene {$sale->number} ({$sale->statusLabel()}, $".number_format((float) $sale->total, 2).', '.$sale->sold_at?->format('d/m').').';
            }
        }

        return [
            'customer' => trim((string) ($customer['name'] ?? '')),
            'phone' => $phone,
            'place' => $geo ? $geo['municipality'].', '.$geo['department'] : null,
            'items' => $lines,
            'products_total' => round($productsTotal, 2),
            'shipping' => round($shipping, 2),
            'estimated_total' => round($productsTotal + $shipping, 2),
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function resolveItem(array $item): array
    {
        if (! empty($item['combo_code'])) {
            return ['combo', strtoupper(trim($item['combo_code']))];
        }
        $code = trim((string) ($item['code'] ?? $item['product_code'] ?? ''));
        if ($code !== '') {
            return ['product', strtoupper($code)];
        }
        $alias = WhatsAppProductCatalog::resolve((string) ($item['query'] ?? ''));

        return $alias ? [$alias['type'], $alias['code']] : [null, null];
    }
}
