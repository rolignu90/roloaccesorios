<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('tnt_exported_at')->nullable()->after('sistrack_status_synced_at');
            $table->string('tnt_export_batch', 40)->nullable()->after('tnt_exported_at');
            $table->index('tnt_exported_at', 'sales_tnt_exported_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_tnt_exported_at_idx');
            $table->dropColumn(['tnt_exported_at', 'tnt_export_batch']);
        });
    }
};
