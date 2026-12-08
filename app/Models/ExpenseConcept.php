<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseConcept extends Model
{
    protected $fillable = [
        'name',
        'expense_category_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Activos, los más usados primero. */
    public function scopeForPicker(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->withCount('expenses')
            ->orderByDesc('expenses_count')
            ->orderBy('name');
    }
}
