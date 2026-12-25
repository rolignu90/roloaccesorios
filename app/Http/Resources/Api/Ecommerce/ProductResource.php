<?php

namespace App\Http\Resources\Api\Ecommerce;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stock = (int) ($this->stock_on_hand ?? $this->stockOnHand());

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'unit' => $this->unit,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'price_with_vat' => $this->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_WEB),
            'regular_price_with_vat' => $this->salePriceWithVat(),
            'promo_active' => $this->promoAppliesTo(Product::PROMO_CHANNEL_WEB),
            'promo_label' => $this->promoBadgeLabel(Product::PROMO_CHANNEL_WEB),
            'stock' => $stock,
            'sold' => (int) ($this->units_sold ?? 0),
            'on_demand' => (bool) $this->on_demand,
            'free_shipping' => (bool) $this->free_shipping,
            'is_active' => (bool) $this->is_active,
            'images' => $this->images->map(fn (ProductImage $image) => $image->url())->values()->all(),
            'family' => $this->family ? [
                'id' => $this->family->id,
                'name' => $this->family->name,
            ] : null,
            'variant' => $this->variant,
            'category' => $this->category ? $this->categoryPayload($this->category) + [
                'parent' => $this->category->parent ? $this->categoryPayload($this->category->parent) : null,
            ] : null,
        ];
    }

    /**
     * @return array{id: int, name: string, slug: string, sort_order: int}
     */
    private function categoryPayload(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'sort_order' => (int) $category->sort_order,
        ];
    }
}
