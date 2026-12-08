<?php

namespace App\Support;

class TntAgencies
{
    public const TYPE_DOOR = 'DOOR_TO_DOOR';

    public const TYPE_AGENCY = 'AGENCY_TO_AGENCY';

    public const TYPE_MEETING = 'MEETING_POINT';

    public const TYPE_LABELS = [
        self::TYPE_DOOR => 'Puerta a puerta',
        self::TYPE_AGENCY => 'Agencia a agencia',
        self::TYPE_MEETING => 'Punto de encuentro',
    ];

    public const EXCEL_TYPE_LABELS = [
        self::TYPE_DOOR => 'puerta a puerta',
        self::TYPE_AGENCY => 'agencia a agencia',
        self::TYPE_MEETING => 'punto de encuentro',
    ];

    /** @var list<array{id:int,name:string,department:string,municipality:string}>|null */
    private static ?array $all = null;

    /**
     * @return list<array{id:int,name:string,department:string,municipality:string}>
     */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $path = resource_path('data/tnt_agencies.json');
        $raw = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
        $rows = [];
        foreach (is_array($raw) ? $raw : [] as $row) {
            if (! is_array($row) || empty($row['id'])) {
                continue;
            }
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                'department' => (string) ($row['department'] ?? ''),
                'municipality' => (string) ($row['municipality'] ?? ''),
            ];
        }

        return self::$all = $rows;
    }

    /**
     * @return array{id:int,name:string,department:string,municipality:string}|null
     */
    public static function find(int $id): ?array
    {
        foreach (self::all() as $agency) {
            if ($agency['id'] === $id) {
                return $agency;
            }
        }

        return null;
    }

    public static function name(?int $id): ?string
    {
        if (! $id) {
            return null;
        }

        return self::find($id)['name'] ?? null;
    }

    /**
     * Prefer a branch named "Agencia …" in that municipality over a hub.
     *
     * @return array{id:int,name:string,department:string,municipality:string}|null
     */
    public static function findForMunicipality(?string $municipality, ?string $department = null): ?array
    {
        $muni = self::fold((string) $municipality);
        if ($muni === '') {
            return null;
        }
        $dept = self::fold((string) $department);
        $matches = [];
        foreach (self::all() as $agency) {
            if (self::fold($agency['municipality']) !== $muni) {
                continue;
            }
            if ($dept !== '' && self::fold($agency['department']) !== $dept) {
                continue;
            }
            $matches[] = $agency;
        }
        if ($matches === []) {
            return null;
        }

        usort($matches, function (array $a, array $b): int {
            return self::agencyPreference($a) <=> self::agencyPreference($b);
        });

        return $matches[0];
    }

    /**
     * @return array{id:int,name:string,department:string,municipality:string}|null
     */
    public static function findFromText(string $text, ?string $municipality = null, ?string $department = null): ?array
    {
        $hay = self::fold($text);
        if ($hay === '' || ! str_contains($hay, 'agencia')) {
            return null;
        }

        $named = [];
        foreach (self::all() as $agency) {
            $muni = self::fold($agency['municipality']);
            if ($muni !== '' && str_contains($hay, $muni)) {
                $named[] = $agency;
            }
        }
        if ($named !== []) {
            usort($named, fn (array $a, array $b) => self::agencyPreference($a) <=> self::agencyPreference($b));

            return $named[0];
        }

        return self::findForMunicipality($municipality, $department);
    }

    public static function mentionsAgency(string $text): bool
    {
        return str_contains(self::fold($text), 'agencia');
    }

    public static function normalizeType(?string $type): string
    {
        $type = strtoupper(trim((string) $type));

        return array_key_exists($type, self::TYPE_LABELS) ? $type : self::TYPE_DOOR;
    }

    private static function agencyPreference(array $agency): int
    {
        $name = self::fold($agency['name']);
        if (str_starts_with($name, 'agencia')) {
            return 0;
        }
        if (str_starts_with($name, 'hub')) {
            return 1;
        }

        return 2;
    }

    private static function fold(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($ascii) && $ascii !== '') {
            $value = $ascii;
        }

        return preg_replace('/[^a-z0-9]+/', '', $value) ?? $value;
    }
}
