<?php

namespace App\Support;

class WhatsAppProductCatalog
{
    /**
     * @return array{code: string, type: string, pair: bool, query: string}|null
     */
    public static function resolve(string $query): ?array
    {
        $query = trim($query);
        if ($query === '') {
            return null;
        }

        $normalized = self::normalizeCode($query);
        if ($normalized !== '') {
            foreach (config('whatsapp.aliases', []) as $alias) {
                $code = self::normalizeCode((string) ($alias['code'] ?? ''));
                if ($code !== '' && $code === $normalized) {
                    return [
                        'code' => (string) $alias['code'],
                        'type' => ($alias['type'] ?? 'product') === 'combo' ? 'combo' : 'product',
                        'pair' => (bool) ($alias['pair'] ?? false),
                        'query' => $query,
                    ];
                }
            }
        }

        foreach (config('whatsapp.aliases', []) as $alias) {
            $pattern = (string) ($alias['pattern'] ?? '');
            if ($pattern === '' || ! preg_match($pattern, $query)) {
                continue;
            }

            return [
                'code' => (string) $alias['code'],
                'type' => ($alias['type'] ?? 'product') === 'combo' ? 'combo' : 'product',
                'pair' => (bool) ($alias['pair'] ?? false),
                'query' => $query,
            ];
        }

        return null;
    }

    /**
     * @return array{code: string, type: string, pair: bool, query: string, quantity: int, unit_price_with_vat: ?float}
     */
    public static function resolveLine(string $line): ?array
    {
        $line = trim($line);
        if ($line === '' || self::isIgnorableLine($line)) {
            return null;
        }

        $match = self::resolve($line);
        if (! $match) {
            return null;
        }

        $quantity = self::quantityFromLine($line);
        if ($match['pair'] && self::lineMentionsPair($line)) {
            $pairs = self::pairCountFromLine($line);
            $quantity = $pairs * 2;
        }

        return $match + [
            'quantity' => $quantity,
            'unit_price_with_vat' => self::priceFromLine($line),
        ];
    }

    public static function isIgnorableLine(string $line): bool
    {
        $line = trim($line);
        if ($line === '') {
            return true;
        }

        if (preg_match('/^total\s*=/iu', $line)) {
            return true;
        }

        if (preg_match('/^\[\d/u', $line)) {
            return true;
        }

        return false;
    }

    public static function quantityFromLine(string $line): int
    {
        if (preg_match('/^\s*(\d+)\s*x\b/iu', $line, $match)) {
            return max(1, (int) $match[1]);
        }

        if (preg_match('/^\s*(\d+)\s+/u', $line, $match)) {
            return max(1, (int) $match[1]);
        }

        if (preg_match('/\bx\s*(\d+)\b/iu', $line, $match)) {
            return max(1, (int) $match[1]);
        }

        return 1;
    }

    public static function priceFromLine(string $line): ?float
    {
        if (! preg_match('/\$\s*(\d+(?:[.,]\d{1,2})?)/u', $line, $match)) {
            return null;
        }

        return round((float) str_replace(',', '.', $match[1]), 2);
    }

    public static function lineMentionsPair(string $line): bool
    {
        return (bool) preg_match('/\bpar(?:es)?\b/iu', $line);
    }

    public static function pairCountFromLine(string $line): int
    {
        if (preg_match('/(\d+)\s*par(?:es)?\b/iu', $line, $match)) {
            return max(1, (int) $match[1]);
        }

        return 1;
    }

    public static function normalizeCode(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', trim($value)));
    }
}
