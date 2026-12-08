<?php

/**
 * Desglose de ventas por método de entrega (mutuamente excluyente).
 * Se evalúan en orden: la primera regla que coincida gana.
 *
 * Reglas soportadas en "match":
 * - carrier_name / carrier_code: courier o mensajero (case-insensitive)
 * - channel: crm | store | ecommerce
 * - has_shipping: true | false
 * - seller_name: vendedor (case-insensitive)
 * - store_name: tienda POS (case-insensitive)
 * - (vacío): catch-all
 *
 * El Gordito y Pedro Méndez son mensajeros (carriers), no vendedores ni tiendas.
 * settles: el mensajero cobra contra entrega y te liquida total − su envío − comisión.
 */
return [
    [
        'key' => 'local',
        'label' => 'Tienda / HUB',
        'match' => [
            'channel' => 'store',
        ],
    ],
    [
        'key' => 'express',
        'label' => 'Express (T&T)',
        'match' => [
            'carrier_code' => 'EXP-SV',
        ],
    ],
    [
        'key' => 'gordito',
        'label' => 'El Gordito (mensajero)',
        'settles' => true,
        'match' => [
            'carrier_name' => 'EL GORDITO',
        ],
    ],
    [
        'key' => 'pedro',
        'label' => 'Pedro Méndez (mensajero)',
        'settles' => true,
        'match' => [
            'carrier_name' => 'PEDRO MENDEZ',
        ],
    ],
    [
        'key' => 'no_shipping',
        'label' => 'En línea sin envío (retiro)',
        'match' => [
            'channel' => 'crm',
            'has_shipping' => false,
        ],
    ],
    [
        'key' => 'web',
        'label' => 'Tienda web',
        'match' => [
            'channel' => 'ecommerce',
        ],
    ],
    [
        'key' => 'other',
        'label' => 'Otros',
        'match' => [],
    ],
];
