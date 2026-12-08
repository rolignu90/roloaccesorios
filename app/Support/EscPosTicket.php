<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\Store;
use Illuminate\Support\Str;

/**
 * Sale ticket as ESC/POS bytes for 80 mm printers (48 columns, font A).
 * Text is transliterated to ASCII because generic POS-80 code pages vary.
 */
class EscPosTicket
{
    private const WIDTH = 48;

    private string $out = '';

    public static function forSale(Sale $sale, ?Store $store): string
    {
        return (new self)->build($sale, $store);
    }

    private function build(Sale $sale, ?Store $store): string
    {
        $money = fn ($n) => '$'.number_format((float) $n, 2);
        $loose = $sale->items->whereNull('combo_id');
        $comboGroups = $sale->items->whereNotNull('combo_id')->groupBy('combo_id');
        $gross = $sale->items->sum(fn ($item) => price_with_vat($item->unit_price_without_vat) * $item->quantity);
        $discount = max(0, round($gross - (float) $sale->total, 2));
        $methodLabel = config('sales.payment_methods')[$sale->payment_method] ?? $sale->payment_method;

        $this->out = "\x1B@";
        $this->align('center');
        $this->bold(true)->size(2)->line(Str::upper($store?->name ?? config('app.name')))->size(1)->bold(false);
        foreach (array_filter([$store?->address, $store?->phone ? 'Tel. '.$store->phone : null, $store?->tax_id ? 'NIT/NRC '.$store->tax_id : null]) as $line) {
            $this->wrap($line);
        }
        $this->align('left')->separator();

        $this->pair('Ticket', $sale->number);
        $this->pair('Fecha', (string) $sale->sold_at?->format('d/m/Y H:i'));
        if ($sale->seller) {
            $this->pair('Atendio', $sale->seller->name);
        }
        if ($sale->customer && $sale->customer->name !== config('sales.store.walk_in_customer_name', 'Consumidor final')) {
            $this->pair('Cliente', $sale->customer->name);
        }
        if ($sale->status === Sale::STATUS_VOIDED) {
            $this->align('center')->bold(true)->line('*** ANULADA ***')->bold(false)->align('left');
        }
        $this->separator();

        foreach ($loose as $item) {
            $unit = price_with_vat($item->unit_price_without_vat);
            $this->bold(true)->wrap($item->product?->name ?? 'Producto')->bold(false);
            $this->pair('  '.$item->quantity.' x '.$money($unit), $money($unit * $item->quantity));
        }
        foreach ($comboGroups as $lines) {
            $comboGross = $lines->sum(fn ($item) => price_with_vat($item->unit_price_without_vat) * $item->quantity);
            $this->bold(true)->pair('Combo '.$lines->first()->combo?->name, $money($comboGross))->bold(false);
            foreach ($lines as $item) {
                $this->wrap('  '.$item->quantity.' x '.$item->product?->name);
            }
        }
        $this->separator();

        if ($discount > 0.009) {
            $this->pair('Subtotal', $money($gross));
            $this->pair('Descuento', '-'.$money($discount));
        }
        $this->bold(true)->size(2)->pair('TOTAL', $money($sale->total), intdiv(self::WIDTH, 2))->size(1)->bold(false);
        $this->pair('IVA incluido', $money($sale->vat_amount));
        $this->separator();

        $this->pair('Pago', (string) $methodLabel);
        if ($sale->amount_received !== null) {
            $this->pair('Recibido', $money($sale->amount_received));
            $this->pair('Cambio', $money($sale->change_given));
        }
        $this->separator();

        $this->align('center')->wrap($store?->ticketFooter() ?? 'Gracias por su compra!');
        $this->out .= "\n\n\n\n\x1DV\x42\x00";

        return $this->out;
    }

    private function text(string $value): string
    {
        return trim((string) preg_replace('/[^\x20-\x7E]/', '', Str::ascii($value)));
    }

    private function line(string $value): self
    {
        $this->out .= $this->text($value)."\n";

        return $this;
    }

    private function wrap(string $value, int $width = self::WIDTH): self
    {
        foreach (explode("\n", wordwrap($this->text($value), $width, "\n", true)) as $line) {
            $this->out .= $line."\n";
        }

        return $this;
    }

    private function pair(string $left, string $right, int $width = self::WIDTH): self
    {
        $left = $this->text($left);
        $right = $this->text($right);
        $room = $width - strlen($right) - 1;
        if (strlen($left) > $room) {
            $this->wrap($left, $width);
            $left = '';
        }
        $this->out .= str_pad($left, $width - strlen($right)).$right."\n";

        return $this;
    }

    private function separator(): self
    {
        $this->out .= str_repeat('-', self::WIDTH)."\n";

        return $this;
    }

    private function align(string $where): self
    {
        $this->out .= "\x1Ba".chr(['left' => 0, 'center' => 1, 'right' => 2][$where]);

        return $this;
    }

    private function bold(bool $on): self
    {
        $this->out .= "\x1BE".chr($on ? 1 : 0);

        return $this;
    }

    private function size(int $factor): self
    {
        $this->out .= "\x1D!".chr($factor === 2 ? 0x11 : 0x00);

        return $this;
    }
}
