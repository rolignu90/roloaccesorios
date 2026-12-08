<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\BulkApplyProductPromosRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductPromoController extends Controller
{
    public function index(Request $request): View
    {
        $channelLabels = Product::promoChannelUiLabels();
        $rawChannel = $request->string('channel')->toString();
        $showAll = $rawChannel === 'all' || $request->boolean('show_all');
        $channel = $showAll ? 'any' : $rawChannel;
        if ($channel !== '' && $channel !== 'any' && ! isset($channelLabels[$channel])) {
            $channel = 'any';
        }
        if ($channel === '') {
            $channel = 'any';
        }

        $products = Product::query()
            ->when(! $request->boolean('show_inactive'), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = $request->string('q')->toString();
                $query->where(function ($inner) use ($term) {
                    $inner->where('code', 'like', "%{$term}%")
                        ->orWhere('name', 'like', "%{$term}%");
                });
            })
            ->when(! $showAll, function ($query) use ($channel) {
                if (isset(Product::PROMO_CHANNELS[$channel])) {
                    $query->where(Product::PROMO_CHANNELS[$channel]['flag'], true);

                    return;
                }

                $query->where(function ($inner) {
                    foreach (Product::PROMO_CHANNELS as $meta) {
                        $inner->orWhere($meta['flag'], true);
                    }
                });
            })
            ->orderBy('name')
            ->get();

        return view('inventory.products.bulk-promos', [
            'products' => $products,
            'channel' => $showAll ? 'all' : $channel,
            'channelLabels' => $channelLabels,
            'showAll' => $showAll,
            'vatRate' => config('sales.vat_rate'),
        ]);
    }

    public function apply(BulkApplyProductPromosRequest $request): RedirectResponse
    {
        $ids = $request->validated('product_ids');
        $channels = $request->validated('channels');
        $updated = 0;

        DB::transaction(function () use ($ids, $channels, &$updated) {
            $products = Product::query()->whereIn('id', $ids)->lockForUpdate()->get();
            foreach ($products as $product) {
                $product->applyChannelPromoActions($channels);
                $updated++;
            }
        });

        return redirect()
            ->route('inventory.products.bulk-promos', $this->redirectQuery($request))
            ->with('success', "Promos aplicadas en {$updated} producto".($updated === 1 ? '' : 's').'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function redirectQuery(Request $request): array
    {
        $channel = $request->input('channel', $request->query('channel'));
        if ($request->boolean('show_all') && ($channel === null || $channel === '' || $channel === 'any')) {
            $channel = 'all';
        }

        return array_filter([
            'q' => $request->input('q', $request->query('q')),
            'channel' => $channel,
            'show_inactive' => $request->boolean('show_inactive') ? '1' : null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
