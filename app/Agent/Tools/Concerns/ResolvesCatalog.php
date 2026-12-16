<?php

namespace App\Agent\Tools\Concerns;

use App\Agent\ToolException;
use App\Models\Product;
use App\Models\Supplier;

trait ResolvesCatalog
{
    protected function productByCode(string $code): Product
    {
        $code = strtoupper(trim($code));
        $product = Product::query()->where('code', $code)->first();
        if (! $product) {
            throw new ToolException("No existe el producto {$code}. Búscalo con search_products.");
        }

        return $product;
    }

    /**
     * Por id, código o nombre. Si el nombre coincide con varios, falla y los lista
     * para que la IA le pregunte al usuario en vez de adivinar.
     */
    protected function supplierByReference(string $reference): Supplier
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw new ToolException('Falta el proveedor.');
        }

        if (ctype_digit($reference)) {
            $byId = Supplier::query()->find((int) $reference);
            if ($byId) {
                return $byId;
            }
        }

        $exact = Supplier::query()
            ->where(fn ($q) => $q->where('code', $reference)->orWhereRaw('LOWER(name) = ?', [mb_strtolower($reference)]))
            ->get();
        if ($exact->count() === 1) {
            return $exact->first();
        }

        $like = Supplier::query()->where('name', 'like', '%'.$reference.'%')->orderBy('name')->limit(6)->get();
        if ($like->count() === 1) {
            return $like->first();
        }
        if ($like->isEmpty()) {
            throw new ToolException("No encontré el proveedor «{$reference}». Revisa con list_suppliers o crea el proveedor en el CRM.");
        }

        throw new ToolException("«{$reference}» coincide con varios proveedores: "
            .$like->map(fn (Supplier $s) => "{$s->name} (id {$s->id})")->implode(', ')
            .'. Pregunta cuál es.');
    }

    protected function money(float $value): string
    {
        return '$'.number_format($value, 2);
    }

    protected function productUrl(Product $product): string
    {
        return rtrim((string) config('app.url'), '/').'/inventory/products/'.$product->id;
    }
}
