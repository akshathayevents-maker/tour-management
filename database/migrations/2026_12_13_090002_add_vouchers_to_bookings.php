<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->string('voucher_token', 64)->nullable()->unique());
        Schema::table('booking_items', fn (Blueprint $table) => $table->string('voucher_note', 500)->nullable());
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['voucher_token']);
            $table->dropColumn('voucher_token');
        });
        Schema::table('booking_items', fn (Blueprint $table) => $table->dropColumn('voucher_note'));
    }
};
