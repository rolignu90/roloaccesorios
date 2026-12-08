<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('promo_store_type', 20)->nullable()->after('promo_store');
            $table->decimal('promo_store_value', 12, 2)->nullable()->after('promo_store_type');
            $table->string('promo_shipping_type', 20)->nullable()->after('promo_shipping');
            $table->decimal('promo_shipping_value', 12, 2)->nullable()->after('promo_shipping_type');
            $table->string('promo_web_type', 20)->nullable()->after('promo_web');
            $table->decimal('promo_web_value', 12, 2)->nullable()->after('promo_web_type');
        });

        DB::statement("
            UPDATE products SET
                promo_store_type = IF(promo_active = 1 AND promo_store = 1, promo_type, NULL),
                promo_store_value = IF(promo_active = 1 AND promo_store = 1, promo_value, NULL),
                promo_store = IF(promo_active = 1 AND promo_store = 1, 1, 0),
                promo_shipping_type = IF(promo_active = 1 AND promo_shipping = 1, promo_type, NULL),
                promo_shipping_value = IF(promo_active = 1 AND promo_shipping = 1, promo_value, NULL),
                promo_shipping = IF(promo_active = 1 AND promo_shipping = 1, 1, 0),
                promo_web_type = IF(promo_active = 1 AND promo_web = 1, promo_type, NULL),
                promo_web_value = IF(promo_active = 1 AND promo_web = 1, promo_value, NULL),
                promo_web = IF(promo_active = 1 AND promo_web = 1, 1, 0)
        ");
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'promo_store_type',
                'promo_store_value',
                'promo_shipping_type',
                'promo_shipping_value',
                'promo_web_type',
                'promo_web_value',
            ]);
        });
    }
};
