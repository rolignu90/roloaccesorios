<?php

namespace App\Http\Requests\Api\Agent;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWhatsAppOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'seller' => ['nullable', 'string', 'max:50'],
            'seller_id' => ['nullable', 'integer', 'exists:sellers,id'],
            'orders' => ['required', 'array', 'min:1'],
            'orders.*.external_order_id' => ['nullable', 'string', 'max:100'],
            'orders.*.walk_in' => ['sometimes', 'boolean'],
            'orders.*.authorize_return' => ['sometimes', 'boolean'],
            'orders.*.authorize_duplicate' => ['sometimes', 'boolean'],
            'orders.*.match_total' => ['sometimes', 'boolean'],
            'orders.*.match_prices' => ['sometimes', 'boolean'],
            'orders.*.has_shipping' => ['sometimes', 'boolean'],
            'orders.*.shipping_amount' => ['nullable', 'numeric', 'min:0'],
            'orders.*.shipping_carrier_id' => ['nullable', 'integer'],
            'orders.*.tnt_delivery_type' => ['nullable', 'string', 'max:32'],
            'orders.*.tnt_origin_agency_id' => ['nullable', 'integer'],
            'orders.*.tnt_destination_agency_id' => ['nullable', 'integer'],
            'orders.*.payment_method' => ['nullable', Rule::in(['cash', 'card', 'transfer', 'credit', 'other'])],
            'orders.*.target_total' => ['nullable', 'numeric', 'min:0'],
            'orders.*.notes' => ['nullable', 'string', 'max:2000'],
            'orders.*.customer' => ['required', 'array'],
            'orders.*.customer.name' => ['required', 'string', 'max:255'],
            'orders.*.customer.phone' => ['nullable', 'string', 'max:80'],
            'orders.*.customer.department' => ['nullable', 'string', 'max:100'],
            'orders.*.customer.municipality' => ['nullable', 'string', 'max:100'],
            'orders.*.customer.address' => ['nullable', 'string'],
            'orders.*.items' => ['required', 'array', 'min:1'],
            'orders.*.items.*.query' => ['nullable', 'string', 'max:255'],
            'orders.*.items.*.code' => ['nullable', 'string', 'max:100'],
            'orders.*.items.*.product_code' => ['nullable', 'string', 'max:100'],
            'orders.*.items.*.combo_code' => ['nullable', 'string', 'max:100'],
            'orders.*.items.*.quantity' => ['nullable', 'integer', 'min:1'],
            'orders.*.items.*.unit_price_with_vat' => ['nullable', 'numeric', 'min:0'],
            'orders.*.items.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->filled('seller') && ! $this->filled('seller_id')) {
                $validator->errors()->add('seller', 'Indica seller (marve, fatima, samantha) o seller_id.');
            }
        });
    }
}
