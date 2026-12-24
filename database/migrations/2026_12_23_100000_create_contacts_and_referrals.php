<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contacts: the people and partners who send a company its business, and who
 * sent which enquiry. Customers and suppliers are linked, never copied: one
 * contact per customer and per supplier, enforced inside each company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->string('organisation')->nullable();
            $table->string('category');
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('city')->nullable();

            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('introduced_by_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->string('introduced_note')->nullable();

            $table->text('notes')->nullable();
            $table->text('preferences')->nullable();
            $table->json('tags')->nullable();
            $table->string('commission_terms', 500)->nullable();

            $table->boolean('is_active')->default(true);
            // Kept in step with the newest interaction, so lists can sort and filter on it.
            $table->timestamp('last_contacted_at')->nullable();

            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();

            // Several contacts may have no customer (NULL), but a customer has at most one contact.
            $table->unique(['company_id', 'customer_id']);
            $table->unique(['company_id', 'supplier_id']);
            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'category']);
            $table->index(['company_id', 'owner_id']);
            $table->index(['company_id', 'is_active', 'last_contacted_at']);
        });

        Schema::create('contact_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->dateTime('happened_at');
            $table->text('summary');
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'contact_id', 'happened_at']);
        });

        // Owed to whoever sent an enquiry. Never part of profit, invoices or supplier money.
        Schema::create('referral_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('owed');
            $table->date('paid_on')->nullable();
            $table->string('paid_method', 50)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One referral, one commission.
            $table->unique(['company_id', 'enquiry_id']);
            $table->index(['company_id', 'contact_id', 'status']);
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->foreignId('referred_by_contact_id')->nullable()->after('lead_id')->constrained('contacts')->nullOnDelete();
            $table->string('referral_type', 30)->nullable()->after('referred_by_contact_id');
            $table->string('source', 30)->nullable()->after('referral_type');
            $table->string('campaign', 100)->nullable()->after('source');
            $table->text('referral_notes')->nullable()->after('campaign');

            $table->index(['company_id', 'referred_by_contact_id', 'created_at']);
            $table->index(['company_id', 'source']);
            $table->index(['company_id', 'campaign']);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('referred_by_contact_id')->nullable()->after('source')->constrained('contacts')->nullOnDelete();
            $table->string('campaign', 100)->nullable()->after('referred_by_contact_id');

            $table->index(['company_id', 'referred_by_contact_id']);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'referred_by_contact_id']);
            $table->dropConstrainedForeignId('referred_by_contact_id');
            $table->dropColumn('campaign');
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'referred_by_contact_id', 'created_at']);
            $table->dropIndex(['company_id', 'source']);
            $table->dropIndex(['company_id', 'campaign']);
            $table->dropConstrainedForeignId('referred_by_contact_id');
            $table->dropColumn(['referral_type', 'source', 'campaign', 'referral_notes']);
        });

        Schema::dropIfExists('referral_commissions');
        Schema::dropIfExists('contact_interactions');
        Schema::dropIfExists('contacts');
    }
};
