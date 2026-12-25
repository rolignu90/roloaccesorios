<?php

namespace App\Support;

class WhatsAppGeoCatalog
{
    /**
     * @return array{department: string, municipality: string}|null
     */
    public static function resolve(?string $department, ?string $municipality): ?array
    {
        $department = self::clean($department);
        $municipality = self::clean($municipality);

        if ($department === '' && $municipality === '') {
            return null;
        }

        $statedDepartment = self::canonicalDepartment($department);

        $fromAlias = self::aliasMatch(trim($department.' '.$municipality));
        if ($fromAlias && ($statedDepartment === null || $fromAlias['department'] === $statedDepartment)) {
            return $fromAlias;
        }

        if ($department !== '' && $statedDepartment === null) {
            return null;
        }

        if ($statedDepartment !== null) {
            $muni = self::canonicalMunicipality($statedDepartment, $municipality);
            if ($muni !== null && ElSalvadorGeo::isValidPair($statedDepartment, $muni)) {
                return ['department' => $statedDepartment, 'municipality' => $muni];
            }

            return null;
        }

        if ($municipality === '') {
            return null;
        }

        $muni = self::canonicalMunicipality('', $municipality);
        if ($muni === null) {
            return null;
        }

        $guessed = self::uniqueDepartmentForMunicipality($muni);
        if ($guessed && ElSalvadorGeo::isValidPair($guessed, $muni)) {
            return ['department' => $guessed, 'municipality' => $muni];
        }

        return null;
    }

    /**
     * @return array{department: string, municipality: string, address: string}|null
     */
    public static function guessFromText(string $text): ?array
    {
        $text = self::stripWhatsAppMeta($text);
        $alias = self::aliasMatch($text);
        $department = null;
        $municipality = null;

        foreach (ElSalvadorGeo::departmentNames() as $name) {
            if (self::containsName($text, $name)) {
                $department = $name;
                break;
            }
        }

        $muniPool = $department
            ? ElSalvadorGeo::municipalityNames($department)
            : ElSalvadorGeo::municipalityNames();

        usort($muniPool, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        foreach ($muniPool as $name) {
            if (self::containsName($text, $name)) {
                $municipality = $name;
                break;
            }
        }

        $resolved = self::resolve($department ?? $alias['department'] ?? null, $municipality ?? $alias['municipality'] ?? null);
        if (! $resolved && $alias) {
            $resolved = $alias;
        }
        if (! $resolved) {
            return null;
        }

        return $resolved + ['address' => self::addressFromText($text, $resolved)];
    }

    public static function stripWhatsAppMeta(string $text): string
    {
        $text = preg_replace('/\[[^\]]+\]\s*[^:\n]+:\s*/u', '', $text) ?? $text;
        $text = preg_replace('/\+?503[\s\-]*/u', '', $text) ?? $text;

        return trim($text);
    }

    /**
     * @param  array{department: string, municipality: string}  $geo
     */
    public static function addressFromText(string $text, array $geo): string
    {
        $lines = preg_split('/\R+/u', self::stripWhatsAppMeta($text)) ?: [];
        $keep = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (self::containsName($line, $geo['department']) && mb_strlen($line) <= mb_strlen($geo['department']) + 8) {
                continue;
            }
            if (self::containsName($line, $geo['municipality']) && mb_strlen($line) <= mb_strlen($geo['municipality']) + 8) {
                continue;
            }
            if (WhatsAppProductCatalog::resolveLine($line)) {
                continue;
            }
            if (preg_match('/^\d{8}$/', preg_replace('/\D+/', '', $line) ?? '')) {
                continue;
            }
            if (preg_match('/^total\s*=/iu', $line) || preg_match('/^venta\b/iu', $line)) {
                continue;
            }
            $keep[] = $line;
        }

        if ($keep === []) {
            return '';
        }

        array_shift($keep);

        return trim(implode(', ', $keep));
    }

    /**
     * @return array{department: string, municipality: string}|null
     */
    private static function aliasMatch(string $text): ?array
    {
        $folded = self::fold($text);
        foreach (config('whatsapp.geo_aliases', []) as $needle => $pair) {
            if ($folded !== '' && str_contains($folded, self::fold((string) $needle))) {
                return ['department' => $pair[0], 'municipality' => $pair[1]];
            }
        }

        return null;
    }

    private static function canonicalDepartment(string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        foreach (ElSalvadorGeo::departmentNames() as $candidate) {
            if (self::fold($candidate) === self::fold($name)) {
                return $candidate;
            }
        }

        if (preg_match('/centro$/iu', $name)) {
            $base = trim((string) preg_replace('/\s*centro$/iu', '', $name));

            return self::canonicalDepartment($base);
        }

        return null;
    }

    private static function canonicalMunicipality(string $department, string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        $pool = $department !== ''
            ? ElSalvadorGeo::municipalityNames($department)
            : ElSalvadorGeo::municipalityNames();

        foreach ($pool as $candidate) {
            if (self::fold($candidate) === self::fold($name)) {
                return ElSalvadorGeo::canonicalizeMunicipality($department ?: null, $candidate) ?? $candidate;
            }
        }

        return null;
    }

    private static function uniqueDepartmentForMunicipality(string $municipality): ?string
    {
        $matches = [];

        foreach (ElSalvadorGeo::departments() as $department) {
            foreach ($department['municipalities'] as $row) {
                if (self::fold($row['name']) === self::fold($municipality)) {
                    $matches[$department['name']] = $department['name'];
                }
            }
        }

        if (count($matches) !== 1) {
            return null;
        }

        return array_values($matches)[0];
    }

    private static function containsName(string $haystack, string $name): bool
    {
        $hay = self::fold($haystack);
        $needle = self::fold($name);
        if ($needle === '') {
            return false;
        }

        return str_contains($hay, $needle);
    }

    private static function clean(?string $value): string
    {
        return trim((string) $value);
    }

    private static function fold(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        return (string) preg_replace('/\s+/', ' ', $value);
    }
}
