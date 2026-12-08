<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('tnt_delivery_type', 32)->nullable()->after('shipping_carrier_id');
            $table->unsignedInteger('tnt_origin_agency_id')->nullable()->after('tnt_delivery_type');
            $table->unsignedInteger('tnt_destination_agency_id')->nullable()->after('tnt_origin_agency_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['tnt_delivery_type', 'tnt_origin_agency_id', 'tnt_destination_agency_id']);
        });
    }
};
