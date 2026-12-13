<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The staff member who looks after a record. Empty means nobody yet. */
return new class extends Migration
{
    private const TABLES = ['leads', 'customers', 'enquiries', 'trips', 'bookings'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->index(['company_id', 'owner_id']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['company_id', 'owner_id']);
                $table->dropConstrainedForeignId('owner_id');
            });
        }
    }
};
