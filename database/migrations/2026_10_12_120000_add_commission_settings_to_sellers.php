<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->boolean('commission_enabled')->default(false)->after('commission_percent');
            $table->string('commission_type', 20)->default('percent')->after('commission_enabled');
            $table->decimal('commission_value', 10, 2)->nullable()->after('commission_type');
        });

        DB::table('sellers')
            ->where('commission_percent', '>', 0)
            ->update([
                'commission_enabled' => true,
                'commission_type' => 'percent',
                'commission_value' => DB::raw('commission_percent'),
            ]);

        Schema::table('seller_settlements', function (Blueprint $table) {
            $table->string('commission_type', 20)->nullable()->after('commission_percent');
            $table->decimal('commission_value', 10, 2)->nullable()->after('commission_type');
            $table->foreignId('expense_id')->nullable()->after('notes')->constrained('expenses')->nullOnDelete();
        });

        DB::table('seller_settlements')
            ->where('commission_amount', '>', 0)
            ->update([
                'commission_type' => 'percent',
                'commission_value' => DB::raw('commission_percent'),
            ]);
    }

    public function down(): void
    {
        Schema::table('seller_settlements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
            $table->dropColumn(['commission_type', 'commission_value']);
        });

        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn(['commission_enabled', 'commission_type', 'commission_value']);
        });
    }
};
