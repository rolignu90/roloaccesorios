<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $storeId = DB::table('stores')
            ->whereRaw('LOWER(name) = ?', ['el gordito'])
            ->value('id');

        if (! $storeId) {
            return;
        }

        $hasSales = DB::table('sales')->where('store_id', $storeId)->exists();
        $hasSessions = DB::table('cash_sessions')->where('store_id', $storeId)->exists();

        if ($hasSales || $hasSessions) {
            DB::table('stores')->where('id', $storeId)->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('stores')->where('id', $storeId)->delete();
    }

    public function down(): void
    {
        $exists = DB::table('stores')
            ->whereRaw('LOWER(name) = ?', ['el gordito'])
            ->exists();

        if ($exists) {
            return;
        }

        $sellerId = DB::table('sellers')
            ->where(function ($query) {
                $query->whereIn('sale_prefix', ['T-', 'T'])
                    ->orWhereRaw('LOWER(name) = ?', ['tienda']);
            })
            ->orderBy('id')
            ->value('id');

        DB::table('stores')->insert([
            'name' => 'El Gordito',
            'ticket_footer' => '¡Gracias por su compra!',
            'seller_id' => $sellerId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
