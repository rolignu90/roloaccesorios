<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request): View
    {
        $tree = Category::query()->roots()
            ->withCount('products')
            ->with(['children' => fn ($q) => $q->withCount('products')])
            ->get();

        $selected = $request->filled('category')
            ? Category::query()->with('parent')->find($request->integer('category'))
            : null;

        $inCategory = $selected
            ? $this->rows(Product::query()->where('category_id', $selected->id)->with('family')->orderBy('name')->get())
            : collect();

        $available = $selected
            ? $this->rows(Product::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('category_id')->orWhere('category_id', '!=', $selected->id))
                ->when(! $request->boolean('all'), fn ($q) => $q->whereNull('category_id'))
                ->when($request->filled('q'), function ($query) use ($request) {
                    $term = $request->string('q')->toString();
                    $query->where(fn ($inner) => $inner->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
                })
                ->with(['family', 'category.parent'])
                ->orderBy('name')
                ->get())
            : collect();

        $uncategorized = Product::query()->where('is_active', true)->whereNull('category_id')
            ->get(['id', 'product_family_id'])
            ->unique(fn (Product $p) => $p->product_family_id ? 'f'.$p->product_family_id : 'p'.$p->id)
            ->count();

        return view('inventory.categories.index', compact('tree', 'selected', 'inCategory', 'available', 'uncategorized'));
    }

    public function store(Request $request): RedirectResponse
    {
        $category = Category::query()->create($this->validated($request));

        return redirect()->route('inventory.categories.index', ['category' => $category->id])
            ->with('success', "Categoría «{$category->name}» creada.");
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);
        if ($category->children()->exists() && $data['parent_id'] !== null) {
            return back()->withErrors(['parent_id' => 'Esta categoría tiene subcategorías; no puede quedar dentro de otra.']);
        }
        $category->update($data);

        return redirect()->route('inventory.categories.index', ['category' => $category->id])
            ->with('success', 'Categoría actualizada.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->children()->exists()) {
            return back()->withErrors(['category' => 'Primero borra o mueve sus subcategorías.']);
        }

        $count = $category->products()->count();
        $category->delete();

        return redirect()->route('inventory.categories.index', array_filter(['category' => $category->parent_id]))
            ->with('success', "Categoría «{$category->name}» borrada.".($count ? " {$count} producto(s) quedaron sin categoría." : ''));
    }

    public function assign(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ], [
            'product_ids.required' => 'Selecciona al menos un producto.',
        ]);

        $updated = DB::transaction(fn () => Product::query()->whereKey($data['product_ids'])->get()
            ->sum(fn (Product $product) => $product->assignCategory($category->id)));

        return redirect()->route('inventory.categories.index', ['category' => $category->id])
            ->with('success', "{$updated} producto(s) agregados a «{$category->name}».");
    }

    public function unassign(Category $category, Product $product): RedirectResponse
    {
        abort_unless($product->category_id === $category->id, 404);
        $product->assignCategory(null);

        return redirect()->route('inventory.categories.index', ['category' => $category->id])
            ->with('success', ($product->family?->name ?? $product->name).' quedó sin categoría.');
    }

    /**
     * @return array{name: string, parent_id: ?int, sort_order: int}
     */
    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->whereNull('parent_id'),
                Rule::notIn(array_filter([$category?->id])),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'parent_id.exists' => 'Solo hay dos niveles: la categoría padre debe ser una principal.',
            'parent_id.not_in' => 'Una categoría no puede estar dentro de sí misma.',
        ]);

        return [
            'name' => trim($data['name']),
            'parent_id' => isset($data['parent_id']) ? (int) $data['parent_id'] : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    /**
     * Una fila por ficha de tienda: las variantes de una familia van juntas.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, array{product: Product, name: string, codes: string, variants: int}>
     */
    private function rows(Collection $products): Collection
    {
        return $products
            ->groupBy(fn (Product $p) => $p->product_family_id ? 'f'.$p->product_family_id : 'p'.$p->id)
            ->map(fn (Collection $group) => [
                'product' => $group->first(),
                'name' => $group->first()->family?->name ?? $group->first()->name,
                'codes' => $group->pluck('code')->implode(', '),
                'variants' => $group->count(),
            ])
            ->sortBy('name')
            ->values();
    }
}
