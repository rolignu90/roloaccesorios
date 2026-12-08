<?php

namespace Tests\Unit;

use App\Services\SalesControlService;
use PHPUnit\Framework\TestCase;

class MessengerSettlementTest extends TestCase
{
    public function test_gordito_keeps_shipping_and_remits_the_rest(): void
    {
        $settlement = SalesControlService::messengerSettlement(
            total: 8.50,
            carrierShippingCost: 3.00,
            commission: 0,
            shippingCharged: 3.00,
            hasShipping: true,
        );

        $this->assertSame(3.00, $settlement['fee']);
        $this->assertSame(5.50, $settlement['due']);
    }

    public function test_falls_back_to_charged_shipping_when_carrier_cost_is_missing(): void
    {
        $settlement = SalesControlService::messengerSettlement(
            total: 14.00,
            carrierShippingCost: 0,
            commission: 0,
            shippingCharged: 3.00,
            hasShipping: true,
        );

        $this->assertSame(3.00, $settlement['fee']);
        $this->assertSame(11.00, $settlement['due']);
    }

    public function test_returned_sale_does_not_settle(): void
    {
        $settlement = SalesControlService::messengerSettlement(
            total: 8.50,
            carrierShippingCost: 3.00,
            commission: 0,
            shippingCharged: 3.00,
            hasShipping: true,
            collectable: false,
        );

        $this->assertSame(0.0, $settlement['fee']);
        $this->assertSame(0.0, $settlement['due']);
    }

    public function test_due_never_goes_negative(): void
    {
        $settlement = SalesControlService::messengerSettlement(
            total: 2.00,
            carrierShippingCost: 3.00,
            commission: 0.50,
            shippingCharged: 3.00,
            hasShipping: true,
        );

        $this->assertSame(3.50, $settlement['fee']);
        $this->assertSame(0.0, $settlement['due']);
    }
}
