<?php

namespace App\Http\Controllers\Api\Ecommerce;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\ShippingCarrier;
use App\Support\ElSalvadorGeo;
use App\Support\StorePayments;
use Illuminate\Http\JsonResponse;

class StoreSettingsController extends Controller
{
    public function settings(): JsonResponse
    {
        return response()->json([
            'shipping_amount' => round((float) config('ecommerce.default_shipping_amount'), 2),
            'free_shipping_rule' => 'any_item',
            'carrier_id' => ShippingCarrier::query()->where('is_active', true)->whereKey(config('ecommerce.carrier_id'))->value('id')
                ?? ShippingCarrier::query()->where('is_active', true)->orderBy('id')->value('id'),
            'sales_mode' => StorePayments::salesMode(),
            'payment_methods' => StorePayments::enabled(),
            'whatsapp' => AppSetting::get('store.whatsapp'),
            'transfer_instructions' => AppSetting::get('store.transfer_instructions'),
            'instagram' => AppSetting::get('store.instagram'),
            'facebook' => AppSetting::get('store.facebook'),
            'address' => $address = AppSetting::get('store.address'),
            'hours' => AppSetting::get('store.hours'),
            'maps_url' => AppSetting::get('store.maps_url') ?? ($address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address) : null),
            'waze_url' => AppSetting::get('store.waze_url') ?? ($address ? 'https://waze.com/ul?q='.rawurlencode($address).'&navigate=yes' : null),
        ]);
    }

    public function geo(): JsonResponse
    {
        return response()->json(['data' => ElSalvadorGeo::forJs()]);
    }
}
