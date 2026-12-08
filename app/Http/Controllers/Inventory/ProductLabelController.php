<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\LabelZpl;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductLabelController extends Controller
{
    /** page_width = paper/roll width; width = each label; columns labels side by side per row; zpl = direct printing supported. */
    public const SIZES = [
        '2x1x2' => ['label' => '2" × 1" · 2 por fila (rollo 4")', 'page_width' => 101.6, 'width' => 50.8, 'height' => 25.4, 'columns' => 2, 'gap' => 0, 'zpl' => true],
        '100x38x2' => ['label' => '100 × 38 mm · 2 por fila (49 × 38 c/u)', 'page_width' => 100, 'width' => 49, 'height' => 38, 'columns' => 2, 'gap' => 2],
        '2x1' => ['label' => '2" × 1" (50.8 × 25.4 mm)', 'page_width' => 50.8, 'width' => 50.8, 'height' => 25.4, 'columns' => 1, 'gap' => 0],
        '50x30' => ['label' => '50 × 30 mm', 'page_width' => 50, 'width' => 50, 'height' => 30, 'columns' => 1, 'gap' => 0],
        '40x25' => ['label' => '40 × 25 mm', 'page_width' => 40, 'width' => 40, 'height' => 25, 'columns' => 1, 'gap' => 0],
        '58x40' => ['label' => '58 × 40 mm', 'page_width' => 58, 'width' => 58, 'height' => 40, 'columns' => 1, 'gap' => 0],
    ];

    public const DEFAULT_SIZE = '2x1x2';

    private const MAX_LABELS = 1000;

    public function index(Request $request): Response
    {
        $data = $request->validate([
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:500'],
            'copies' => ['nullable', 'integer', 'min:1', 'max:500'],
            'size' => ['nullable', 'string'],
        ]);

        $quantities = collect($data['items'] ?? [])->map(fn ($qty) => (int) $qty);
        foreach ($data['ids'] ?? [] as $id) {
            $quantities->put((int) $id, $quantities->get((int) $id, (int) ($data['copies'] ?? 1)));
        }

        $products = Product::query()
            ->whereIn('id', $quantities->keys())
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $sizeKey = array_key_exists($data['size'] ?? '', self::SIZES)
            ? $data['size']
            : (array_key_exists((string) $request->cookie('label_size'), self::SIZES) ? $request->cookie('label_size') : self::DEFAULT_SIZE);
        $total = min(self::MAX_LABELS, $products->sum(fn (Product $p) => $quantities->get($p->id, 0)));

        $labels = [];
        foreach ($products as $product) {
            for ($i = 0; $i < (int) $quantities->get($product->id, 0) && count($labels) < self::MAX_LABELS; $i++) {
                $labels[] = $product;
            }
        }

        $rows = array_chunk($labels, self::SIZES[$sizeKey]['columns']);

        return response()->view('inventory.products.labels', [
            'products' => $products,
            'quantities' => $quantities,
            'sizes' => self::SIZES,
            'sizeKey' => $sizeKey,
            'size' => self::SIZES[$sizeKey],
            'total' => $total,
            'rows' => $rows,
            'zpl' => (self::SIZES[$sizeKey]['zpl'] ?? false) && $labels !== [] ? LabelZpl::rows($rows) : null,
            'printAgentUrl' => config('services.print_agent.url'),
            'truncated' => $products->sum(fn (Product $p) => $quantities->get($p->id, 0)) > self::MAX_LABELS,
            'maxLabels' => self::MAX_LABELS,
        ])->withCookie(cookie()->forever('label_size', $sizeKey));
    }
}
