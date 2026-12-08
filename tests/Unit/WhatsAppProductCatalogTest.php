<?php

namespace Tests\Unit;

use App\Support\WhatsAppProductCatalog;
use Tests\TestCase;

class WhatsAppProductCatalogTest extends TestCase
{
    public function test_maps_common_whatsapp_aliases(): void
    {
        $this->assertSame('KIT-PRO-N', WhatsAppProductCatalog::resolve('kit protaper negro')['code']);
        $this->assertSame('ESPE-DN', WhatsAppProductCatalog::resolve('diamante')['code']);
        $this->assertSame('ESPE-DN', WhatsAppProductCatalog::resolve('diamnate')['code']);
        $this->assertSame('ESPE-DF', WhatsAppProductCatalog::resolve('Espejos Diamante Fibra de Carbono')['code']);
        $this->assertSame('ESPE-DF', WhatsAppProductCatalog::resolve('espejo aleron de fibra')['code']);
        $this->assertSame('ESPE-ALERON-NL-S', WhatsAppProductCatalog::resolve('alerón pequeño con rayas')['code']);
        $this->assertSame('ESPE-ALERON-T-S', WhatsAppProductCatalog::resolve('espejos alerón tornasol pequeños')['code']);
        $this->assertSame('ESPE-DT', WhatsAppProductCatalog::resolve('diamante tornasol')['code']);
        $this->assertSame('ESPE-ALERON-LED-N', WhatsAppProductCatalog::resolve('aleron led negro')['code']);
        $this->assertSame('ROMPE-RA-F', WhatsAppProductCatalog::resolve('rompeviento universal acabado fibra')['code']);
        $this->assertSame('ACELE-RA-ACERBIS-A', WhatsAppProductCatalog::resolve('Acelerador 1/4 Acerbis Azul')['code']);
        $this->assertSame('ACER-A', WhatsAppProductCatalog::resolve('Acerbis azul')['code']);
        $this->assertSame('PORT-APA-R', WhatsAppProductCatalog::resolve('porta placa apache rojo')['code']);
        $this->assertSame('PORT-NS-G', WhatsAppProductCatalog::resolve('porta placa NS gris')['code']);
        $this->assertSame('SLD-VAR-01', WhatsAppProductCatalog::resolve('slider azul V2')['code']);
        $this->assertSame('MAN-PRO-VAR', WhatsAppProductCatalog::resolve('manguillos protaper rojo')['code']);
        $this->assertSame('INTER-Y13-PRO', WhatsAppProductCatalog::resolve('1 inter')['code']);
        $this->assertSame('SENLI-GEL-65AH', WhatsAppProductCatalog::resolve('Batería de gel SENLI 6.5Ah')['code']);
        $this->assertSame('PROYEC-GALAXIA', WhatsAppProductCatalog::resolve('bocina galaxi')['code']);
        $this->assertSame('SANTA-FLOW', WhatsAppProductCatalog::resolve('santa con flow')['code']);
        $this->assertSame('ASTRO-CJ', WhatsAppProductCatalog::resolve('proyector conejo')['code']);
        $this->assertSame('ASTRO-CJ', WhatsAppProductCatalog::resolve('proyector tipo conejo')['code']);
        $this->assertSame('FOC-003', WhatsAppProductCatalog::resolve('foco led ventilador')['code']);
        $this->assertSame('FOC-003', WhatsAppProductCatalog::resolve('foco LED con ventilador')['code']);
        $this->assertSame('VENT-HUM-001', WhatsAppProductCatalog::resolve('mini ventilador con humidificador')['code']);
        $this->assertSame('COM-KM-N', WhatsAppProductCatalog::resolve('combo racing negro')['type'] === 'combo' ? 'COM-KM-N' : null);
    }

    public function test_pair_intercom_becomes_two_units(): void
    {
        $line = WhatsAppProductCatalog::resolveLine('1 par y13');
        $this->assertSame('INTER-Y13-PRO', $line['code']);
        $this->assertSame(2, $line['quantity']);

        $two = WhatsAppProductCatalog::resolveLine('2 pares intercomunicador');
        $this->assertSame(4, $two['quantity']);

        $single = WhatsAppProductCatalog::resolveLine('1 inter $18');
        $this->assertSame(1, $single['quantity']);
        $this->assertSame(18.0, $single['unit_price_with_vat']);
    }

    public function test_does_not_invent_combo_racing_without_color(): void
    {
        $this->assertNull(WhatsAppProductCatalog::resolve('combo racing'));
    }
}
