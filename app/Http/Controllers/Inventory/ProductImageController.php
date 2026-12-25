<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductImageController extends Controller
{
    public function __construct(private ProductImageService $images) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.ProductImageService::MAX_PER_PRODUCT],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
        ], [
            'photos.required' => 'Elige al menos una foto.',
            'photos.*.image' => 'Solo se aceptan fotos JPG, PNG o WebP.',
            'photos.*.mimes' => 'Solo se aceptan fotos JPG, PNG o WebP.',
            'photos.*.max' => 'Cada foto puede pesar hasta 20 MB.',
        ]);

        $room = ProductImageService::MAX_PER_PRODUCT - $product->images()->count();
        if (count($request->file('photos')) > $room) {
            throw ValidationException::withMessages([
                'photos' => 'Cada producto admite hasta '.ProductImageService::MAX_PER_PRODUCT." fotos; quedan {$room} espacios.",
            ]);
        }

        $added = 0;
        foreach ($request->file('photos') as $file) {
            $this->images->add($product, $file);
            $added++;
        }

        return back()->with('success', $added === 1 ? 'Foto agregada.' : "{$added} fotos agregadas.");
    }

    public function primary(Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless((int) $image->product_id === (int) $product->id, 404);

        DB::transaction(function () use ($product, $image) {
            $ordered = $product->images()->get()->sortBy(fn (ProductImage $row) => $row->id === $image->id ? -1 : $row->position)->values();
            foreach ($ordered as $index => $row) {
                $row->update(['position' => $index]);
            }
        });

        return back()->with('success', 'Foto principal actualizada.');
    }

    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless((int) $image->product_id === (int) $product->id, 404);
        $this->images->remove($image);

        return back()->with('success', 'Foto quitada.');
    }
}
