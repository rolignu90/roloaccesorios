<?php

namespace Tests\Unit;

use App\Support\TntAgencies;
use Tests\TestCase;

class TntAgenciesTest extends TestCase
{
    public function test_finds_ilobasco_agency_from_address(): void
    {
        $agency = TntAgencies::findFromText(
            'Agencia T&T Express Ilobasco (retira en agencia)',
            'Ilobasco',
            'Cabañas',
        );

        $this->assertNotNull($agency);
        $this->assertSame(901, $agency['id']);
        $this->assertSame('Agencia Ilobasco', $agency['name']);
    }

    public function test_ignores_home_address_without_agencia(): void
    {
        $this->assertFalse(TntAgencies::mentionsAgency('Colonia Las Palmeras casa 13, Sonsonate'));
        $this->assertNull(TntAgencies::findFromText('Colonia Las Palmeras casa 13', 'Sonsonate', 'Sonsonate'));
    }

    public function test_prefers_agencia_over_hub_in_same_city(): void
    {
        $agency = TntAgencies::findForMunicipality('San Vicente', 'San Vicente');

        $this->assertNotNull($agency);
        $this->assertSame(1001, $agency['id']);
    }
}
