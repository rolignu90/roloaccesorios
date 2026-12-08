<?php

namespace App\Http\Controllers\Costs;

use App\Http\Controllers\Controller;
use App\Http\Requests\Costs\StoreExpenseRequest;
use App\Http\Requests\Costs\UpdateExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseConcept;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $filtered = fn (): Builder => Expense::query()
            ->when($request->filled('from'), fn ($q) => $q->whereDate('expense_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('expense_date', '<=', $request->date('to')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('expense_category_id', $request->integer('category_id')))
            ->when($request->filled('concept_id'), fn ($q) => $request->input('concept_id') === 'none'
                ? $q->whereNull('expense_concept_id')
                : $q->where('expense_concept_id', $request->integer('concept_id')));

        $expenses = $filtered()
            ->with(['category', 'concept'])
            ->latest('expense_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $all = $filtered()->with('concept')->get(['id', 'expense_concept_id', 'description', 'amount', 'expense_date']);

        $categories = ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get();
        $concepts = ExpenseConcept::query()->orderBy('name')->get(['id', 'name']);

        return view('costs.expenses.index', [
            'expenses' => $expenses,
            'categories' => $categories,
            'concepts' => $concepts,
            'byConcept' => $this->byConcept($all),
            'topExpenses' => $all->sortByDesc(fn (Expense $e) => (float) $e->amount)->take(5)->values(),
            'grandTotal' => round((float) $all->sum('amount'), 2),
            'grandCount' => $all->count(),
        ]);
    }

    public function create(): View
    {
        return view('costs.expenses.create', $this->formData());
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        Expense::query()->create($this->payload($request->validated()));

        return redirect()
            ->route('costs.expenses.index')
            ->with('success', 'Gasto registrado correctamente.');
    }

    public function edit(Expense $expense): View
    {
        return view('costs.expenses.edit', ['expense' => $expense] + $this->formData(includeInactive: true));
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $expense->update($this->payload($request->validated()));

        return redirect()
            ->route('costs.expenses.index')
            ->with('success', 'Gasto actualizado correctamente.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return redirect()
            ->route('costs.expenses.index')
            ->with('success', 'Gasto eliminado correctamente.');
    }

    /**
     * @return array{categories: Collection, concepts: Collection}
     */
    private function formData(bool $includeInactive = false): array
    {
        return [
            'categories' => ExpenseCategory::query()
                ->when(! $includeInactive, fn ($q) => $q->where('is_active', true))
                ->orderBy('name')
                ->get(),
            'concepts' => ExpenseConcept::query()->forPicker()->get(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        if (($data['expense_concept_id'] ?? null) === 'new') {
            $concept = ExpenseConcept::query()->firstOrCreate(
                ['name' => $data['new_concept']],
                ['expense_category_id' => $data['expense_category_id'], 'is_active' => true],
            );
        } else {
            $concept = ExpenseConcept::query()->find($data['expense_concept_id'] ?? null);
        }

        $data['expense_concept_id'] = $concept?->id;
        $data['description'] = $data['description'] ?: ($concept?->name ?? 'Gasto');
        unset($data['new_concept']);

        return $data;
    }

    /**
     * @param  Collection<int, Expense>  $expenses
     * @return Collection<int, object>
     */
    private function byConcept(Collection $expenses): Collection
    {
        $grand = max(0.01, (float) $expenses->sum('amount'));

        return $expenses
            ->groupBy(fn (Expense $e) => $e->expense_concept_id ?: 'none')
            ->map(function (Collection $rows, $key) use ($grand) {
                $total = round((float) $rows->sum('amount'), 2);

                return (object) [
                    'concept_id' => $key,
                    'name' => $rows->first()->concept?->name ?? 'Sin concepto',
                    'count' => $rows->count(),
                    'total' => $total,
                    'share' => round($total / $grand * 100, 1),
                    'average' => round($total / max(1, $rows->count()), 2),
                    'last_date' => $rows->max('expense_date'),
                ];
            })
            ->sortByDesc('total')
            ->values();
    }
}
