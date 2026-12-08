<?php

namespace Tests\Unit;

use App\Support\WhatsAppGeoCatalog;
use Tests\TestCase;

class WhatsAppGeoCatalogTest extends TestCase
{
    public function test_resolves_case_insensitive_classic_pair(): void
    {
        $geo = WhatsAppGeoCatalog::resolve('La libertad', 'San Juan opico');

        $this->assertSame('La Libertad', $geo['department']);
        $this->assertSame('San Juan Opico', $geo['municipality']);
    }

    public function test_guesses_from_pasted_address(): void
    {
        $text = "Carlos Sibirian\nLa libertad\nSan Juan opico\nCanton sitio grande calle principal\n+503 6996 8523";
        $geo = WhatsAppGeoCatalog::guessFromText($text);

        $this->assertSame('La Libertad', $geo['department']);
        $this->assertSame('San Juan Opico', $geo['municipality']);
        $this->assertStringContainsString('sitio grande', mb_strtolower($geo['address']));
    }

    public function test_santo_tomas_maps_to_san_salvador(): void
    {
        $geo = WhatsAppGeoCatalog::resolve(null, 'Santo Tomás');
        $this->assertSame('San Salvador', $geo['department']);
        $this->assertSame('Santo Tomás', $geo['municipality']);
    }
}
