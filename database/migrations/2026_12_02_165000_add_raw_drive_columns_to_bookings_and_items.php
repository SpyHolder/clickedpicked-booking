<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('bookings', 'raw_drive_folder_id')) {
                $table->string('raw_drive_folder_id', 255)->nullable()->after('total_harga');
            }
        });

        Schema::table('edit_request_items', function (Blueprint $table) {
            if (!Schema::hasColumn('edit_request_items', 'drive_file_id')) {
                $table->string('drive_file_id', 255)->nullable()->after('nama_file');
            }
        });
    }

    public function down(): void
    {
        Schema::table('edit_request_items', function (Blueprint $table) {
            if (Schema::hasColumn('edit_request_items', 'drive_file_id')) {
                $table->dropColumn('drive_file_id');
            }
        });

        Schema::table('bookings', function (Blueprint $table) {
            if (Schema::hasColumn('bookings', 'raw_drive_folder_id')) {
                $table->dropColumn('raw_drive_folder_id');
            }
        });
    }
};
