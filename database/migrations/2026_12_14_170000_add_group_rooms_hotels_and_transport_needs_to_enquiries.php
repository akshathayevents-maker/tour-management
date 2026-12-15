<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->boolean('is_group')->default(false);
            $table->unsignedSmallInteger('rooms')->nullable();
            // Which rides they need, as App\Enums\TransportNeed values.
            $table->json('transport_needs')->nullable();
        });

        // Hotels the customer is interested in. Several, because most people
        // compare a few and longer trips stay in more than one.
        Schema::create('enquiry_hotel', function (Blueprint $table) {
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->primary(['enquiry_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiry_hotel');

        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropColumn(['is_group', 'rooms', 'transport_needs']);
        });
    }
};
