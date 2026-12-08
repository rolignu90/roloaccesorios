<?php

namespace App\Support;

/**
 * ZPL for 2" × 1" labels, two per row on a 4" roll, 203 dpi.
 * Coordinates were calibrated on the Rongta RP425.
 */
class LabelZpl
{
    private const DOTS_PER_ROW = 812;

    private const ROW_HEIGHT = 203;

    private const LABEL_WIDTH = 406;

    private const TEXT_WIDTH = 386;

    private const BARCODE_HEIGHT = 88;

    /**
     * @param  iterable<int, array<int, object{code: string, name: string}>>  $rows
     */
    public static function rows(iterable $rows): string
    {
        $out = '';
        foreach ($rows as $row) {
            $out .= self::row($row);
        }

        return $out;
    }

    /**
     * @param  array<int, object{code: string, name: string}>  $labels
     */
    public static function row(array $labels): string
    {
        $zpl = "^XA\n^CI28\n^PW".self::DOTS_PER_ROW."\n^LL".self::ROW_HEIGHT."\n^LH0,0\n";

        foreach (array_values($labels) as $i => $label) {
            $x = $i * self::LABEL_WIDTH;
            $textX = $x + 10;
            $code = (string) $label->code;

            $zpl .= '^FO'.$textX.',2^A0N,18,16^FB'.self::TEXT_WIDTH.',2,0,C'.self::field($label->name)."^FS\n";

            if (Code128::supports($code)) {
                $module = self::moduleWidth($code);
                $barcodeWidth = self::modules($code) * $module;
                $barcodeX = $x + max(0, intdiv(self::LABEL_WIDTH - $barcodeWidth, 2));
                $zpl .= '^FO'.$barcodeX.',42^BY'.$module.',3,'.self::BARCODE_HEIGHT.'^BCN,'.self::BARCODE_HEIGHT.',N,N,N'.self::barcodeField($code)."^FS\n";
            }

            $zpl .= '^FO'.$textX.',136^A0N,26,24^FB'.self::TEXT_WIDTH.',1,0,C'.self::field($code)."^FS\n";
        }

        return $zpl."^PQ1\n^XZ\n";
    }

    private static function modules(string $code): int
    {
        return 11 * strlen($code) + 35;
    }

    private static function moduleWidth(string $code): int
    {
        return self::modules($code) * 2 <= self::TEXT_WIDTH ? 2 : 1;
    }

    /** Field data preceded by ^FH so ZPL control characters are sent hex-escaped. */
    private static function field(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value));

        return '^FH^FD'.str_replace(['_', '^', '~'], ['_5F', '_5E', '_7E'], $value);
    }

    /** In ^BC data ">" starts an invocation code; "><" is the literal ">". */
    private static function barcodeField(string $code): string
    {
        return self::field(str_replace('>', '><', $code));
    }
}
