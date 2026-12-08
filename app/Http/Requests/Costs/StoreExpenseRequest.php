<?php

namespace App\Http\Requests\Costs;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_concept_id' => [
                Rule::requiredIf(fn () => $this->input('expense_concept_id') !== 'new'),
                'nullable',
                Rule::when($this->input('expense_concept_id') !== 'new', ['exists:expense_concepts,id']),
            ],
            'new_concept' => [
                Rule::requiredIf(fn () => $this->input('expense_concept_id') === 'new'),
                'nullable',
                'string',
                'max:120',
            ],
            'expense_category_id' => ['required', 'exists:expense_categories,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'expense_concept_id.required' => 'Elige el concepto del gasto.',
            'new_concept.required' => 'Escribe el nombre del nuevo concepto.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'new_concept' => trim((string) $this->input('new_concept')) ?: null,
            'description' => trim((string) $this->input('description')) ?: null,
        ]);
    }
}
