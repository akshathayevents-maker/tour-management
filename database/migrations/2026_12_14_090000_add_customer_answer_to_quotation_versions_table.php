<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_versions', function (Blueprint $table) {
            // What the customer answered on their own link. Both empty when
            // they have not answered, or staff recorded the answer instead.
            $table->timestamp('customer_accepted_at')->nullable();
            $table->timestamp('change_requested_at')->nullable();
            $table->text('change_request')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotation_versions', function (Blueprint $table) {
            $table->dropColumn(['customer_accepted_at', 'change_requested_at', 'change_request']);
        });
    }
};
