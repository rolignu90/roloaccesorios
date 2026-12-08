<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBarcode extends Model
{
    protected $fillable = [
        'product_id',
        'supplier_id',
        'code',
        'created_by_user_id',
    ];

    public static function normalize(?string $code): string
    {
        return str_replace("'", '-', strtoupper(trim((string) $code)));
    }

    /**
     * Why a code can't be linked to the product, or null if it's free (or already linked to it).
     */
    public static function conflictFor(string $code, int $productId): ?string
    {
        $code = self::normalize($code);

        $existing = self::query()->with('product:id,code,name')->where('code', $code)->first();
        if ($existing && (int) $existing->product_id !== $productId) {
            return "El código {$code} ya pertenece a {$existing->product?->code} — {$existing->product?->name}.";
        }

        $sameAsProductCode = Product::query()
            ->whereRaw('UPPER(code) = ?', [$code])
            ->whereKeyNot($productId)
            ->first(['id', 'code', 'name']);
        if ($sameAsProductCode) {
            return "El código {$code} es el código interno de {$sameAsProductCode->code} — {$sameAsProductCode->name}.";
        }

        return null;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
