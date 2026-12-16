@php
    $expense = $expense ?? null;
    $selectedConcept = (string) old('expense_concept_id', $expense?->expense_concept_id);
@endphp
<div class="form-section">
    <h2 class="form-section-title">Qué se pagó</h2>
    <div class="grid-2">
        <x-field label="Concepto" for="expense_concept_id" required hint="Los más usados aparecen primero.">
            <select id="expense_concept_id" name="expense_concept_id" required data-expense-concept>
                <option value="">— Elige el gasto —</option>
                @foreach ($concepts as $concept)
                    <option value="{{ $concept->id }}" data-category="{{ $concept->expense_category_id }}" @selected($selectedConcept === (string) $concept->id)>
                        {{ $concept->name }}{{ $concept->expenses_count ? ' ('.$concept->expenses_count.')' : '' }}
                    </option>
                @endforeach
                <option value="new" @selected($selectedConcept === 'new')>+ Otro concepto…</option>
            </select>
        </x-field>
        <x-field label="Nombre del nuevo concepto" for="new_concept" required hint="Se guarda y aparecerá en la lista la próxima vez." data-new-concept :hidden="$selectedConcept !== 'new'">
            <input id="new_concept" type="text" name="new_concept" value="{{ old('new_concept') }}" placeholder="Ej. Mantenimiento de moto" maxlength="120">
        </x-field>
    </div>
    <div class="grid-2">
        <x-field label="Categoría" for="expense_category_id" required hint="Se llena sola según el concepto; puedes cambiarla.">
            <select id="expense_category_id" name="expense_category_id" required>
                <option value="">— Selecciona —</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('expense_category_id', $expense?->expense_category_id) == $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Fecha" for="expense_date" required>
            <input id="expense_date" type="date" name="expense_date" value="{{ old('expense_date', optional($expense?->expense_date)->toDateString() ?? now()->toDateString()) }}" required>
        </x-field>
    </div>
    <x-field label="Detalle (opcional)" for="description" hint="Si lo dejas vacío se usa el nombre del concepto.">
        <input id="description" type="text" name="description" value="{{ old('description', $expense?->description) }}" placeholder="Ej. semana del 20 al 26, campaña de octubre…">
    </x-field>
</div>
<div class="form-section">
    <h2 class="form-section-title">Pago</h2>
    <div class="grid-2">
        <x-field label="Monto pagado" for="amount" required hint="En dólares (USD).">
            <input id="amount" type="number" min="0.01" step="0.01" name="amount" value="{{ old('amount', $expense?->amount) }}" required>
        </x-field>
        <x-field label="Referencia" for="reference">
            <input id="reference" type="text" name="reference" value="{{ old('reference', $expense?->reference) }}">
        </x-field>
    </div>
    <x-field label="Notas" for="notes">
        <textarea id="notes" name="notes">{{ old('notes', $expense?->notes) }}</textarea>
    </x-field>
</div>

<script>
(() => {
    const concept = document.querySelector('[data-expense-concept]');
    const category = document.getElementById('expense_category_id');
    const newBox = document.querySelector('[data-new-concept]');
    const newInput = document.getElementById('new_concept');
    if (!concept || !category) return;

    const setCategory = (value) => {
        if (!value) return;
        if (category.tomselect) category.tomselect.setValue(value, true);
        else category.value = value;
    };

    const sync = (fillCategory) => {
        const isNew = concept.value === 'new';
        if (newBox) newBox.hidden = !isNew;
        if (newInput) newInput.required = isNew;
        if (fillCategory && !isNew) {
            setCategory(concept.selectedOptions[0]?.dataset.category || '');
        }
        if (isNew) newInput?.focus();
    };

    concept.addEventListener('change', () => sync(true));
    if (concept.tomselect) concept.tomselect.on('change', () => sync(true));
    sync(false);
})();
</script>
