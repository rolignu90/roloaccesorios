<?php

namespace App\Http\Requests\Inventory;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkClearProductPromosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'clear_channel' => ['required', 'string', Rule::in(array_keys(Product::PROMO_CHANNELS))],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'clear_channel.required' => 'Elige el canal a limpiar.',
            'clear_channel.in' => 'Canal de promoción inválido.',
            'product_ids.required' => 'Selecciona al menos un producto.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $ids = collect($this->input('product_ids', []))
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $this->merge(['product_ids' => $ids]);
    }
}
