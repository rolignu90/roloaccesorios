<?php

namespace App\Services;

use App\Models\Combo;
use App\Models\Customer;
use App\Models\InventoryLot;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Sale;
use App\Models\Seller;
use App\Support\TntAgencies;
use App\Support\WhatsAppGeoCatalog;
use App\Support\WhatsAppProductCatalog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class WhatsAppOrderImportService
{
    public function __construct(
        private SaleService $sales,
        private FifoInventoryService $fifo,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function import(array $payload): array
    {
        $seller = $this->resolveSeller($payload['seller'] ?? $payload['seller_id'] ?? null);
        $results = [];

        foreach ($payload['orders'] ?? [] as $index => $order) {
            try {
                $results[] = $this->importOne($seller, is_array($order) ? $order : [], $index);
            } catch (Throwable $e) {
                $results[] = [
                    'status' => 'failed',
                    'index' => $index,
                    'message' => $e->getMessage(),
                    'customer_name' => is_array($order) ? ($order['customer']['name'] ?? null) : null,
                ];
            }
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function importOne(Seller $seller, array $order, int $index): array
    {
        $customerData = $order['customer'] ?? [];
        $name = trim((string) ($customerData['name'] ?? ''));
        $walkIn = (bool) ($order['walk_in'] ?? false) || self::isWalkInName($name);
        $phones = $this->phoneTokens((string) ($customerData['phone'] ?? ''));
        $primaryPhone = $phones[0] ?? null;

        if ($name === '') {
            throw new InvalidArgumentException('Falta el nombre del cliente.');
        }
        if (! $walkIn && ($primaryPhone === null || strlen($primaryPhone) < 8)) {
            throw new InvalidArgumentException('Falta un teléfono de 8 dígitos.');
        }

        $geo = WhatsAppGeoCatalog::resolve(
            $customerData['department'] ?? null,
            $customerData['municipality'] ?? null,
        );
        if (! $walkIn) {
            if (! $geo) {
                throw new InvalidArgumentException(
                    'Falta departamento/municipio válido ('.($customerData['department'] ?? '—').' / '.($customerData['municipality'] ?? '—').').'
                );
            }
            $customerData['department'] = $geo['department'];
            $customerData['municipality'] = $geo['municipality'];
        }

        $matches = $walkIn ? collect() : $this->customersForPhones($phones);
        $primaryMatches = $primaryPhone ? $this->customersForPhones([$primaryPhone]) : collect();

        if (! $walkIn) {
            $returned = $this->returnedSalesForCustomers($matches);
            if ($returned->isNotEmpty() && empty($order['authorize_return'])) {
                return [
                    'status' => 'hold',
                    'index' => $index,
                    'message' => 'Cliente con devolución. Espera autorización para crear.',
                    'customer_name' => $name,
                    'returned_sales' => $returned->map(fn (Sale $sale) => $this->saleSummary($sale))->all(),
                ];
            }
        }

        $resolved = $this->resolveItems($order['items'] ?? []);
        if ($resolved['items'] === [] && $resolved['combos'] === []) {
            $missing = $resolved['unresolved'] !== [] ? implode(', ', $resolved['unresolved']) : 'sin productos';
            throw new InvalidArgumentException('No hay productos válidos ('.$missing.').');
        }

        $productCodes = $this->productCodesFromResolved($resolved);
        if (! $walkIn) {
            $duplicates = $this->duplicateSales($primaryMatches, $productCodes);
            if ($duplicates->isNotEmpty() && empty($order['authorize_duplicate'])) {
                return [
                    'status' => 'skipped',
                    'index' => $index,
                    'message' => 'Pedido duplicado (mismo teléfono y productos similares).',
                    'customer_name' => $name,
                    'duplicate_sales' => $duplicates->map(fn (Sale $sale) => $this->saleSummary($sale))->all(),
                ];
            }
        }

        $externalId = (string) ($order['external_order_id'] ?? $this->makeExternalId($seller, $primaryPhone, $productCodes, $walkIn));
        $existingExternal = Sale::query()->where('external_order_id', $externalId)->first();
        if ($existingExternal) {
            return [
                'status' => 'skipped',
                'index' => $index,
                'message' => 'Ya existía (mismo lote).',
                'customer_name' => $name,
                'sale' => $this->saleSummary($existingExternal),
            ];
        }

        $warnings = array_merge($resolved['warnings'], $order['unresolved_lines'] ?? []);
        $notes = $this->buildNotes($order);

        $sale = DB::transaction(function () use ($seller, $order, $customerData, $walkIn, $phones, $primaryMatches, $resolved, $externalId, $notes, $name) {
            $this->ensureStock($resolved);
            $customer = $this->resolveCustomer($customerData, $phones, $primaryMatches, $walkIn, $name);

            if (array_key_exists('has_shipping', $order)) {
                $hasShipping = (bool) $order['has_shipping'];
            } elseif (! empty($order['shipping_carrier_id'])) {
                $hasShipping = true;
            } else {
                $hasShipping = ! $walkIn;
            }
            $useLinePrices = $walkIn || ! empty($order['match_prices']);

            $agency = $this->resolveAgencyDelivery($order, $customerData, $hasShipping);

            $sale = $this->sales->create([
                'customer_id' => $customer->id,
                'seller_id' => $seller->id,
                'sold_at' => $order['sold_at'] ?? now(),
                'payment_method' => $order['payment_method'] ?? 'cash',
                'has_shipping' => $hasShipping,
                'shipping_carrier_id' => $hasShipping
                    ? (int) ($order['shipping_carrier_id'] ?? config('whatsapp.default_carrier_id', 1))
                    : null,
                'shipping_amount' => $hasShipping
                    ? (float) ($order['shipping_amount'] ?? config('sales.default_shipping_amount', 3))
                    : 0,
                'tnt_delivery_type' => $agency['tnt_delivery_type'],
                'tnt_origin_agency_id' => $agency['tnt_origin_agency_id'],
                'tnt_destination_agency_id' => $agency['tnt_destination_agency_id'],
                'notes' => $notes,
                'channel' => Sale::CHANNEL_CRM,
                'external_order_id' => $externalId,
                'items' => $this->saleItems($resolved['items'], $useLinePrices),
                'combos' => $resolved['combos'],
            ]);

            $target = $order['target_total'] ?? null;
            $shouldMatchTotal = $walkIn || ! empty($order['match_total']);
            if ($shouldMatchTotal && $target !== null && $target !== '') {
                $sale = $this->sales->updateDiscounts($sale, [
                    'target_products_total_with_vat' => round((float) $target, 2),
                ]);
            }

            if ($walkIn) {
                $sale = $this->sales->markDelivered($sale);
            }

            return $sale;
        });

        $catalogTotal = round((float) $sale->total, 2);
        $waTotal = isset($order['target_total']) ? round((float) $order['target_total'], 2) : null;
        if ($waTotal !== null && abs($waTotal - $catalogTotal) >= 0.05 && empty($order['match_total']) && ! $walkIn) {
            $warnings[] = 'Total WhatsApp $'.number_format($waTotal, 2).' vs catálogo $'.number_format($catalogTotal, 2);
        }

        return [
            'status' => 'created',
            'index' => $index,
            'message' => 'Venta creada.',
            'customer_name' => $sale->customer?->name,
            'warnings' => array_values(array_filter($warnings)),
            'mappings' => $resolved['mappings'],
            'restocked' => $resolved['restocked'],
            'sale' => $this->saleSummary($sale),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *   items: list<array<string, mixed>>,
     *   combos: list<array{combo_id:int,quantity:int}>,
     *   unresolved: list<string>,
     *   warnings: list<string>,
     *   mappings: list<string>,
     *   restocked: list<string>
     * }
     */
    private function resolveItems(array $rows): array
    {
        $items = [];
        $combos = [];
        $unresolved = [];
        $warnings = [];
        $mappings = [];
        $restocked = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $query = trim((string) ($row['query'] ?? $row['code'] ?? $row['combo_code'] ?? ''));
            $explicitProduct = trim((string) ($row['code'] ?? $row['product_code'] ?? ''));
            $explicitCombo = trim((string) ($row['combo_code'] ?? ''));
            $quantity = max(1, (int) ($row['quantity'] ?? 1));
            $price = isset($row['unit_price_with_vat']) && $row['unit_price_with_vat'] !== '' && $row['unit_price_with_vat'] !== null
                ? round((float) $row['unit_price_with_vat'], 2)
                : null;

            $type = null;
            $code = null;
            if ($explicitCombo !== '') {
                $type = 'combo';
                $code = $explicitCombo;
            } elseif ($explicitProduct !== '') {
                $type = 'product';
                $code = $explicitProduct;
            } else {
                $alias = WhatsAppProductCatalog::resolve($query);
                if ($alias) {
                    $type = $alias['type'];
                    $code = $alias['code'];
                    if ($alias['pair'] && WhatsAppProductCatalog::lineMentionsPair($query)) {
                        $quantity = WhatsAppProductCatalog::pairCountFromLine($query) * 2;
                    }
                }
            }

            if (! $type || ! $code) {
                $unresolved[] = $query !== '' ? $query : '(línea vacía)';
                continue;
            }

            if ($type === 'combo') {
                $combo = Combo::query()->where('is_active', true)->where('code', $code)->first();
                if (! $combo) {
                    $unresolved[] = $code;
                    continue;
                }
                $combos[] = ['combo_id' => $combo->id, 'quantity' => $quantity];
                $mappings[] = ($query !== '' && $query !== $code ? $query.' → ' : '').$combo->code.' x'.$quantity;
                continue;
            }

            $product = Product::query()->where('is_active', true)->where('code', $code)->first();
            if (! $product) {
                $unresolved[] = $code;
                continue;
            }

            $stock = $product->stockOnHand();
            $canRestock = in_array($product->code, config('whatsapp.restock_on_sale', []), true);
            if ($stock < $quantity && ! $product->on_demand && ! $canRestock) {
                $warnings[] = $product->code.' sin stock ('.$stock.'). Se omitió.';
                continue;
            }
            if ($stock < $quantity && $canRestock) {
                $restocked[] = $product->code.' x'.($quantity - $stock);
            }

            $catalogPrice = $product->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_SHIPPING);
            $items[] = [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_price_with_vat' => $price ?? $catalogPrice,
                'catalog_price' => $catalogPrice,
                'code' => $product->code,
                'notes' => $row['notes'] ?? null,
            ];
            $mappings[] = ($query !== '' && strcasecmp($query, $product->code) !== 0 ? $query.' → ' : '').$product->code.' x'.$quantity;
        }

        return compact('items', 'combos', 'unresolved', 'warnings', 'mappings', 'restocked');
    }

    /**
     * @param  array<string, mixed>  $resolved
     */
    private function ensureStock(array $resolved): void
    {
        foreach ($resolved['items'] as $row) {
            $product = Product::query()->findOrFail($row['product_id']);
            $need = (int) $row['quantity'];
            $stock = $product->stockOnHand();
            if ($stock >= $need || $product->on_demand) {
                continue;
            }
            if (in_array($product->code, config('whatsapp.restock_on_sale', []), true)) {
                $this->restock($product, $need - $stock);
                continue;
            }
            throw new RuntimeException("Sin stock de {$product->code}.");
        }

        foreach ($resolved['combos'] as $row) {
            $combo = Combo::query()->with('items.product')->findOrFail($row['combo_id']);
            foreach ($combo->items as $item) {
                $product = $item->product;
                if (! $product) {
                    throw new RuntimeException("El combo {$combo->code} tiene un producto inválido.");
                }
                $need = (int) $item->quantity * (int) $row['quantity'];
                $stock = $product->stockOnHand();
                if ($stock >= $need || $product->on_demand) {
                    continue;
                }
                if (in_array($product->code, config('whatsapp.restock_on_sale', []), true)) {
                    $this->restock($product, $need - $stock);
                    continue;
                }
                throw new RuntimeException("Sin stock de {$product->code} para el combo {$combo->code}.");
            }
        }
    }

    private function restock(Product $product, int $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }

        $supplier = $product->productSuppliers()->orderByDesc('is_preferred')->orderByDesc('id')->first();
        if (! $supplier instanceof ProductSupplier) {
            throw new RuntimeException("No se puede reponer {$product->code}: no tiene proveedor.");
        }

        $lastLot = InventoryLot::query()->where('product_id', $product->id)->orderByDesc('id')->first();
        $cost = (float) ($lastLot?->purchase_price ?: $supplier->purchase_price);

        $this->fifo->receiveStock([
            'product_id' => $product->id,
            'supplier_id' => $supplier->supplier_id,
            'quantity' => $quantity,
            'purchase_price' => $cost,
            'received_at' => now(),
            'notes' => 'Reposición WhatsApp '.$product->code,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function saleItems(array $items, bool $useLinePrices): array
    {
        return array_map(function (array $item) use ($useLinePrices) {
            return [
                'product_id' => $item['product_id'],
                'quantity' => $item['quantity'],
                'unit_price_with_vat' => $useLinePrices
                    ? $item['unit_price_with_vat']
                    : $item['catalog_price'],
            ];
        }, $items);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $phones
     * @param  \Illuminate\Support\Collection<int, Customer>  $primaryMatches
     */
    private function resolveCustomer(array $data, array $phones, $primaryMatches, bool $walkIn, string $name): Customer
    {
        if ($walkIn) {
            return $this->walkInCustomer();
        }

        $customer = $primaryMatches->sortByDesc('id')->first();
        $phoneValue = implode(' / ', $phones);

        if ($customer) {
            $updates = array_filter([
                'name' => $name,
                'address' => $data['address'] ?? null,
                'department' => $data['department'] ?? null,
                'municipality' => $data['municipality'] ?? null,
                'phone' => $phoneValue,
            ], fn ($value) => $value !== null && $value !== '');
            if ($updates !== []) {
                $customer->fill($updates)->save();
            }

            return $customer->fresh();
        }

        return Customer::createWithNextCode([
            'name' => $name,
            'document_type' => 'N/A',
            'phone' => $phoneValue,
            'address' => $data['address'] ?? null,
            'department' => $data['department'] ?? null,
            'municipality' => $data['municipality'] ?? null,
            'country' => 'El Salvador',
            'is_active' => true,
        ]);
    }

    private function walkInCustomer(): Customer
    {
        $name = (string) config('sales.store.walk_in_customer_name', 'Consumidor final');
        $customer = Customer::query()->where('name', $name)->orderBy('id')->first();
        if ($customer) {
            return $customer;
        }

        return Customer::createWithNextCode([
            'name' => $name,
            'document_type' => 'N/A',
            'is_active' => true,
            'notes' => 'Cliente mostrador (WhatsApp / POS)',
        ]);
    }

    /**
     * @param  list<string>  $phones
     * @return \Illuminate\Support\Collection<int, Customer>
     */
    private function customersForPhones(array $phones)
    {
        $phones = array_values(array_unique(array_filter($phones)));
        if ($phones === []) {
            return collect();
        }

        return Customer::query()
            ->where('is_active', true)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderByDesc('id')
            ->get()
            ->filter(function (Customer $customer) use ($phones) {
                $tokens = $this->phoneTokens((string) $customer->phone);

                return array_intersect($phones, $tokens) !== [];
            })
            ->values();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Customer>  $customers
     * @return \Illuminate\Support\Collection<int, Sale>
     */
    private function returnedSalesForCustomers($customers)
    {
        $ids = $customers->pluck('id')->filter()->all();
        if ($ids === []) {
            return collect();
        }

        return Sale::query()
            ->where('status', Sale::STATUS_RETURNED)
            ->whereIn('customer_id', $ids)
            ->with(['items.product'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Customer>  $customers
     * @param  list<string>  $productCodes
     * @return \Illuminate\Support\Collection<int, Sale>
     */
    private function duplicateSales($customers, array $productCodes)
    {
        $ids = $customers->pluck('id')->filter()->all();
        if ($ids === [] || $productCodes === []) {
            return collect();
        }

        $since = now()->subDays((int) config('whatsapp.duplicate_days', 2));

        return Sale::query()
            ->whereNotIn('status', [Sale::STATUS_VOIDED, Sale::STATUS_RETURNED])
            ->where('sold_at', '>=', $since)
            ->whereIn('customer_id', $ids)
            ->with(['items.product'])
            ->orderByDesc('id')
            ->get()
            ->filter(function (Sale $sale) use ($productCodes) {
                $codes = $sale->items->map(fn ($item) => $item->product?->code)->filter()->all();

                return array_intersect($productCodes, $codes) !== [];
            })
            ->values();
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return list<string>
     */
    private function productCodesFromResolved(array $resolved): array
    {
        $codes = array_map(fn (array $item) => $item['code'], $resolved['items']);
        foreach ($resolved['combos'] as $row) {
            $combo = Combo::query()->with('items.product')->find($row['combo_id']);
            if (! $combo) {
                continue;
            }
            foreach ($combo->items as $item) {
                if ($item->product?->code) {
                    $codes[] = $item->product->code;
                }
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @return list<string>
     */
    private function phoneTokens(string $phone): array
    {
        preg_match_all('/\d{8,}/', $phone, $matches);
        $tokens = [];
        foreach ($matches[0] as $digits) {
            $tokens[] = Customer::normalizePhone($digits);
        }

        return array_values(array_unique(array_filter($tokens, fn ($token) => $token && strlen($token) >= 8)));
    }

    private function resolveSeller(mixed $value): Seller
    {
        if (is_numeric($value)) {
            $seller = Seller::query()->where('is_active', true)->find((int) $value);
            if ($seller) {
                return $seller;
            }
        }

        $key = mb_strtolower(trim((string) $value));
        $map = config('whatsapp.sellers', []);
        if ($key !== '' && isset($map[$key])) {
            $seller = Seller::query()->where('is_active', true)->find((int) $map[$key]);
            if ($seller) {
                return $seller;
            }
        }

        if ($key !== '') {
            $seller = Seller::query()
                ->where('is_active', true)
                ->whereRaw('LOWER(name) = ?', [$key])
                ->first();
            if ($seller) {
                return $seller;
            }
        }

        throw new InvalidArgumentException('Vendedor no válido. Usa marve, fatima o samantha.');
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function buildNotes(array $order): string
    {
        $parts = ['Pedido WhatsApp'];
        if (filled($order['notes'] ?? null)) {
            $parts[] = (string) $order['notes'];
        }
        foreach ($order['items'] ?? [] as $item) {
            if (is_array($item) && filled($item['notes'] ?? null)) {
                $parts[] = (string) $item['notes'];
            }
        }

        return implode(' · ', array_unique($parts));
    }

    /**
     * @param  array<string, mixed>  $order
     * @param  array<string, mixed>  $customerData
     * @return array{tnt_delivery_type:?string,tnt_origin_agency_id:?int,tnt_destination_agency_id:?int}
     */
    private function resolveAgencyDelivery(array $order, array $customerData, bool $hasShipping): array
    {
        $empty = [
            'tnt_delivery_type' => null,
            'tnt_origin_agency_id' => null,
            'tnt_destination_agency_id' => null,
        ];
        if (! $hasShipping) {
            return $empty;
        }

        $type = TntAgencies::normalizeType($order['tnt_delivery_type'] ?? null);
        $destinationId = ! empty($order['tnt_destination_agency_id']) ? (int) $order['tnt_destination_agency_id'] : null;
        $hay = trim((string) ($customerData['address'] ?? '').' '.(string) ($order['notes'] ?? ''));

        if ($destinationId === null && TntAgencies::mentionsAgency($hay)) {
            $agency = TntAgencies::findFromText(
                $hay,
                $customerData['municipality'] ?? null,
                $customerData['department'] ?? null,
            );
            if ($agency) {
                $type = TntAgencies::TYPE_AGENCY;
                $destinationId = $agency['id'];
            }
        }

        if ($type !== TntAgencies::TYPE_AGENCY || ! $destinationId) {
            return $empty;
        }

        return [
            'tnt_delivery_type' => TntAgencies::TYPE_AGENCY,
            'tnt_origin_agency_id' => ! empty($order['tnt_origin_agency_id'])
                ? (int) $order['tnt_origin_agency_id']
                : (int) config('tnt.default_origin_agency_id'),
            'tnt_destination_agency_id' => $destinationId,
        ];
    }

    /**
     * @param  list<string>  $codes
     */
    private function makeExternalId(Seller $seller, ?string $phone, array $codes, bool $walkIn): string
    {
        $stamp = now()->format('Ymd');
        $who = $walkIn ? 'cf' : ($phone ?: 'na');
        $hash = substr(sha1($seller->id.'|'.$who.'|'.implode(',', $codes)), 0, 10);

        return 'wa-'.$stamp.'-'.$seller->id.'-'.$who.'-'.$hash;
    }

    /**
     * @return array<string, mixed>
     */
    private function saleSummary(Sale $sale): array
    {
        $sale->loadMissing(['customer', 'items.product', 'items.combo']);
        $base = rtrim((string) config('app.url'), '/');

        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => round((float) $sale->total, 2),
            'shipping_amount' => round((float) $sale->shipping_amount, 2),
            'has_shipping' => (bool) $sale->has_shipping,
            'status' => $sale->status,
            'url' => $base.'/sales/sales/'.$sale->id,
            'items' => $sale->items->map(fn ($item) => [
                'code' => $item->product?->code,
                'quantity' => (int) $item->quantity,
                'line_total' => round((float) $item->line_total, 2),
            ])->all(),
        ];
    }

    public static function isWalkInName(string $name): bool
    {
        $expected = (string) config('sales.store.walk_in_customer_name', 'Consumidor final');

        return mb_strtolower(trim($name)) === mb_strtolower($expected);
    }
}
