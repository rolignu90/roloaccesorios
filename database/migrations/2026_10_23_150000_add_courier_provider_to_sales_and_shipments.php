<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'logistics_shipments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('courier_provider', 20)->nullable()->after('sistrack_external_id');
            });

            DB::table($table)
                ->whereNotNull('sistrack_external_id')
                ->update(['courier_provider' => 'sistrack']);
        }
    }

    public function down(): void
    {
        foreach (['sales', 'logistics_shipments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('courier_provider');
            });
        }
    }
};
