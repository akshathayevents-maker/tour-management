<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->text('lost_reason')->nullable();
            // A month the customer mentioned, kept apart from start_date so
            // a rough answer never turns into an exact departure day.
            $table->date('travel_month')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropColumn(['lost_reason', 'travel_month']);
        });
    }
};
