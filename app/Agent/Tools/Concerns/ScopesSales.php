<?php

namespace App\Agent\Tools\Concerns;

use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Models\Sale;
use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;

trait ScopesSales
{
    /**
     * Sin sales.view_all, un usuario solo ve las ventas de su vendedor (igual que en la web).
     *
     * @param  Builder<Sale>  $query
     */
    protected function scopeVisible(Builder $query, ToolContext $ctx): Builder
    {
        if ($ctx->can('sales.view_all')) {
            return $query;
        }

        $sellerId = $ctx->user?->seller_id;
        if (! $sellerId) {
            throw new ToolException('Tu usuario no tiene vendedor asignado ni permiso para ver todas las ventas.');
        }

        return $query->where('seller_id', $sellerId);
    }

    protected function sellerByReference(string $reference): Seller
    {
        $key = mb_strtolower(trim($reference));
        $map = config('whatsapp.sellers', []);

        $seller = match (true) {
            ctype_digit($key) => Seller::query()->find((int) $key),
            isset($map[$key]) => Seller::query()->find((int) $map[$key]),
            default => Seller::query()->whereRaw('LOWER(name) = ?', [$key])->first()
                ?? Seller::query()->where('code', strtoupper($key))->first(),
        };

        if (! $seller) {
            throw new ToolException("No encontré el vendedor «{$reference}».");
        }

        return $seller;
    }

    protected function saleUrl(Sale $sale): string
    {
        return rtrim((string) config('app.url'), '/').'/sales/sales/'.$sale->id;
    }

    /**
     * @return array<string, mixed>
     */
    protected function saleRow(Sale $sale): array
    {
        return [
            'number' => $sale->number,
            'sold_at' => $sale->sold_at?->format('Y-m-d H:i'),
            'customer' => $sale->customer?->name,
            'phone' => $sale->customer?->phone,
            'place' => trim(($sale->customer?->municipality ?? '').', '.($sale->customer?->department ?? ''), ', ') ?: null,
            'seller' => $sale->seller?->name,
            'status' => $sale->status,
            'status_label' => $sale->statusLabel(),
            'total' => round((float) $sale->total, 2),
            'shipping_amount' => round((float) $sale->shipping_amount, 2),
            'courier_status' => $sale->sistrack_shipping_status,
            'tracking' => $sale->courier_tracking_code,
            'items' => $sale->items->map(fn ($item) => [
                'code' => $item->product?->code,
                'quantity' => (int) $item->quantity,
                'line_total' => round((float) $item->line_total, 2),
            ])->all(),
            'url' => $this->saleUrl($sale),
        ];
    }
}
