<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('rooms', 'harga_per_orang')) {
                $table->decimal('harga_per_orang', 12, 2)->default(30000)->after('kapasitas');
            }
            if (!Schema::hasColumn('rooms', 'durasi_menit')) {
                $table->unsignedInteger('durasi_menit')->default(8)->after('harga_per_orang');
            }
            if (!Schema::hasColumn('rooms', 'jeda_booking_menit')) {
                $table->unsignedInteger('jeda_booking_menit')->default(30)->after('durasi_menit');
            }
        });

        // Photo Booth walk-in belum memiliki tarif default sampai diatur oleh admin
        DB::table('rooms')
            ->where('jenis_room', 'photo_booth')
            ->update(['harga_per_orang' => 0]);

        Schema::table('booking_details', function (Blueprint $table) {
            $table->dropForeign(['id_package']);
        });

        Schema::table('booking_details', function (Blueprint $table) {
            $table->unsignedBigInteger('id_package')->nullable()->change();
            if (!Schema::hasColumn('booking_details', 'jam_blok_selesai')) {
                $table->time('jam_blok_selesai')->nullable()->after('jam_selesai');
            }
            if (!Schema::hasColumn('booking_details', 'harga_satuan')) {
                $table->decimal('harga_satuan', 12, 2)->nullable()->after('jumlah_orang');
            }

            $table->foreign('id_package')
                ->references('id_package')
                ->on('room_packages')
                ->nullOnDelete();
        });

        // Backfill data booking lama agar jam blok & harga satuan tetap akurat
        DB::table('booking_details')
            ->whereNull('jam_blok_selesai')
            ->update([
                'jam_blok_selesai' => DB::raw('jam_selesai'),
            ]);
    }

    public function down(): void
    {
        Schema::table('booking_details', function (Blueprint $table) {
            $table->dropForeign(['id_package']);
            if (Schema::hasColumn('booking_details', 'harga_satuan')) {
                $table->dropColumn('harga_satuan');
            }
            if (Schema::hasColumn('booking_details', 'jam_blok_selesai')) {
                $table->dropColumn('jam_blok_selesai');
            }
        });

        Schema::table('rooms', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('rooms', 'jeda_booking_menit') ? 'jeda_booking_menit' : null,
                Schema::hasColumn('rooms', 'durasi_menit') ? 'durasi_menit' : null,
                Schema::hasColumn('rooms', 'harga_per_orang') ? 'harga_per_orang' : null,
            ]));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
