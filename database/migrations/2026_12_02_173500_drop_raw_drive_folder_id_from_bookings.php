<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'raw_drive_folder_id')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('raw_drive_folder_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings') && !Schema::hasColumn('bookings', 'raw_drive_folder_id')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('raw_drive_folder_id', 255)->nullable()->after('total_harga');
            });
        }
    }
};
