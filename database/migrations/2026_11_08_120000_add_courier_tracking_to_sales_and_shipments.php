<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'logistics_shipments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('courier_tracking_code', 40)->nullable()->after('courier_provider');
                $blueprint->string('courier_tracking_url', 255)->nullable()->after('courier_tracking_code');
                $blueprint->index('courier_tracking_code');
            });
        }
    }

    public function down(): void
    {
        foreach (['sales', 'logistics_shipments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['courier_tracking_code']);
                $blueprint->dropColumn(['courier_tracking_code', 'courier_tracking_url']);
            });
        }
    }
};
