<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SellerSettlement;
use App\Services\SellerSettlementService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class SellerCommissionController extends Controller
{
    public function __construct(
        private SellerSettlementService $settlements,
    ) {}

    public function index(Request $request): View
    {
        $periodType = $request->input('period_type', SellerSettlement::PERIOD_WEEK);
        if (! array_key_exists($periodType, SellerSettlement::PERIOD_LABELS)) {
            $periodType = SellerSettlement::PERIOD_WEEK;
        }
        $anchorDate = $request->input('anchor_date', now()->toDateString());

        $error = null;
        try {
            $period = $this->settlements->resolvePeriod($periodType, $anchorDate, $request->input('from'), $request->input('to'));
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
            $periodType = SellerSettlement::PERIOD_WEEK;
            $period = $this->settlements->resolvePeriod($periodType, $anchorDate);
        }

        $rows = $this->settlements->commissionOverview($period['from'], $period['to']);

        return view('sales.commissions.index', [
            'rows' => $rows,
            'periodType' => $periodType,
            'anchorDate' => $anchorDate,
            'from' => $period['from'],
            'to' => $period['to'],
            'error' => $error,
            'totals' => [
                'earned' => round($rows->sum('earned'), 2),
                'settled' => round($rows->sum('settled'), 2),
                'pending' => round($rows->sum('pending'), 2),
                'upcoming' => round($rows->sum('upcoming'), 2),
            ],
        ]);
    }
}
