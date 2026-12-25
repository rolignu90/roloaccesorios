<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\BulkUpdateProductPricesRequest;
use App\Http\Requests\Inventory\StoreProductRequest;
use App\Http\Requests\Inventory\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\Supplier;
use App\Services\ProductFamilyService;
use App\Services\ProductPriceExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->with(['productSuppliers.supplier', 'family' => fn ($q) => $q->withCount('products')])
            ->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')
            ->when(! $request->boolean('show_inactive'), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = $request->string('q')->toString();
                $query->where(function ($inner) use ($term) {
                    $inner->where('code', 'like', "%{$term}%")
                        ->orWhere('name', 'like', "%{$term}%")
                        ->orWhereHas('barcodes', fn ($b) => $b->where('code', 'like', "%{$term}%"));
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('inventory.products.index', compact('products'));
    }

    public function create(): View
    {
        $suppliers = Supplier::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('inventory.products.create', ['suppliers' => $suppliers, 'categories' => Category::tree()]);
    }

    public function duplicate(Product $product): View
    {
        $product->load('productSuppliers');

        $duplicate = $product->replicate();
        $duplicate->code = $this->uniqueCopyCode($product->code);
        $duplicate->name = trim($product->name).' (copia)';
        $duplicate->setRelation(
            'productSuppliers',
            $product->productSuppliers->map(fn ($row) => $row->replicate())->values()
        );

        $supplierIds = $product->productSuppliers->pluck('supplier_id');

        $suppliers = Supplier::query()
            ->where(function ($query) use ($supplierIds) {
                $query->where('is_active', true)
                    ->orWhereIn('id', $supplierIds);
            })
            ->orderBy('name')
            ->get();

        return view('inventory.products.create', [
            'product' => $duplicate,
            'suppliers' => $suppliers,
            'stockOnHand' => 0,
            'sourceProduct' => $product,
            'categories' => Category::tree(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['suppliers', 'sale_price_with_vat', 'wholesale_price_with_vat']);
        $data['sale_price_without_vat'] = price_without_vat($request->input('sale_price_with_vat', 0));
        $wholesale = $request->input('wholesale_price_with_vat');
        $data['wholesale_price_without_vat'] = ($wholesale === null || $wholesale === '')
            ? null
            : price_without_vat($wholesale);
        $data = Product::legacyPromoFromChannels($data);

        DB::transaction(function () use ($request, $data) {
            $product = Product::query()->create($data);
            $product->syncSuppliers($request->input('suppliers', []));
        });

        return redirect()
            ->route('inventory.products.index')
            ->with('success', 'Producto creado correctamente.');
    }

    public function show(Product $product): View
    {
        $product->load([
            'family.products:id,product_family_id,code,variant,name',
            'productSuppliers.supplier',
            'barcodes.supplier:id,name',
            'images',
            'inventoryLots' => fn ($q) => $q->with('supplier')->orderByDesc('received_at')->orderByDesc('id'),
        ]);

        $stockOnHand = $product->stockOnHand();

        return view('inventory.products.show', compact('product', 'stockOnHand'));
    }

    public function edit(Product $product): View
    {
        $product->load(['productSuppliers', 'family.products'])
            ->loadSum('inventoryLots as stock_on_hand', 'quantity_remaining');

        $suppliers = Supplier::query()
            ->orderBy('name')
            ->get();

        return view('inventory.products.edit', [
            'product' => $product,
            'suppliers' => $suppliers,
            'stockOnHand' => (int) ($product->stock_on_hand ?? 0),
            'categories' => Category::tree(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product, ProductFamilyService $families): RedirectResponse
    {
        $data = $request->safe()->except(['suppliers', 'sale_price_with_vat', 'wholesale_price_with_vat']);
        $data['sale_price_without_vat'] = price_without_vat($request->input('sale_price_with_vat', 0));
        $wholesale = $request->input('wholesale_price_with_vat');
        $data['wholesale_price_without_vat'] = ($wholesale === null || $wholesale === '')
            ? null
            : price_without_vat($wholesale);
        $data = Product::legacyPromoFromChannels($data);

        $siblings = DB::transaction(function () use ($request, $product, $data, $families) {
            $product->update($data);
            $product->syncSuppliers($request->input('suppliers', []));
            if ($product->product_family_id) {
                $product->assignCategory($product->category_id);
            }

            return $families->propagate($product, promos: $request->boolean('promo_family'));
        });

        $message = 'Producto actualizado correctamente.';
        if ($siblings > 0) {
            $message .= " También se aplicó a {$siblings} variante".($siblings === 1 ? '' : 's').' de la familia.';
        }

        return redirect()
            ->route('inventory.products.index')
            ->with('success', $message);
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->hasSalesHistory()) {
            $product->update(['is_active' => false]);

            return redirect()
                ->route('inventory.products.index')
                ->with('success', 'El producto tiene ventas o lotes usados; se desactivó para conservar el historial. Ya no aparecerá en ventas nuevas.');
        }

        DB::transaction(function () use ($product) {
            $product->productSuppliers()->delete();
            $product->inventoryLots()->delete();
            $product->delete();
        });

        return redirect()
            ->route('inventory.products.index')
            ->with('success', 'Producto eliminado correctamente.');
    }

    public function export(Request $request, ProductPriceExportService $export): StreamedResponse
    {
        return $export->downloadFromRequest($request);
    }

    public function bulkPrices(Request $request): View
    {
        $products = Product::query()
            ->when(! $request->boolean('show_inactive'), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = $request->string('q')->toString();
                $query->where(function ($inner) use ($term) {
                    $inner->where('code', 'like', "%{$term}%")
                        ->orWhere('name', 'like', "%{$term}%");
                });
            })
            ->orderBy('name')
            ->get();

        return view('inventory.products.bulk-prices', [
            'products' => $products,
            'vatRate' => config('sales.vat_rate'),
        ]);
    }

    public function updateBulkPrices(BulkUpdateProductPricesRequest $request, ProductFamilyService $families): RedirectResponse
    {
        $rows = collect($request->validated('products'))->keyBy('id');
        $updated = 0;

        DB::transaction(function () use ($rows, $families, &$updated) {
            $products = Product::query()->whereKey($rows->keys())->lockForUpdate()->get()->keyBy('id');
            $sharedPrice = ProductFamily::query()->whereKey($products->pluck('product_family_id')->filter()->unique())->get()
                ->filter(fn (ProductFamily $f) => $f->shares('price'))->pluck('id')->all();
            $changes = [];

            foreach ($rows as $id => $row) {
                $product = $products->get($id) ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(Product::class, [$id]);

                $promoOn = (bool) ($row['promo_active'] ?? false);
                $promoType = $promoOn ? ($row['promo_type'] ?? Product::PROMO_AMOUNT) : null;
                $promoValue = $promoOn ? $row['promo_value'] : null;

                $product->fill(array_merge([
                    'sale_price_without_vat' => price_without_vat($row['sale_price_with_vat']),
                    'wholesale_price_without_vat' => $row['wholesale_price_with_vat'] === null
                        ? null
                        : price_without_vat($row['wholesale_price_with_vat']),
                ], Product::legacyPromoFromChannels([
                    'promo_store' => $promoOn,
                    'promo_store_type' => $promoType,
                    'promo_store_value' => $promoValue,
                    'promo_shipping' => $promoOn,
                    'promo_shipping_type' => $promoType,
                    'promo_shipping_value' => $promoValue,
                    'promo_web' => $promoOn,
                    'promo_web_type' => $promoType,
                    'promo_web_value' => $promoValue,
                ])));

                if (in_array($product->product_family_id, $sharedPrice, true) && $product->isDirty(ProductFamilyService::PRICE_FIELDS)) {
                    $changes[$product->product_family_id][] = $product;
                }
            }

            foreach ($changes as $members) {
                $prices = collect($members)->map(fn (Product $p) => [(string) $p->sale_price_without_vat, (string) $p->wholesale_price_without_vat])->unique();
                if ($prices->count() > 1) {
                    throw ValidationException::withMessages([
                        'products' => 'Cambiaste a precios distintos productos de la misma familia ('
                            .collect($members)->pluck('code')->implode(', ').'). Comparten precio: cambia solo uno.',
                    ]);
                }
            }

            $familyPrices = collect($changes)->map(fn (array $members) => $members[0]->only(ProductFamilyService::PRICE_FIELDS));
            foreach ($products as $product) {
                if ($product->product_family_id !== null && $familyPrices->has($product->product_family_id)) {
                    $product->fill($familyPrices[$product->product_family_id]);
                }
                $product->save();
                $updated++;
            }

            foreach ($changes as $members) {
                $families->propagate($members[0], ProductFamilyService::PRICE_FIELDS, suppliers: false);
            }
        });

        return redirect()
            ->route('inventory.products.bulk-prices', array_filter([
                'q' => $request->query('q'),
                'show_inactive' => $request->query('show_inactive'),
            ]))
            ->with('success', "Precios actualizados en {$updated} producto".($updated === 1 ? '' : 's').'.');
    }

    private function uniqueCopyCode(string $baseCode): string
    {
        $base = strtoupper(trim($baseCode));
        $candidate = $base.'-COPIA';
        $suffix = 2;

        while (Product::query()->where('code', $candidate)->exists()) {
            $candidate = $base.'-COPIA'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
