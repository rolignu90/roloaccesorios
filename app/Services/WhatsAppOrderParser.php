<?php

namespace App\Services;

use App\Support\WhatsAppGeoCatalog;
use App\Support\WhatsAppProductCatalog;

class WhatsAppOrderParser
{
    /**
     * @return array{seller: ?string, orders: list<array<string, mixed>>, warnings: list<string>}
     */
    public function parse(string $text, ?string $seller = null): array
    {
        $seller = $seller ?: $this->sellerFromText($text);
        $chunks = $this->splitOrders($text);
        $orders = [];
        $warnings = [];

        foreach ($chunks as $chunk) {
            $order = $this->parseOne($chunk);
            if ($order === null) {
                $warnings[] = 'No se pudo leer un bloque del pegado.';
                continue;
            }
            $orders[] = $order;
        }

        return [
            'seller' => $seller,
            'orders' => $orders,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseOne(string $text): ?array
    {
        $clean = WhatsAppGeoCatalog::stripWhatsAppMeta($text);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R+/u', $clean) ?: []), fn (string $l) => $l !== ''));
        if ($lines === []) {
            return null;
        }

        $phones = $this->phonesFromText($text);
        $items = [];
        $unresolved = [];
        $name = null;
        $targetTotal = null;

        foreach ($lines as $index => $line) {
            if (preg_match('/^total\s*=\s*\$?\s*(\d+(?:[.,]\d{1,2})?)/iu', $line, $match)) {
                $targetTotal = round((float) str_replace(',', '.', $match[1]), 2);
                continue;
            }
            if (preg_match('/^venta\b/iu', $line)) {
                continue;
            }
            if ($this->isPhoneLine($line)) {
                continue;
            }

            $item = WhatsAppProductCatalog::resolveLine($line);
            if ($item) {
                $items[] = [
                    'query' => $line,
                    'code' => $item['type'] === 'product' ? $item['code'] : null,
                    'combo_code' => $item['type'] === 'combo' ? $item['code'] : null,
                    'quantity' => $item['quantity'],
                    'unit_price_with_vat' => $item['unit_price_with_vat'],
                    'notes' => $item['code'] === 'SLD-VAR-01' ? $line : null,
                ];
                continue;
            }

            if ($name === null && $index === 0 && ! $this->looksLikeGeo($line)) {
                $name = $line;
                continue;
            }

            if ($this->looksLikeGeo($line) || mb_strlen($line) > 40) {
                continue;
            }

            $unresolved[] = $line;
        }

        $geo = WhatsAppGeoCatalog::guessFromText($text);
        if ($name === null) {
            $name = $lines[0] ?? 'Sin nombre';
        }

        $walkIn = $this->isWalkInName($name);

        return [
            'customer' => [
                'name' => $name,
                'phone' => $walkIn ? null : ($phones !== [] ? implode(' / ', $phones) : null),
                'department' => $geo['department'] ?? null,
                'municipality' => $geo['municipality'] ?? null,
                'address' => $geo['address'] ?? null,
            ],
            'items' => $items,
            'target_total' => $targetTotal,
            'walk_in' => $walkIn,
            'unresolved_lines' => $unresolved,
            'raw' => trim($text),
            'notes' => $this->sliderNotes($items),
        ];
    }

    /**
     * @return list<string>
     */
    private function splitOrders(string $text): array
    {
        $parts = preg_split('/\n\s*\n/u', trim($text)) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts)));
        if (count($parts) <= 1) {
            return [trim($text)];
        }

        $withPhone = 0;
        foreach ($parts as $part) {
            if ($this->phonesFromText($part) !== []) {
                $withPhone++;
            }
        }

        if ($withPhone >= 2) {
            return $parts;
        }

        return [trim($text)];
    }

    /**
     * @return list<string>
     */
    private function phonesFromText(string $text): array
    {
        preg_match_all('/(?:\+?503[\s\-]*)?(\d[\d\s\-]{6,}\d)/u', $text, $matches);
        $phones = [];
        foreach ($matches[1] ?? [] as $raw) {
            $digits = preg_replace('/\D+/', '', (string) $raw) ?: '';
            if (strlen($digits) < 8) {
                continue;
            }
            $phones[] = substr($digits, -8);
        }

        return array_values(array_unique($phones));
    }

    private function isPhoneLine(string $line): bool
    {
        $digits = preg_replace('/\D+/', '', $line) ?: '';

        return strlen($digits) >= 8 && strlen($digits) <= 11 && preg_match('/^[\d\s\+\-]+$/', $line);
    }

    private function looksLikeGeo(string $line): bool
    {
        return WhatsAppGeoCatalog::guessFromText($line) !== null;
    }

    private function sellerFromText(string $text): ?string
    {
        if (preg_match('/\b(samantha|marve|fatima|fátima)\b/iu', $text, $match)) {
            return mb_strtolower($match[1]);
        }

        return null;
    }

    private function isWalkInName(string $name): bool
    {
        $expected = (string) config('sales.store.walk_in_customer_name', 'Consumidor final');

        return mb_strtolower(trim($name)) === mb_strtolower($expected);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function sliderNotes(array $items): ?string
    {
        $notes = [];
        foreach ($items as $item) {
            if (($item['code'] ?? null) === 'SLD-VAR-01' && filled($item['notes'] ?? null)) {
                $notes[] = (string) $item['notes'];
            }
        }

        return $notes === [] ? null : implode('; ', $notes);
    }
}
