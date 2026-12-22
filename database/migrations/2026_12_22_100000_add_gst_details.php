<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional GST details: the company's own registration, a customer's
 * billing details, and a snapshot of both on every invoice so a printed
 * invoice never changes afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('gstin', 15)->nullable();
            $table->string('state_code', 2)->nullable();
            $table->decimal('default_tax_rate', 5, 2)->nullable();
            $table->string('sac_code', 10)->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('billing_name')->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('state_code', 2)->nullable();
            $table->string('billing_address', 500)->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('company_gstin', 15)->nullable();
            $table->string('company_state_code', 2)->nullable();
            $table->string('customer_gstin', 15)->nullable();
            $table->string('place_of_supply', 2)->nullable();
            $table->string('billing_address_snapshot', 500)->nullable();
            $table->string('sac_code', 10)->nullable();
            $table->decimal('cgst_amount', 12, 2)->nullable();
            $table->decimal('sgst_amount', 12, 2)->nullable();
            $table->decimal('igst_amount', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['company_gstin', 'company_state_code', 'customer_gstin', 'place_of_supply', 'billing_address_snapshot', 'sac_code', 'cgst_amount', 'sgst_amount', 'igst_amount']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['billing_name', 'gstin', 'state_code', 'billing_address']);
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['gstin', 'state_code', 'default_tax_rate', 'sac_code']);
        });
    }
};
