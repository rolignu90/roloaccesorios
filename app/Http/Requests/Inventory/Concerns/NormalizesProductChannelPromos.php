<?php

namespace App\Http\Requests\Inventory\Concerns;

use App\Models\Product;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait NormalizesProductChannelPromos
{
    /**
     * @return array<string, mixed>
     */
    protected function channelPromoRules(): array
    {
        $types = [Product::PROMO_AMOUNT, Product::PROMO_PERCENT];

        return [
            'promo_store' => ['sometimes', 'boolean'],
            'promo_store_type' => ['nullable', Rule::in($types)],
            'promo_store_value' => ['nullable', 'numeric', 'min:0'],
            'promo_shipping' => ['sometimes', 'boolean'],
            'promo_shipping_type' => ['nullable', Rule::in($types)],
            'promo_shipping_value' => ['nullable', 'numeric', 'min:0'],
            'promo_web' => ['sometimes', 'boolean'],
            'promo_web_type' => ['nullable', Rule::in($types)],
            'promo_web_value' => ['nullable', 'numeric', 'min:0'],
            'promo_active' => ['sometimes', 'boolean'],
            'promo_type' => ['nullable', Rule::in($types)],
            'promo_value' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function channelPromoPayload(): array
    {
        $data = [];

        foreach (Product::PROMO_CHANNELS as $meta) {
            $on = $this->boolean($meta['flag']);
            $data[$meta['flag']] = $on;
            $data[$meta['type']] = $on ? $this->input($meta['type']) : null;
            $data[$meta['value']] = $on ? $this->input($meta['value']) : null;
        }

        $data['promo_active'] = $data['promo_store'] || $data['promo_shipping'] || $data['promo_web'];

        return $data;
    }

    protected function validateChannelPromos(Validator $validator): void
    {
        foreach (Product::PROMO_CHANNELS as $meta) {
            if (! $this->boolean($meta['flag'])) {
                continue;
            }

            if (! filled($this->input($meta['type']))) {
                $validator->errors()->add($meta['type'], 'Elige si la promo es por monto o porcentaje.');
            }

            if ($this->input($meta['value']) === null || $this->input($meta['value']) === '') {
                $validator->errors()->add($meta['value'], 'Indica el valor de la promoción.');
            }

            if ($this->input($meta['type']) === Product::PROMO_PERCENT
                && (float) $this->input($meta['value']) > 100) {
                $validator->errors()->add($meta['value'], 'El porcentaje de promoción no puede ser mayor a 100.');
            }
        }
    }
}
