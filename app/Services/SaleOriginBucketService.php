<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\Seller;
use App\Models\ShippingCarrier;
use App\Models\Store;
use Illuminate\Support\Collection;

class SaleOriginBucketService
{
    /** @var list<array{key: string, label: string, match: array<string, mixed>}>|null */
    private ?array $buckets = null;

    /** @var array<string, int|null> */
    private array $sellerIdsByName = [];

    /** @var array<string, int|null> */
    private array $storeIdsByName = [];

    /** @var array<string, int|null> */
    private array $carrierIdsByName = [];

    /** @var array<string, int|null> */
    private array $carrierIdsByCode = [];

    /**
     * @return list<array{key: string, label: string, match: array<string, mixed>}>
     */
    public function definitions(): array
    {
        if ($this->buckets === null) {
            /** @var list<array{key: string, label: string, match: array<string, mixed>}> $buckets */
            $buckets = config('sales_report_buckets', []);
            $this->buckets = $buckets;
        }

        return $this->buckets;
    }

    /**
     * @return array<string, string> key => label
     */
    public function labels(): array
    {
        $labels = [];
        foreach ($this->definitions() as $bucket) {
            $labels[$bucket['key']] = $bucket['label'];
        }

        return $labels;
    }

    public function labelFor(string $key): string
    {
        return $this->labels()[$key] ?? $key;
    }

    public function settles(string $key): bool
    {
        foreach ($this->definitions() as $bucket) {
            if ($bucket['key'] === $key) {
                return (bool) ($bucket['settles'] ?? false);
            }
        }

        return false;
    }

    public function assign(Sale $sale): string
    {
        foreach ($this->definitions() as $bucket) {
            if ($this->matches($sale, $bucket['match'] ?? [])) {
                return $bucket['key'];
            }
        }

        return 'other';
    }

    /**
     * @param  array<string, mixed>  $match
     */
    private function matches(Sale $sale, array $match): bool
    {
        if ($match === []) {
            return true;
        }

        if (isset($match['seller_name'])) {
            $sellerId = $this->sellerIdByName((string) $match['seller_name']);
            if (! $sellerId || (int) $sale->seller_id !== $sellerId) {
                return false;
            }
        }

        if (isset($match['store_name'])) {
            $storeId = $this->storeIdByName((string) $match['store_name']);
            if (! $storeId || (int) $sale->store_id !== $storeId) {
                return false;
            }
        }

        if (isset($match['carrier_name']) || isset($match['carrier_code'])) {
            $carrierId = null;
            if (isset($match['carrier_name'])) {
                $carrierId = $this->carrierIdByName((string) $match['carrier_name']);
            }
            if (! $carrierId && isset($match['carrier_code'])) {
                $carrierId = $this->carrierIdByCode((string) $match['carrier_code']);
            }
            if (! $carrierId || (int) $sale->shipping_carrier_id !== $carrierId) {
                return false;
            }
        }

        if (isset($match['channel'])) {
            if ((string) $sale->channel !== (string) $match['channel']) {
                return false;
            }
        }

        if (array_key_exists('has_shipping', $match)) {
            if ((bool) $sale->has_shipping !== (bool) $match['has_shipping']) {
                return false;
            }
        }

        return true;
    }

    private function sellerIdByName(string $name): ?int
    {
        $key = mb_strtolower(trim($name));
        if (! array_key_exists($key, $this->sellerIdsByName)) {
            $this->sellerIdsByName[$key] = Seller::query()
                ->whereRaw('LOWER(name) = ?', [$key])
                ->value('id');
        }

        return $this->sellerIdsByName[$key];
    }

    private function storeIdByName(string $name): ?int
    {
        $key = mb_strtolower(trim($name));
        if (! array_key_exists($key, $this->storeIdsByName)) {
            $this->storeIdsByName[$key] = Store::query()
                ->whereRaw('LOWER(name) = ?', [$key])
                ->value('id');
        }

        return $this->storeIdsByName[$key];
    }

    private function carrierIdByName(string $name): ?int
    {
        $key = mb_strtolower(trim($name));
        if (! array_key_exists($key, $this->carrierIdsByName)) {
            $this->carrierIdsByName[$key] = ShippingCarrier::query()
                ->whereRaw('LOWER(name) = ?', [$key])
                ->value('id');
        }

        return $this->carrierIdsByName[$key];
    }

    private function carrierIdByCode(string $code): ?int
    {
        $key = mb_strtolower(trim($code));
        if (! array_key_exists($key, $this->carrierIdsByCode)) {
            $this->carrierIdsByCode[$key] = ShippingCarrier::query()
                ->whereRaw('LOWER(code) = ?', [$key])
                ->value('id');
        }

        return $this->carrierIdsByCode[$key];
    }

    /**
     * Fila vacía por bucket (para mostrar $0 cuando no hay ventas).
     *
     * @return Collection<int, object>
     */
    public function emptyRows(): Collection
    {
        return collect($this->definitions())->map(fn (array $bucket) => (object) [
            'origin_key' => $bucket['key'],
            'origin_label' => $bucket['label'],
            'sales_count' => 0,
            'open_count' => 0,
            'open_total' => 0.0,
            'delivered_count' => 0,
            'delivered_total' => 0.0,
            'returned_count' => 0,
            'returned_total' => 0.0,
            'activity_total' => 0.0,
            'sales_total' => 0.0,
            'sales_total_with_vat' => 0.0,
            'shipping_charged' => 0.0,
            'carrier_cost_total' => 0.0,
            'shipping_net' => 0.0,
            'cogs_total' => 0.0,
            'gross_margin_with_vat' => 0.0,
            'real_margin_with_vat' => 0.0,
            'real_margin_percent_with_vat' => 0.0,
        ]);
    }
}
