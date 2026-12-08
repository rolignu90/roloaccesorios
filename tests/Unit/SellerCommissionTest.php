<?php

namespace Tests\Unit;

use App\Models\Seller;
use PHPUnit\Framework\TestCase;

class SellerCommissionTest extends TestCase
{
    public function test_percent_commission_uses_sales_total(): void
    {
        $result = Seller::calculateCommission(Seller::COMMISSION_PERCENT, 5, 3, 250.50);

        $this->assertSame(250.50, $result['base']);
        $this->assertSame(12.53, $result['amount']);
    }

    public function test_per_sale_commission_uses_sales_count(): void
    {
        $result = Seller::calculateCommission(Seller::COMMISSION_PER_SALE, 0.75, 12, 999.99);

        $this->assertSame(12.0, $result['base']);
        $this->assertSame(9.0, $result['amount']);
    }

    public function test_no_sales_means_no_commission(): void
    {
        $this->assertSame(0.0, Seller::calculateCommission(Seller::COMMISSION_PER_SALE, 1, 0, 0)['amount']);
        $this->assertSame(0.0, Seller::calculateCommission(Seller::COMMISSION_PERCENT, 10, 0, 0)['amount']);
    }
}
