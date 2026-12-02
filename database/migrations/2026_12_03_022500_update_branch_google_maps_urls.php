<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branches')) {
            return;
        }

        DB::table('branches')
            ->where('kode_cabang', 'batu_lima')
            ->where(function ($q) {
                $q->whereNull('google_maps_url')
                    ->orWhere('google_maps_url', 'like', '%openstreetmap.org%');
            })
            ->update([
                'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query=Clicked+Picked+Studios+Tanjungpinang',
                'updated_at' => now(),
            ]);

        DB::table('branches')
            ->where('kode_cabang', 'jalan_merdeka')
            ->where(function ($q) {
                $q->whereNull('google_maps_url')
                    ->orWhere('google_maps_url', 'like', '%openstreetmap.org%');
            })
            ->update([
                'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query=Clicked+Picked+Studios+2+Tanjungpinang',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Tidak perlu mengembalikan link ke OpenStreetMap
    }
};
