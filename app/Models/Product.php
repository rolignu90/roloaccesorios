<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_family_id',
        'category_id',
        'code',
        'name',
        'variant',
        'description',
        'unit',
        'weight',
        'sale_price_without_vat',
        'wholesale_price_without_vat',
        'promo_type',
        'promo_value',
        'promo_active',
        'promo_store',
        'promo_store_type',
        'promo_store_value',
        'promo_shipping',
        'promo_shipping_type',
        'promo_shipping_value',
        'promo_web',
        'promo_web_type',
        'promo_web_value',
        'min_stock',
        'is_active',
        'free_shipping',
        'on_demand',
        'is_favorite',
    ];

    public const PROMO_AMOUNT = 'amount';

    public const PROMO_PERCENT = 'percent';

    public const PROMO_CHANNEL_STORE = 'store';

    public const PROMO_CHANNEL_SHIPPING = 'shipping';

    public const PROMO_CHANNEL_WEB = 'web';

    /**
     * @var array<string, array{flag: string, type: string, value: string, label: string}>
     */
    public const PROMO_CHANNELS = [
        self::PROMO_CHANNEL_STORE => [
            'flag' => 'promo_store',
            'type' => 'promo_store_type',
            'value' => 'promo_store_value',
            'label' => 'HUB',
        ],
        self::PROMO_CHANNEL_SHIPPING => [
            'flag' => 'promo_shipping',
            'type' => 'promo_shipping_type',
            'value' => 'promo_shipping_value',
            'label' => 'envíos',
        ],
        self::PROMO_CHANNEL_WEB => [
            'flag' => 'promo_web',
            'type' => 'promo_web_type',
            'value' => 'promo_web_value',
            'label' => 'web',
        ],
    ];

    protected function casts(): array
    {
        return [
            'product_family_id' => 'integer',
            'sale_price_without_vat' => 'decimal:2',
            'wholesale_price_without_vat' => 'decimal:2',
            'promo_value' => 'decimal:2',
            'promo_active' => 'boolean',
            'promo_store' => 'boolean',
            'promo_store_value' => 'decimal:2',
            'promo_shipping' => 'boolean',
            'promo_shipping_value' => 'decimal:2',
            'promo_web' => 'boolean',
            'promo_web_value' => 'decimal:2',
            'weight' => 'decimal:3',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
            'free_shipping' => 'boolean',
            'on_demand' => 'boolean',
            'is_favorite' => 'boolean',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(ProductFamily::class, 'product_family_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Productos que la tienda en línea puede mostrar: activos y sin una categoría (o su principal) desactivada.
     */
    public function scopeVisibleInStore(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('category_id')
                ->orWhereHas('category', fn (Builder $c) => $c->where('is_active', true)
                    ->where(fn (Builder $p) => $p->whereNull('parent_id')
                        ->orWhereHas('parent', fn (Builder $parent) => $parent->where('is_active', true)))));
    }

    /**
     * La categoría es de la ficha de tienda: todas las variantes de una familia van juntas.
     */
    public function assignCategory(?int $categoryId): int
    {
        return static::query()
            ->where(fn ($q) => $q->whereKey($this->id)
                ->when($this->product_family_id, fn ($q) => $q->orWhere('product_family_id', $this->product_family_id)))
            ->update(['category_id' => $categoryId]);
    }

    public function productSuppliers(): HasMany
    {
        return $this->hasMany(ProductSupplier::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_suppliers')
            ->withPivot(['id', 'purchase_price', 'is_preferred'])
            ->withTimestamps();
    }

    public function preferredSupplier(): ?Supplier
    {
        return $this->suppliers()
            ->wherePivot('is_preferred', true)
            ->first()
            ?? $this->suppliers()->first();
    }

    public function inventoryLots(): HasMany
    {
        return $this->hasMany(InventoryLot::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function productPriceTiers(): HasMany
    {
        return $this->hasMany(CustomerProductPriceTier::class);
    }

    public function hasSalesHistory(): bool
    {
        if ($this->saleItems()->exists()) {
            return true;
        }

        return $this->inventoryLots()
            ->whereHas('saleLotAllocations')
            ->exists();
    }

    public function availableLots(): HasMany
    {
        return $this->inventoryLots()
            ->where('quantity_remaining', '>', 0)
            ->orderBy('received_at')
            ->orderBy('id');
    }

    public function stockOnHand(): int
    {
        return (int) $this->inventoryLots()->sum('quantity_remaining');
    }

    public function isBelowMinStock(?int $stockOnHand = null): bool
    {
        if ($this->on_demand) {
            return false;
        }

        $min = (int) $this->min_stock;
        if ($min <= 0) {
            return false;
        }

        $stock = $stockOnHand;
        if ($stock === null) {
            $stock = array_key_exists('stock_on_hand', $this->attributes)
                ? (int) ($this->attributes['stock_on_hand'] ?? 0)
                : $this->stockOnHand();
        }

        return $stock <= $min;
    }

    public function averagePurchasePrice(): ?float
    {
        $prices = $this->productSuppliers
            ->pluck('purchase_price')
            ->map(fn ($price) => (float) $price);

        if ($prices->isEmpty()) {
            return null;
        }

        return round($prices->avg(), 2);
    }

    /** Estimated unit cost for on-demand shortfall (preferred supplier, average, or last lot). */
    public function estimatedUnitCost(): float
    {
        $this->loadMissing('productSuppliers');

        $preferred = $this->productSuppliers->firstWhere('is_preferred', true)
            ?? $this->productSuppliers->sortByDesc('id')->first();

        if ($preferred && $preferred->purchase_price !== null) {
            return round((float) $preferred->purchase_price, 2);
        }

        $avg = $this->averagePurchasePrice();
        if ($avg !== null) {
            return $avg;
        }

        $lastLot = $this->inventoryLots()
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->value('purchase_price');

        return $lastLot !== null ? round((float) $lastLot, 2) : 0.0;
    }

    public function salePriceWithVat(): float
    {
        return price_with_vat($this->sale_price_without_vat);
    }

    public function wholesalePriceWithVat(): ?float
    {
        if ($this->wholesale_price_without_vat === null) {
            return null;
        }

        return price_with_vat($this->wholesale_price_without_vat);
    }

    public static function isValidPromo(?string $type, mixed $value): bool
    {
        if (! in_array($type, [self::PROMO_AMOUNT, self::PROMO_PERCENT], true)) {
            return false;
        }

        return $value !== null && $value !== '' && (float) $value > 0;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function legacyPromoFromChannels(array $data): array
    {
        $legacyType = null;
        $legacyValue = null;
        $any = false;

        foreach (self::PROMO_CHANNELS as $meta) {
            $on = ! empty($data[$meta['flag']])
                && self::isValidPromo($data[$meta['type']] ?? null, $data[$meta['value']] ?? null);

            $data[$meta['flag']] = $on;
            if (! $on) {
                $data[$meta['type']] = null;
                $data[$meta['value']] = null;

                continue;
            }

            $any = true;
            if ($legacyType === null) {
                $legacyType = $data[$meta['type']];
                $legacyValue = $data[$meta['value']];
            }
        }

        $data['promo_active'] = $any;
        $data['promo_type'] = $any ? $legacyType : null;
        $data['promo_value'] = $any ? $legacyValue : null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $channels
     */
    public function syncChannelPromos(array $channels): void
    {
        $this->fill(self::legacyPromoFromChannels($channels))->save();
    }

    public function clearPromoChannel(string $channel): bool
    {
        if (! isset(self::PROMO_CHANNELS[$channel])) {
            throw new \InvalidArgumentException("Canal de promoción inválido: {$channel}");
        }

        if ($this->promoFor($channel) === null && ! $this->{self::PROMO_CHANNELS[$channel]['flag']}) {
            return false;
        }

        $this->applyChannelPromoActions([
            $channel => ['action' => 'off'],
        ]);

        return true;
    }

    /**
     * Apply bulk channel actions. Missing channels (or action "keep") leave the current promo untouched.
     *
     * @param  array<string, array{action?: string, type?: ?string, value?: mixed}>  $actions
     */
    public function applyChannelPromoActions(array $actions): void
    {
        $payload = [];

        foreach (self::PROMO_CHANNELS as $name => $meta) {
            $action = (string) ($actions[$name]['action'] ?? 'keep');

            if ($action === 'off') {
                $payload[$meta['flag']] = false;
                $payload[$meta['type']] = null;
                $payload[$meta['value']] = null;

                continue;
            }

            if ($action === 'on') {
                $payload[$meta['flag']] = true;
                $payload[$meta['type']] = $actions[$name]['type'] ?? self::PROMO_AMOUNT;
                $payload[$meta['value']] = $actions[$name]['value'] ?? null;

                continue;
            }

            $payload[$meta['flag']] = (bool) $this->{$meta['flag']};
            $payload[$meta['type']] = $this->{$meta['type']};
            $payload[$meta['value']] = $this->{$meta['value']};
        }

        $this->syncChannelPromos($payload);
    }

    /**
     * Human labels for the promo management UI (longer than badge labels).
     *
     * @return array<string, string>
     */
    public static function promoChannelUiLabels(): array
    {
        return [
            self::PROMO_CHANNEL_STORE => 'Tienda / HUB',
            self::PROMO_CHANNEL_SHIPPING => 'Envíos',
            self::PROMO_CHANNEL_WEB => 'Tienda web',
        ];
    }

    /**
     * @return array{type: string, value: float, label: string}|null
     */
    public function promoFor(?string $channel): ?array
    {
        if ($channel === null || ! isset(self::PROMO_CHANNELS[$channel])) {
            return null;
        }

        $meta = self::PROMO_CHANNELS[$channel];
        $type = $this->{$meta['type']};
        $value = $this->{$meta['value']};

        if (! $this->{$meta['flag']} || ! self::isValidPromo($type, $value)) {
            return null;
        }

        return [
            'type' => (string) $type,
            'value' => (float) $value,
            'label' => $meta['label'],
        ];
    }

    public function hasActivePromo(): bool
    {
        foreach (array_keys(self::PROMO_CHANNELS) as $channel) {
            if ($this->promoFor($channel) !== null) {
                return true;
            }
        }

        return false;
    }

    public function promoAppliesTo(?string $channel = null): bool
    {
        if ($channel === null) {
            return $this->hasActivePromo();
        }

        return $this->promoFor($channel) !== null;
    }

    public function effectiveSalePriceWithVat(?string $channel = null): float
    {
        $regular = $this->salePriceWithVat();

        if ($channel !== null) {
            $promo = $this->promoFor($channel);

            return $promo ? $this->priceFromPromo($promo['type'], $promo['value']) : $regular;
        }

        $prices = [];
        foreach (array_keys(self::PROMO_CHANNELS) as $name) {
            $promo = $this->promoFor($name);
            if ($promo) {
                $prices[] = $this->priceFromPromo($promo['type'], $promo['value']);
            }
        }

        if ($prices === []) {
            return $regular;
        }

        $unique = array_values(array_unique($prices));

        return count($unique) === 1 ? $unique[0] : min($prices);
    }

    public function promoChannelsLabel(): ?string
    {
        $parts = [];
        foreach (self::PROMO_CHANNELS as $channel => $meta) {
            if ($this->promoFor($channel)) {
                $parts[] = $meta['label'];
            }
        }

        if ($parts === []) {
            return null;
        }

        if (count($parts) === 3) {
            return 'todos los canales';
        }

        return implode(', ', $parts);
    }

    public function promoBadgeLabel(?string $channel = null): ?string
    {
        if ($channel !== null) {
            $promo = $this->promoFor($channel);

            return $promo ? $this->formatPromoLabel($promo['type'], $promo['value']) : null;
        }

        $entries = [];
        foreach (array_keys(self::PROMO_CHANNELS) as $name) {
            $promo = $this->promoFor($name);
            if ($promo) {
                $entries[] = $promo;
            }
        }

        if ($entries === []) {
            return null;
        }

        $signatures = array_unique(array_map(
            fn (array $promo) => $promo['type'].'|'.number_format($promo['value'], 2, '.', ''),
            $entries
        ));

        if (count($signatures) === 1) {
            $base = $this->formatPromoLabel($entries[0]['type'], $entries[0]['value']);
            $scope = $this->promoChannelsLabel();
            if ($scope && $scope !== 'todos los canales') {
                return $base.' · '.$scope;
            }

            return $base;
        }

        return implode(' · ', array_map(
            fn (array $promo) => $promo['label'].' '.$this->formatPromoLabel($promo['type'], $promo['value']),
            $entries
        ));
    }

    public function priceFromPromo(string $type, float $value): float
    {
        if ($type === self::PROMO_AMOUNT) {
            return round($value, 2);
        }

        $percent = min(100.0, max(0.0, $value));

        return round($this->salePriceWithVat() * (1 - ($percent / 100)), 2);
    }

    public function formatPromoLabel(string $type, float $value): string
    {
        if ($type === self::PROMO_AMOUNT) {
            return 'Promo '.money($value).' c/IVA';
        }

        $percent = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return "Promo -{$percent}%";
    }

    public function promoDiscountPercent(?string $channel = null): ?float
    {
        $promo = $channel !== null ? $this->promoFor($channel) : null;
        if ($promo === null) {
            return null;
        }

        if ($promo['type'] === self::PROMO_PERCENT) {
            return round(min(100.0, max(0.0, $promo['value'])), 2);
        }

        $regular = $this->salePriceWithVat();
        if ($regular <= 0) {
            return null;
        }

        $promoPrice = $this->priceFromPromo($promo['type'], $promo['value']);

        return round(max(0.0, (($regular - $promoPrice) / $regular) * 100), 2);
    }

    public function hasVisiblePromo(?string $channel = null): bool
    {
        $percent = $this->promoDiscountPercent($channel);

        return $percent !== null
            && round($percent, 1) >= 0.1
            && $this->salePriceWithVat() > $this->effectiveSalePriceWithVat($channel) + 0.009;
    }

    public function hasVaryingPurchasePrices(): bool
    {
        return $this->productSuppliers
            ->pluck('purchase_price')
            ->map(fn ($price) => number_format((float) $price, 2, '.', ''))
            ->unique()
            ->count() > 1;
    }

    public function syncSuppliers(array $rows): void
    {
        $this->productSuppliers()->delete();

        $normalized = collect($rows)
            ->filter(fn (array $row) => ! empty($row['supplier_id']))
            ->values();

        if ($normalized->isEmpty()) {
            return;
        }

        $preferredIndex = $normalized->search(fn (array $row) => ! empty($row['is_preferred']));
        if ($preferredIndex === false) {
            $preferredIndex = 0;
        }

        foreach ($normalized as $index => $row) {
            $this->productSuppliers()->create([
                'supplier_id' => $row['supplier_id'],
                'purchase_price' => $row['purchase_price'],
                'is_preferred' => $index === $preferredIndex,
            ]);
        }
    }
}
