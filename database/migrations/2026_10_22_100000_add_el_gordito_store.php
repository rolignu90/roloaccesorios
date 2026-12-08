<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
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

    public function down(): void
    {
        DB::table('stores')
            ->whereRaw('LOWER(name) = ?', ['el gordito'])
            ->delete();
    }
};
