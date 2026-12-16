<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A hotel's kind (3 star, resort, homestay) is known once, when the hotel is
// saved, instead of being typed again on every enquiry.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('hotel_category', 100)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('hotel_category');
        });
    }
};
