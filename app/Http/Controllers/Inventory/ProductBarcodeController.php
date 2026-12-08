<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductBarcodeController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $request->merge(['code' => ProductBarcode::normalize($request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'supplier_id' => [
                'nullable',
                Rule::exists('product_suppliers', 'supplier_id')->where('product_id', $product->id),
            ],
        ], [
            'supplier_id.exists' => 'Ese proveedor no está asociado a este producto.',
        ]);

        if ($conflict = ProductBarcode::conflictFor($data['code'], $product->id)) {
            return back()->withInput()->withErrors(['code' => $conflict]);
        }

        $barcode = ProductBarcode::query()->firstOrCreate(
            ['code' => $data['code']],
            [
                'product_id' => $product->id,
                'supplier_id' => $data['supplier_id'] ?? null,
                'created_by_user_id' => $request->user()?->id,
            ],
        );

        return back()->with('success', $barcode->wasRecentlyCreated
            ? "Código {$barcode->code} agregado. El POS ya lo reconoce."
            : "El código {$barcode->code} ya estaba vinculado a este producto.");
    }

    public function destroy(Product $product, ProductBarcode $barcode): RedirectResponse
    {
        abort_unless((int) $barcode->product_id === (int) $product->id, 404);
        $barcode->delete();

        return back()->with('success', "Código {$barcode->code} quitado.");
    }
}
