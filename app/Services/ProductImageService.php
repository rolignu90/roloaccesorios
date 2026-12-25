<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImageService
{
    public const MAX_PER_PRODUCT = 8;

    public const MAX_SIDE = 1600;

    public function add(Product $product, UploadedFile $file): ProductImage
    {
        $image = $this->load($file);
        $image = $this->orient($image, $file);
        $image = $this->fit($image);

        $path = "products/{$product->id}/".Str::uuid().'.webp';
        ob_start();
        imagewebp($image, null, 82);
        Storage::disk('public')->put($path, (string) ob_get_clean());
        return $product->images()->create([
            'path' => $path,
            'position' => $product->images()->exists() ? (int) $product->images()->max('position') + 1 : 0,
        ]);
    }

    public function remove(ProductImage $image): void
    {
        Storage::disk('public')->delete($image->path);
        $image->delete();
    }

    private function load(UploadedFile $file): GdImage
    {
        $data = @file_get_contents($file->getRealPath());
        $image = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['photos' => "No se pudo leer la foto {$file->getClientOriginalName()}."]);
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /** Las fotos del teléfono vienen giradas según EXIF; sin esto salen de lado. */
    private function orient(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        return imagerotate($image, $angle, 0);
    }

    private function fit(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        if ($scale >= 1) {
            return $image;
        }

        $newWidth = (int) round($width * $scale);
        $newHeight = (int) round($height * $scale);
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $resized;
    }
}
