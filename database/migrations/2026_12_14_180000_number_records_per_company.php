<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Booking #12" is now the company's own twelfth booking, not the twelfth of
 * the whole platform. Records made before this keep the number already printed
 * on their papers; the next one follows the company's highest.
 */
return new class extends Migration
{
    private const TABLES = ['leads', 'enquiries', 'customers', 'trips', 'bookings'];

    public function up(): void
    {
        Schema::create('company_counters', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->primary(['company_id', 'kind']);
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('number')->nullable());
            DB::table($name)->update(['number' => DB::raw('id')]);
            Schema::table($name, fn (Blueprint $table) => $table->unique(['company_id', 'number']));

            $this->startCounters($name, DB::table($name)->selectRaw('company_id, max(id) as last_number'));
        }

        $this->startCounters('invoices', DB::table('invoices')->selectRaw('company_id, count(*) as last_number'));
    }

    private function startCounters(string $kind, $query): void
    {
        $query->groupBy('company_id')->get()->each(fn ($row) => DB::table('company_counters')->insert([
            'company_id' => $row->company_id, 'kind' => $kind, 'last_number' => $row->last_number,
        ]));
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['company_id', 'number']);
                $table->dropColumn('number');
            });
        }

        Schema::dropIfExists('company_counters');
    }
};
