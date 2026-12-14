<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Unguessable key of the customer's trip page. Null: no link.
        Schema::table('bookings', fn (Blueprint $table) => $table->string('trip_token', 64)->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['trip_token']);
            $table->dropColumn('trip_token');
        });
    }
};
