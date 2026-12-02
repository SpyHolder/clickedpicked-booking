<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_details') && Schema::hasColumn('booking_details', 'id_package')) {
            Schema::table('booking_details', function (Blueprint $table) {
                $table->dropForeign(['id_package']);
            });

            Schema::table('booking_details', function (Blueprint $table) {
                $table->dropColumn('id_package');
            });
        }

        Schema::dropIfExists('room_packages');
        Schema::dropIfExists('delivery_items');

        if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'id_request')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropForeign(['id_request']);
            });

            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('id_request');
            });
        }

        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }

    public function down(): void
    {
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('room_packages')) {
            Schema::create('room_packages', function (Blueprint $table) {
                $table->id('id_package');
                $table->unsignedBigInteger('id_room');
                $table->decimal('harga', 12, 2);
                $table->string('tipe_harga', 50);
                $table->integer('durasi_menit');
                $table->text('deskripsi_benefit')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign('id_room')->references('id_room')->on('rooms')->cascadeOnDelete();
                $table->index(['id_room', 'is_active']);
            });
        }

        if (Schema::hasTable('booking_details') && !Schema::hasColumn('booking_details', 'id_package')) {
            Schema::table('booking_details', function (Blueprint $table) {
                $table->unsignedBigInteger('id_package')->nullable()->after('id_room');
                $table->foreign('id_package')->references('id_package')->on('room_packages')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('delivery_items')) {
            Schema::create('delivery_items', function (Blueprint $table) {
                $table->id('id_delivery_item');
                $table->unsignedBigInteger('id_delivery');
                $table->unsignedBigInteger('id_photo');

                $table->foreign('id_delivery')->references('id_delivery')->on('photo_deliveries')->cascadeOnDelete();
                $table->foreign('id_photo')->references('id_photo')->on('edited_photos')->restrictOnDelete();
                $table->unique(['id_delivery', 'id_photo']);
            });
        }

        if (Schema::hasTable('payments') && !Schema::hasColumn('payments', 'id_request')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedBigInteger('id_request')->nullable()->after('id_booking');
                $table->foreign('id_request')->references('id_request')->on('photo_edit_requests')->nullOnDelete();
            });
        }
    }
};
