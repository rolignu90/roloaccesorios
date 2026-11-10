<?php

namespace Tests\Unit;

use App\Support\PhoneNumbers;
use Tests\TestCase;

class PhoneNumbersTest extends TestCase
{
    public function test_splits_slash_separated_salvadoran_numbers(): void
    {
        $raw = '60758826 / 76065806';

        $this->assertSame(['60758826', '76065806'], PhoneNumbers::tokens($raw));
        $this->assertSame('60758826', PhoneNumbers::primary($raw));
        $this->assertSame(['76065806'], PhoneNumbers::secondary($raw));
        $this->assertSame('Número secundario: 76065806', PhoneNumbers::secondaryNote($raw));
    }

    public function test_keeps_a_single_number_without_secondary_note(): void
    {
        $this->assertSame('61402907', PhoneNumbers::primary('61402907'));
        $this->assertSame([], PhoneNumbers::secondary('61402907'));
        $this->assertNull(PhoneNumbers::secondaryNote('61402907'));
        $this->assertSame('Pedido WhatsApp', PhoneNumbers::appendSecondaryToNotes('Pedido WhatsApp', '61402907'));
    }

    public function test_strips_country_code_and_lists_multiple_secondaries(): void
    {
        $raw = '+503 69968523, 503 72206102 / 74930093';

        $this->assertSame(['69968523', '72206102', '74930093'], PhoneNumbers::tokens($raw));
        $this->assertSame('Números secundarios: 72206102 / 74930093', PhoneNumbers::secondaryNote($raw));
    }

    public function test_appends_secondary_number_to_observations(): void
    {
        $notes = PhoneNumbers::appendSecondaryToNotes("Pedido WhatsApp", '60758826 / 76065806');

        $this->assertSame("Pedido WhatsApp\nNúmero secundario: 76065806", $notes);
        $this->assertSame($notes, PhoneNumbers::appendSecondaryToNotes($notes, '60758826 / 76065806'));
    }

    public function test_does_not_concatenate_two_numbers_into_one_field(): void
    {
        $this->assertNotSame('6075882676065806', PhoneNumbers::primary('60758826 / 76065806'));
        $this->assertSame(8, strlen((string) PhoneNumbers::primary('60758826 / 76065806')));
    }

    public function test_combines_form_fields_into_stored_phone(): void
    {
        $this->assertSame('60758826 / 76065806', PhoneNumbers::combine('60758826', '76065806'));
        $this->assertSame('60758826', PhoneNumbers::combine('60758826', ''));
        $this->assertNull(PhoneNumbers::combine(null, null));
    }

    public function test_parses_spaced_and_hyphenated_salvadoran_numbers(): void
    {
        $this->assertSame(
            ['60758826', '76065806'],
            PhoneNumbers::tokens('+503 6075-8826 / 7606-5806'),
        );
        $this->assertSame(
            ['60758826', '76065806'],
            PhoneNumbers::tokens('6075 8826 / 7606 5806'),
        );
        $this->assertSame('69968523', PhoneNumbers::primary('503-6996-8523'));
    }
}
