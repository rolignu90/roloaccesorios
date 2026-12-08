<?php

namespace App\Http\Requests\Sales;

use App\Support\TntAgencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSaleShippingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shipping_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'tnt_delivery_type' => ['nullable', 'string', Rule::in(array_keys(TntAgencies::TYPE_LABELS))],
            'tnt_origin_agency_id' => ['nullable', 'integer'],
            'tnt_destination_agency_id' => [
                Rule::requiredIf(fn () => $this->input('tnt_delivery_type') === TntAgencies::TYPE_AGENCY),
                'nullable',
                'integer',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $notes = trim((string) $this->input('notes'));

        $type = TntAgencies::normalizeType($this->input('tnt_delivery_type'));

        $this->merge([
            'shipping_amount' => $this->input('shipping_amount', 0),
            'notes' => $notes !== '' ? $notes : null,
            'tnt_delivery_type' => $type,
            'tnt_origin_agency_id' => $type === TntAgencies::TYPE_AGENCY
                ? ($this->input('tnt_origin_agency_id') ?: config('tnt.default_origin_agency_id'))
                : null,
            'tnt_destination_agency_id' => $type === TntAgencies::TYPE_AGENCY
                ? $this->input('tnt_destination_agency_id')
                : null,
        ]);
    }
}
