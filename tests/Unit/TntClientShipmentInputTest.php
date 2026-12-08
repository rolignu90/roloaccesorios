<?php

namespace Tests\Unit;

use App\Services\TntClient;
use App\Support\TntAgencies;
use Tests\TestCase;

class TntClientShipmentInputTest extends TestCase
{
    public function test_defaults_to_door_to_door(): void
    {
        $input = TntClient::buildShipmentCreateInput([
            'Recipient' => 12,
            'declared_value' => 9,
            'description' => 'Navi',
            'batches' => 1,
        ]);

        $this->assertSame('DOOR_TO_DOOR', $input['deliveryType']);
        $this->assertArrayNotHasKey('destinationAgencyId', $input);
    }

    public function test_agency_to_agency_includes_origin_and_destination(): void
    {
        $input = TntClient::buildShipmentCreateInput([
            'Recipient' => 12,
            'declared_value' => 9,
            'description' => 'Navi',
            'delivery_type' => TntAgencies::TYPE_AGENCY,
            'origin_agency_id' => 606,
            'destination_agency_id' => 901,
        ]);

        $this->assertSame('AGENCY_TO_AGENCY', $input['deliveryType']);
        $this->assertSame(606, $input['originAgencyId']);
        $this->assertSame(901, $input['destinationAgencyId']);
    }
}
