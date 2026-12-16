<?php

namespace App\Agent\Tools;

use App\Models\Sale;

class MarkSalesDeliveredTool extends MarkSalesStatusTool
{
    public function name(): string
    {
        return 'mark_sales_delivered';
    }

    public function description(): string
    {
        return 'Marca ventas como entregadas.';
    }

    protected function targetStatus(): string
    {
        return Sale::STATUS_DELIVERED;
    }

    protected function canMark(Sale $sale): bool
    {
        return $sale->canMarkDelivered();
    }

    protected function apply(Sale $sale): Sale
    {
        return $this->sales->markDelivered($sale);
    }
}
