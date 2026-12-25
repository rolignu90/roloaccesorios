<?php

use App\Http\Controllers\Api\Agent\McpController;
use App\Http\Controllers\Api\Agent\WhatsAppOrderController;
use App\Http\Controllers\Api\Ecommerce\ComboController;
use App\Http\Controllers\Api\Ecommerce\OrderController;
use App\Http\Controllers\Api\Ecommerce\ProductController;
use App\Http\Controllers\Api\Ecommerce\ShippingCarrierController;
use App\Http\Controllers\Api\Ecommerce\StoreSettingsController;
use App\Http\Controllers\Api\WhatsAppCloudWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('whatsapp')->middleware('throttle:120,1')->group(function () {
    Route::get('webhook', [WhatsAppCloudWebhookController::class, 'verify']);
    Route::post('webhook', [WhatsAppCloudWebhookController::class, 'receive']);
});

Route::prefix('ecommerce/v1')
    ->middleware(['ecommerce.api', 'throttle:60,1'])
    ->group(function () {
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{code}', [ProductController::class, 'show']);
        Route::get('combos', [ComboController::class, 'index']);
        Route::get('shipping-carriers', [ShippingCarrierController::class, 'index']);
        Route::get('settings', [StoreSettingsController::class, 'settings']);
        Route::get('geo', [StoreSettingsController::class, 'geo']);

        Route::post('orders', [OrderController::class, 'store']);
        Route::get('orders/by-number/{number}', [OrderController::class, 'showByNumber']);
        Route::get('orders/{externalOrderId}', [OrderController::class, 'show']);
    });

Route::middleware('throttle:120,1')->group(function () {
    Route::get('mcp', [McpController::class, 'info']);
    Route::post('mcp', [McpController::class, 'handle']);
    Route::get('mcp/{token}', [McpController::class, 'info']);
    Route::post('mcp/{token}', [McpController::class, 'handle']);
});

Route::prefix('agent/v1')
    ->middleware(['agent.api', 'throttle:60,1'])
    ->group(function () {
        Route::get('ping', [WhatsAppOrderController::class, 'ping']);
        Route::get('aliases', [WhatsAppOrderController::class, 'aliases']);
        Route::post('resolve', [WhatsAppOrderController::class, 'resolve']);
        Route::post('parse', [WhatsAppOrderController::class, 'parse']);
        Route::get('whatsapp-inbox', [WhatsAppOrderController::class, 'inbox']);
        Route::post('whatsapp-orders', [WhatsAppOrderController::class, 'store']);
    });
