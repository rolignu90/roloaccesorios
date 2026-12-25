<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\Inventory\Concerns\NormalizesProductChannelPromos;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    use NormalizesProductChannelPromos;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products', 'code')->ignore($this->route('product')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:30'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'sale_price_with_vat' => ['required', 'numeric', 'min:0'],
            'wholesale_price_with_vat' => ['nullable', 'numeric', 'min:0'],
            ...$this->channelPromoRules(),
            'min_stock' => ['required', 'integer', 'min:0'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'is_active' => ['sometimes', 'boolean'],
            'free_shipping' => ['sometimes', 'boolean'],
            'on_demand' => ['sometimes', 'boolean'],
            'is_favorite' => ['sometimes', 'boolean'],
            'suppliers' => ['nullable', 'array'],
            'suppliers.*.supplier_id' => ['nullable', 'distinct', 'exists:suppliers,id'],
            'suppliers.*.purchase_price' => ['nullable', 'numeric', 'min:0', 'required_with:suppliers.*.supplier_id'],
            'suppliers.*.is_preferred' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'suppliers.*.supplier_id.distinct' => 'No puedes repetir el mismo proveedor en un producto.',
            'suppliers.*.purchase_price.required_with' => 'Cada proveedor debe tener su precio de compra en USD.',
            'sale_price_with_vat.required' => 'Indica el precio de venta con IVA.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->validateChannelPromos($validator));
    }

    protected function prepareForValidation(): void
    {
        $suppliers = collect($this->input('suppliers', []))
            ->map(function (array $row) {
                return [
                    'supplier_id' => $row['supplier_id'] ?? null,
                    'purchase_price' => $row['purchase_price'] ?? null,
                    'is_preferred' => ! empty($row['is_preferred']),
                ];
            })
            ->filter(fn (array $row) => filled($row['supplier_id']))
            ->values()
            ->all();

        $this->merge(array_merge($this->channelPromoPayload(), [
            'is_active' => $this->boolean('is_active'),
            'free_shipping' => $this->boolean('free_shipping'),
            'on_demand' => $this->boolean('on_demand'),
            'is_favorite' => $this->boolean('is_favorite'),
            'code' => strtoupper(trim((string) $this->input('code'))),
            'suppliers' => $suppliers,
        ]));
    }

    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if ($key !== null) {
            return $data;
        }

        unset($data['sale_price_with_vat'], $data['wholesale_price_with_vat']);
        $data['sale_price_without_vat'] = price_without_vat($this->input('sale_price_with_vat', 0));
        $wholesale = $this->input('wholesale_price_with_vat');
        $data['wholesale_price_without_vat'] = ($wholesale === null || $wholesale === '')
            ? null
            : price_without_vat($wholesale);

        return Product::legacyPromoFromChannels($data);
    }
}
