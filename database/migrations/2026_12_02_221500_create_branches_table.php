<?php

use App\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id('id_branch');
                $table->string('kode_cabang', 50)->unique();
                $table->string('nama_cabang', 100);
                $table->string('nama_studio', 120);
                $table->string('alamat', 255);
                $table->string('kota', 100)->default('Tanjungpinang');
                $table->text('deskripsi')->nullable();
                $table->string('no_whatsapp', 30)->nullable();
                $table->text('google_maps_url')->nullable();
                $table->text('google_maps_embed_url')->nullable();
                $table->string('jam_buka_weekday', 10)->default('13:00');
                $table->string('jam_tutup_weekday', 10)->default('22:00');
                $table->string('jam_buka_weekend', 10)->default('11:00');
                $table->string('jam_tutup_weekend', 10)->default('22:00');
                $table->string('jam_slot_mulai', 10)->default('08:00');
                $table->string('jam_slot_selesai', 10)->default('21:00');
                $table->boolean('bisa_booking')->default(true);
                $table->integer('urutan')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'urutan']);
            });
        }

        if (Schema::hasTable('rooms') && !Schema::hasColumn('rooms', 'id_branch')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->unsignedBigInteger('id_branch')->nullable()->after('cabang');
                $table->foreign('id_branch')->references('id_branch')->on('branches')->nullOnDelete();
                $table->index('id_branch');
            });
        }

        // Isi data awal cabang agar database produksi dan test langsung sinkron
        $now = now();
        foreach (Branch::defaultSeedRows() as $row) {
            DB::table('branches')->updateOrInsert(
                ['kode_cabang' => $row['kode_cabang']],
                array_merge($row, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        if (Schema::hasTable('rooms') && Schema::hasColumn('rooms', 'id_branch')) {
            $branchIds = DB::table('branches')->pluck('id_branch', 'kode_cabang');
            foreach ($branchIds as $code => $branchId) {
                DB::table('rooms')
                    ->where('cabang', $code)
                    ->whereNull('id_branch')
                    ->update(['id_branch' => $branchId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rooms') && Schema::hasColumn('rooms', 'id_branch')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->dropForeign(['id_branch']);
                $table->dropIndex(['id_branch']);
                $table->dropColumn('id_branch');
            });
        }

        Schema::dropIfExists('branches');
    }
};
