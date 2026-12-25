<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Variantes del mismo producto (p. ej. colores). Comparten los grupos de datos elegidos en `shared`;
 * cada variante sigue siendo un Product con su propio código y stock.
 */
class ProductFamily extends Model
{
    public const GROUPS = [
        'price' => ['sale_price_without_vat', 'wholesale_price_without_vat'],
        'suppliers' => [],
        'shipping' => ['free_shipping'],
        'stock' => ['min_stock', 'on_demand'],
        'details' => ['unit', 'weight', 'description'],
    ];

    public const GROUP_LABELS = [
        'price' => 'Precio de venta y mayoreo',
        'suppliers' => 'Proveedores y precio de compra',
        'shipping' => 'Envío gratis',
        'stock' => 'Stock mínimo y on demand',
        'details' => 'Unidad, peso y descripción',
    ];

    protected $fillable = ['name', 'shared'];

    protected function casts(): array
    {
        return ['shared' => 'array'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('variant')->orderBy('name');
    }

    /**
     * @return list<string>
     */
    public function sharedGroups(): array
    {
        return $this->shared === null
            ? array_keys(self::GROUPS)
            : array_values(array_intersect(array_keys(self::GROUPS), $this->shared));
    }

    public function shares(string $group): bool
    {
        return in_array($group, $this->sharedGroups(), true);
    }

    /**
     * @return list<string>
     */
    public function sharedFields(): array
    {
        return array_merge([], ...array_map(fn (string $g) => self::GROUPS[$g], $this->sharedGroups()));
    }
}
