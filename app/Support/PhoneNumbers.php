<?php

namespace App\Support;

/**
 * Teléfonos SV para T&T: un solo número en el campo, el resto en observaciones.
 */
class PhoneNumbers
{
    /**
     * @return list<string>
     */
    public static function tokens(?string $phone): array
    {
        preg_match_all('/(?:\+?503[\s\-]*)?(\d[\d\s\-]{6,}\d)/u', (string) $phone, $matches);

        $tokens = [];
        foreach ($matches[1] ?? [] as $raw) {
            $digits = preg_replace('/\D+/', '', (string) $raw) ?: '';
            if (strlen($digits) === 11 && str_starts_with($digits, '503')) {
                $digits = substr($digits, 3);
            }

            $normalized = strlen($digits) >= 8 ? substr($digits, -8) : $digits;
            if (strlen($normalized) < 8 || in_array($normalized, $tokens, true)) {
                continue;
            }

            $tokens[] = $normalized;
        }

        return $tokens;
    }

    public static function primary(?string $phone): ?string
    {
        return self::tokens($phone)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function secondary(?string $phone): array
    {
        return array_values(array_slice(self::tokens($phone), 1));
    }

    public static function secondaryNote(?string $phone): ?string
    {
        $extras = self::secondary($phone);
        if ($extras === []) {
            return null;
        }

        $label = count($extras) === 1 ? 'Número secundario' : 'Números secundarios';

        return $label.': '.implode(' / ', $extras);
    }

    public static function appendSecondaryToNotes(?string $notes, ?string $phone): string
    {
        $notes = trim((string) $notes);
        $extra = self::secondaryNote($phone);
        if ($extra === null) {
            return $notes;
        }
        if ($notes !== '' && str_contains($notes, $extra)) {
            return $notes;
        }

        return trim($notes."\n".$extra);
    }

    public static function combine(?string $primary, ?string $secondary = null): ?string
    {
        $tokens = array_values(array_unique(array_merge(
            self::tokens($primary),
            self::tokens($secondary),
        )));

        return $tokens === [] ? null : implode(' / ', $tokens);
    }
}
