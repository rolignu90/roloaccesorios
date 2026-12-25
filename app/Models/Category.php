<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Categorías de la tienda en dos niveles: principal (sin padre) y subcategoría.
 * Un producto puede estar en una principal o en una subcategoría.
 */
class Category extends Model
{
    protected $fillable = ['parent_id', 'name', 'slug', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            if ($category->isDirty('name') || blank($category->slug)) {
                $category->slug = static::uniqueSlug($category->name, $category->id);
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Visible en la tienda: activa y, si es subcategoría, con la principal activa.
     */
    public function isVisible(): bool
    {
        return $this->is_active && ($this->parent === null || $this->parent->is_active);
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    public function fullName(): string
    {
        return $this->parent ? $this->parent->name.' › '.$this->name : $this->name;
    }

    /**
     * Principales con sus subcategorías, en orden, para selects y listados.
     *
     * @return Collection<int, Category>
     */
    public static function tree(): Collection
    {
        return static::query()->roots()->with('children')->get();
    }

    private static function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'categoria';
        $slug = $base;
        $n = 2;
        while (static::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
