<?php

if (! function_exists('money')) {
    /**
     * Format an amount for display: "$1,234.50", "-$12.00".
     * The whole CRM is USD, so the currency code is not repeated on every number.
     */
    function money(float|int|string|null $amount): string
    {
        $symbol = config('pin.currency_symbol', '$');
        $value = round((float) $amount, 2);
        $sign = $value < 0 ? '-' : '';

        return $sign.$symbol.number_format(abs($value), 2);
    }
}

if (! function_exists('vat_rate')) {
    function vat_rate(): float
    {
        return (float) config('sales.vat_rate', 0.13);
    }
}

if (! function_exists('price_with_vat')) {
    function price_with_vat(float|int|string|null $amountWithoutVat): float
    {
        return round((float) $amountWithoutVat * (1 + vat_rate()), 2);
    }
}

if (! function_exists('courier_name')) {
    /**
     * Nombre del sistema del courier conectado ("T&T" tras la migración de Express, o "Sistrack").
     */
    function courier_name(?\App\Models\ShippingCarrier $carrier = null): string
    {
        if ($carrier) {
            return $carrier->courierName();
        }

        static $name = null;

        return $name ??= \App\Models\ShippingCarrier::query()
            ->where('sistrack_enabled', true)
            ->orderBy('id')
            ->first()?->courierName() ?? 'Sistrack';
    }
}

if (! function_exists('price_without_vat')) {
    function price_without_vat(float|int|string|null $amountWithVat): float
    {
        $rate = vat_rate();

        if ($rate <= -1) {
            return round((float) $amountWithVat, 2);
        }

        return round((float) $amountWithVat / (1 + $rate), 2);
    }
}

