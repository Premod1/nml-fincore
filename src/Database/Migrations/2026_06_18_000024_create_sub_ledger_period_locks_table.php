<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'sub_ledger_period_locks', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('fiscal_period_id');
            $table->string('sub_ledger', 32); // ar, ap, inventory, gl
            $table->string('status', 24)->default('open'); // open, soft_closed, hard_closed
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->unsignedBigInteger('reopened_by')->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('fiscal_period_id')
                ->references('id')
                ->on($prefix . 'fiscal_periods')
                ->onDelete('cascade');

            $table->unique(['fiscal_period_id', 'sub_ledger'], $prefix . 'sub_ledger_lock_unique');
        });

        Schema::table($prefix . 'journal_entries', function (Blueprint $table) {
            $table->string('sub_ledger', 32)->nullable()->after('sbu_code');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'journal_entries', function (Blueprint $table) {
            $table->dropColumn('sub_ledger');
        });

        Schema::dropIfExists($prefix . 'sub_ledger_period_locks');
    }
};
