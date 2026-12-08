<?php

namespace Tests\Unit;

use App\Services\WhatsAppOrderParser;
use Tests\TestCase;

class WhatsAppOrderParserTest extends TestCase
{
    public function test_parses_samantha_kit_order(): void
    {
        $text = <<<TXT
Carlos Sibirian
[9:09 p.m., 7/10/2026] rolo accesorios: La libertad
San Juan opico
Canton sitio grande calle principal dos casas adelante de taller de moto hernandez
[9:09 p.m., 7/10/2026] rolo accesorios: +503 6996 8523
kit protaper negro
TXT;

        $parsed = (new WhatsAppOrderParser)->parse($text, 'samantha');

        $this->assertSame('samantha', $parsed['seller']);
        $this->assertCount(1, $parsed['orders']);
        $order = $parsed['orders'][0];
        $this->assertSame('Carlos Sibirian', $order['customer']['name']);
        $this->assertSame('69968523', $order['customer']['phone']);
        $this->assertSame('La Libertad', $order['customer']['department']);
        $this->assertSame('San Juan Opico', $order['customer']['municipality']);
        $this->assertSame('KIT-PRO-N', $order['items'][0]['code']);
        $this->assertSame(1, $order['items'][0]['quantity']);
    }
}
