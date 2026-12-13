<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_items', function (Blueprint $table) {
            // Recorded only when a supplier was assigned despite a detected
            // scheduling conflict — who overrode it, when, and why.
            $table->foreignId('conflict_overridden_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('conflict_overridden_at')->nullable()->after('conflict_overridden_by');
            $table->string('conflict_override_reason')->nullable()->after('conflict_overridden_at');
        });
    }

    public function down(): void
    {
        Schema::table('booking_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conflict_overridden_by');
            $table->dropColumn(['conflict_overridden_at', 'conflict_override_reason']);
        });
    }
};
