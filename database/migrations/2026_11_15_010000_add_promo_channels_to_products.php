<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('promo_store')->default(true)->after('promo_active');
            $table->boolean('promo_shipping')->default(true)->after('promo_store');
            $table->boolean('promo_web')->default(true)->after('promo_shipping');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['promo_store', 'promo_shipping', 'promo_web']);
        });
    }
};
