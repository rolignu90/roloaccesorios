<?php

namespace App\Agent\Tools;

use App\Models\Sale;

class MarkSalesReturnedTool extends MarkSalesStatusTool
{
    public function name(): string
    {
        return 'mark_sales_returned';
    }

    public function description(): string
    {
        return 'Marca ventas como devolución. El producto vuelve al stock (FIFO).';
    }

    protected function targetStatus(): string
    {
        return Sale::STATUS_RETURNED;
    }

    protected function canMark(Sale $sale): bool
    {
        return $sale->canMarkReturned();
    }

    protected function apply(Sale $sale): Sale
    {
        return $this->sales->markReturned($sale);
    }
}
