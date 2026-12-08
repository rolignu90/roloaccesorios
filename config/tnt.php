<?php

return [
    // Couriers cuyas órdenes se cargan en T&T (Express El Salvador / Facilito ERP).
    'carrier_codes' => array_values(array_filter(array_map('trim', explode(',', (string) env('TNT_CARRIER_CODES', 'EXP-SV'))))),
    'template_path' => resource_path('templates/tnt/template-ordenes-tnt.xlsx'),
    'catalog_path' => resource_path('data/tnt_catalog.json'),
    'default_shipping_type' => 'puerta a puerta',
    'default_delivery_type' => env('TNT_DELIVERY_TYPE', 'DOOR_TO_DOOR'),
    'default_origin_agency_id' => (int) env('TNT_ORIGIN_AGENCY_ID', 606), // Hub Ilopango
    'panel_url' => 'https://xpress.facilitoerp.com/tnt/shipments',
];
