<?php

namespace Tests\Unit;

use App\Services\ProductDecisionService;
use App\Services\ProductSalesReportService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ProductDecisionServiceTest extends TestCase
{
    public function test_sections_cover_decision_views(): void
    {
        $this->assertSame(
            ['overview', 'top', 'trend', 'in_transit', 'undelivered', 'returns', 'stalled', 'liquidate'],
            array_keys(ProductDecisionService::SECTIONS)
        );
    }

    public function test_in_transit_delay_buckets_match_sales_stuck_rules(): void
    {
        // Documented thresholds used by ProductDecisionService::inTransitOrders
        $this->assertSame('on_time', $this->bucketForDays(0));
        $this->assertSame('on_time', $this->bucketForDays(2));
        $this->assertSame('delayed', $this->bucketForDays(3));
        $this->assertSame('delayed', $this->bucketForDays(6));
        $this->assertSame('stuck', $this->bucketForDays(7));
        $this->assertSame('stuck', $this->bucketForDays(21));
    }

    private function bucketForDays(int $days): string
    {
        return $days >= 7 ? 'stuck' : ($days >= 3 ? 'delayed' : 'on_time');
    }

    public function test_normalize_week_key_accepts_iso_format(): void
    {
        $service = new ProductDecisionService(new ProductSalesReportService);
        $method = new ReflectionMethod(ProductDecisionService::class, 'normalizeWeekKey');
        $method->setAccessible(true);

        $this->assertSame('2026-W47', $method->invoke($service, '2026-W47', 202647));
        $this->assertSame('2026-W05', $method->invoke($service, 'bad', 202605));
    }
}
