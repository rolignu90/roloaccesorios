<?php

namespace App\Http\Requests\Inventory;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkApplyProductPromosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $types = [Product::PROMO_AMOUNT, Product::PROMO_PERCENT];
        $actions = ['keep', 'off', 'on'];
        $rules = [
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ];

        foreach (array_keys(Product::PROMO_CHANNELS) as $channel) {
            $rules["channels.{$channel}.action"] = ['required', Rule::in($actions)];
            $rules["channels.{$channel}.type"] = ['nullable', Rule::in($types)];
            $rules["channels.{$channel}.value"] = ['nullable', 'numeric', 'min:0'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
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

        $channels = [];
        foreach (array_keys(Product::PROMO_CHANNELS) as $channel) {
            $row = $this->input("channels.{$channel}", []);
            if (! is_array($row)) {
                $row = [];
            }
            $action = (string) ($row['action'] ?? 'keep');
            $channels[$channel] = [
                'action' => $action,
                'type' => $action === 'on' ? ($row['type'] ?? Product::PROMO_AMOUNT) : null,
                'value' => $action === 'on'
                    ? (($row['value'] ?? '') === '' ? null : $row['value'])
                    : null,
            ];
        }

        $this->merge([
            'product_ids' => $ids,
            'channels' => $channels,
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $channels = $this->input('channels', []);
            $labels = Product::promoChannelUiLabels();

            foreach ($channels as $channel => $row) {
                if (($row['action'] ?? 'keep') !== 'on') {
                    continue;
                }

                $label = $labels[$channel] ?? $channel;
                if (($row['value'] ?? null) === null || $row['value'] === '') {
                    $validator->errors()->add(
                        "channels.{$channel}.value",
                        "Indica el valor de la promo en {$label}."
                    );
                }

                if (($row['type'] ?? null) === Product::PROMO_PERCENT
                    && (float) ($row['value'] ?? 0) > 100) {
                    $validator->errors()->add(
                        "channels.{$channel}.value",
                        "El descuento % de {$label} no puede superar 100."
                    );
                }
            }

            $hasChange = collect($channels)->contains(fn ($row) => ($row['action'] ?? 'keep') !== 'keep');
            if (! $hasChange) {
                $validator->errors()->add(
                    'channels',
                    'Elige al menos un canal para desactivar o activar/editar.'
                );
            }
        });
    }
}
