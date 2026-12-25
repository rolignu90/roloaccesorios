<?php

namespace App\Support;

use App\Models\AppSetting;

class StorePayments
{
    /** @var array<string, string> */
    public const METHODS = [
        'whatsapp' => 'Comprar por WhatsApp',
        'cash' => 'Contra entrega',
        'transfer' => 'Transferencia',
        'card' => 'Tarjeta',
    ];

    /**
     * @return list<string>
     */
    public static function enabled(): array
    {
        $cartMode = AppSetting::get('store.sales_mode', 'whatsapp') === 'cart';
        $defaults = [
            'whatsapp' => ! $cartMode,
            'cash' => $cartMode,
            'transfer' => $cartMode,
            'card' => false,
        ];

        $enabled = [];
        foreach (self::METHODS as $method => $label) {
            $stored = AppSetting::get('store.pay_'.$method);
            $on = $stored === null ? $defaults[$method] : $stored === '1';
            if ($on) {
                $enabled[] = $method;
            }
        }

        return $enabled;
    }

    /**
     * @return list<string>
     */
    public static function checkout(): array
    {
        return array_values(array_intersect(self::enabled(), ['cash', 'transfer', 'card']));
    }

    public static function salesMode(): string
    {
        return self::checkout() === [] ? 'whatsapp' : 'cart';
    }
}
