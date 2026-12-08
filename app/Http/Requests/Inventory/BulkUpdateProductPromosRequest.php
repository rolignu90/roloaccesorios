<?php

namespace App\Http\Requests\Inventory;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateProductPromosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $types = [Product::PROMO_AMOUNT, Product::PROMO_PERCENT];

        return [
            'products' => ['required', 'array', 'min:1'],
            'products.*.id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'products.*.promo_store' => ['sometimes', 'boolean'],
            'products.*.promo_store_type' => ['nullable', Rule::in($types)],
            'products.*.promo_store_value' => ['nullable', 'numeric', 'min:0'],
            'products.*.promo_shipping' => ['sometimes', 'boolean'],
            'products.*.promo_shipping_type' => ['nullable', Rule::in($types)],
            'products.*.promo_shipping_value' => ['nullable', 'numeric', 'min:0'],
            'products.*.promo_web' => ['sometimes', 'boolean'],
            'products.*.promo_web_type' => ['nullable', Rule::in($types)],
            'products.*.promo_web_value' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'products.required' => 'No hay productos para actualizar.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $products = collect($this->input('products', []))
            ->filter(fn ($row) => is_array($row) && ! empty($row['id']))
            ->map(function (array $row) {
                $normalized = ['id' => (int) $row['id']];

                foreach (Product::PROMO_CHANNELS as $meta) {
                    $on = filter_var($row[$meta['flag']] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $normalized[$meta['flag']] = $on;
                    $normalized[$meta['type']] = $on ? ($row[$meta['type']] ?? Product::PROMO_AMOUNT) : null;
                    $normalized[$meta['value']] = $on
                        ? (($row[$meta['value']] ?? '') === '' ? null : $row[$meta['value']])
                        : null;
                }

                return $normalized;
            })
            ->values()
            ->all();

        $this->merge(['products' => $products]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach ($this->input('products', []) as $index => $row) {
                foreach (Product::PROMO_CHANNELS as $meta) {
                    if (! ($row[$meta['flag']] ?? false)) {
                        continue;
                    }

                    if (($row[$meta['value']] ?? null) === null || $row[$meta['value']] === '') {
                        $validator->errors()->add(
                            "products.$index.{$meta['value']}",
                            'Indica el valor de la promoción.'
                        );
                    }

                    if (($row[$meta['type']] ?? null) === Product::PROMO_PERCENT
                        && (float) ($row[$meta['value']] ?? 0) > 100) {
                        $validator->errors()->add(
                            "products.$index.{$meta['value']}",
                            'El descuento % no puede superar 100.'
                        );
                    }
                }
            }
        });
    }
}
