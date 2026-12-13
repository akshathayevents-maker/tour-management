<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_lead')->default(false);
            $table->date('date_of_birth')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->string('id_type', 30)->nullable();
            // Text, because the number is stored encrypted.
            $table->text('id_number')->nullable();
            $table->date('id_expires_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['trip_id', 'id']);
            $table->index('company_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travellers');
    }
};
