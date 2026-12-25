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

    public function test_keeps_stated_department_when_municipality_belongs_elsewhere(): void
    {
        $this->assertNull(WhatsAppGeoCatalog::resolve('Cuscatlán', 'El Paraíso'));
        $this->assertNull(WhatsAppGeoCatalog::resolve('Cuscatlán', 'La Esperanza'));
    }

    public function test_keeps_valid_pair_in_stated_department(): void
    {
        $geo = WhatsAppGeoCatalog::resolve('Chalatenango', 'El Paraíso');

        $this->assertSame('Chalatenango', $geo['department']);
        $this->assertSame('El Paraíso', $geo['municipality']);
    }

    public function test_unique_municipality_can_fill_missing_department(): void
    {
        $geo = WhatsAppGeoCatalog::resolve(null, 'El Paraíso');

        $this->assertSame('Chalatenango', $geo['department']);
        $this->assertSame('El Paraíso', $geo['municipality']);
    }

    public function test_ambiguous_municipality_without_department_is_rejected(): void
    {
        $this->assertNull(WhatsAppGeoCatalog::resolve(null, 'El Carmen'));

        $geo = WhatsAppGeoCatalog::resolve('La Unión', 'El Carmen');
        $this->assertSame('La Unión', $geo['department']);
        $this->assertSame('El Carmen', $geo['municipality']);
    }

    public function test_alias_does_not_override_stated_department(): void
    {
        $this->assertNull(WhatsAppGeoCatalog::resolve('Cuscatlán', 'Santo Tomás'));
    }

    public function test_cuscatlan_canton_in_address_does_not_become_chalatenango(): void
    {
        $text = "Bryan Alexis García Segura\nCuscatlán\nLa Esperanza\nCantón La Esperanza zona 3, El Paraíso punto de las conster\n76079810";
        $geo = WhatsAppGeoCatalog::guessFromText($text);

        $this->assertNull($geo);
    }
}
