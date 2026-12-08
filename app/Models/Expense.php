<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use HasFactory;

    protected $fillable = [
        'expense_category_id',
        'expense_concept_id',
        'description',
        'amount',
        'expense_date',
        'reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(ExpenseConcept::class, 'expense_concept_id');
    }

    public function conceptLabel(): string
    {
        return $this->concept?->name ?? 'Sin concepto';
    }
}
