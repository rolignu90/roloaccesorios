<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Services\ProductFamilyService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductFamilyController extends Controller
{
    public function __construct(private readonly ProductFamilyService $families) {}

    public function index(Request $request): View
    {
        $families = ProductFamily::query()
            ->with(['products' => fn ($q) => $q->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = $request->string('q')->toString();
                $query->where('name', 'like', "%{$term}%")
                    ->orWhereHas('products', fn ($p) => $p->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
            })
            ->orderBy('name')
            ->get();

        return view('inventory.families.index', [
            'families' => $families,
            'suggestions' => $request->user()->can('inventory.manage') ? $this->families->suggestions() : collect(),
            'available' => $request->user()->can('inventory.manage')
                ? Product::query()->whereNull('product_family_id')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                : collect(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $ids = collect((array) $request->query('products', []))->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $products = Product::query()->whereKey($ids)->with('productSuppliers.supplier')
            ->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')->orderBy('code')->get();

        if ($products->count() < 2) {
            return redirect()->route('inventory.families.index')->with('error', 'Elige al menos dos productos para crear una familia.');
        }

        return view('inventory.families.create', [
            'products' => $products,
            'differences' => $this->families->differences($products),
            'suggestedName' => $request->query('name') ?: $this->families->commonName($products->pluck('name')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'products' => ['required', 'array', 'min:2'],
            'products.*' => ['integer', 'exists:products,id'],
            'choices' => ['nullable', 'array'],
            'choices.*' => ['nullable', 'integer'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['nullable', 'string', 'max:60'],
            'shared' => ['nullable', 'array'],
            'shared.*' => [Rule::in(array_keys(ProductFamily::GROUPS))],
        ]);

        $family = $this->families->create(
            $data['name'],
            array_map('intval', $data['products']),
            array_map('intval', array_filter($data['choices'] ?? [])),
            $data['variants'] ?? [],
            $request->boolean('shared_present') ? ($data['shared'] ?? []) : null,
        );

        return redirect()->route('inventory.families.show', $family)
            ->with('success', 'Familia creada. Lo compartido se cambia una sola vez para todas sus variantes.');
    }

    public function show(ProductFamily $family): View
    {
        $family->load(['products' => fn ($q) => $q->with('productSuppliers.supplier')->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')]);

        return view('inventory.families.show', [
            'family' => $family,
            'reference' => $family->products->first(),
            'differences' => $family->products->count() > 1 ? $this->families->differences($family->products, $family->sharedGroups()) : [],
            'available' => Product::query()->whereNull('product_family_id')->where('is_active', true)
                ->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(Request $request, ProductFamily $family): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['nullable', 'string', 'max:60'],
            'shared' => ['nullable', 'array'],
            'shared.*' => [Rule::in(array_keys(ProductFamily::GROUPS))],
        ]);

        $family->update(['name' => trim($data['name'])] + ($request->boolean('shared_present') ? ['shared' => array_values($data['shared'] ?? [])] : []));
        foreach ($family->products as $product) {
            if (array_key_exists($product->id, $data['variants'] ?? [])) {
                $product->forceFill(['variant' => trim((string) $data['variants'][$product->id]) ?: null])->save();
            }
        }

        return back()->with('success', 'Familia actualizada.');
    }

    public function addVariant(Request $request, ProductFamily $family): RedirectResponse
    {
        $data = $request->validate([
            'variant' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'max:50', Rule::unique('products', 'code')],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $product = $this->families->addVariant($family, $data['code'], $data['variant'], $data['name'] ?? null);

        return redirect()->route('inventory.products.show', $product)
            ->with('success', 'Variante creada con el precio, envío y proveedores de la familia. Registra su stock cuando llegue.');
    }

    public function merge(Request $request, ProductFamily $family): View|RedirectResponse
    {
        $product = Product::query()->find((int) $request->query('product'));
        if (! $product || $product->product_family_id !== null) {
            return back()->with('error', 'Elige un producto que no esté en otra familia.');
        }
        $reference = $family->products()->with('productSuppliers.supplier')->first();
        $pair = (new EloquentCollection([$reference, $product->load('productSuppliers.supplier')]))->filter()->values();

        return view('inventory.families.merge', [
            'family' => $family,
            'product' => $product,
            'differences' => $this->families->differences($pair, $family->sharedGroups()),
            'variant' => $this->families->variantFromName($family->name, $product->name),
        ]);
    }

    public function storeMerge(Request $request, ProductFamily $family): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'variant' => ['nullable', 'string', 'max:60'],
            'keep' => ['required', Rule::in(['family', 'product'])],
        ]);
        $product = Product::query()->whereNull('product_family_id')->findOrFail($data['product_id']);

        DB::transaction(function () use ($family, $product, $data) {
            $product->forceFill(['product_family_id' => $family->id, 'variant' => trim((string) ($data['variant'] ?? '')) ?: null])->save();
            $source = $data['keep'] === 'product' ? $product : $family->products()->whereKeyNot($product->id)->first();
            $this->families->propagate($source);
            $source->assignCategory($source->category_id ?? $product->category_id);
        });

        return redirect()->route('inventory.families.show', $family)->with('success', $product->code.' se agregó a la familia.');
    }

    public function detach(ProductFamily $family, Product $product): RedirectResponse
    {
        abort_unless($product->product_family_id === $family->id, 404);
        $this->families->detach($product);

        return back()->with('success', $product->code.' salió de la familia. Sus datos quedan como estaban; desde ahora se edita por separado.');
    }

    public function destroy(ProductFamily $family): RedirectResponse
    {
        $this->families->dissolve($family);

        return redirect()->route('inventory.families.index')
            ->with('success', 'Familia deshecha. Los productos siguen igual, pero ahora se editan por separado.');
    }
}
