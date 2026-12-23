<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trip files are encrypted on disk from now on; files saved before stay
 * readable as they are. Each company can choose to have them deleted a
 * number of days after the trip ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_documents', function (Blueprint $table) {
            $table->boolean('encrypted')->default(false);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedSmallInteger('document_retention_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('document_retention_days');
        });

        Schema::table('trip_documents', function (Blueprint $table) {
            $table->dropColumn('encrypted');
        });
    }
};
