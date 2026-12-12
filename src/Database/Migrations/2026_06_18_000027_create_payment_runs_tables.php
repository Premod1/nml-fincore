<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'payment_runs', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('run_number', 64)->unique();
            $table->date('payment_date');
            $table->date('cutoff_date')->nullable();
            $table->unsignedBigInteger('bank_account_id');
            $table->unsignedBigInteger('ap_account_id');
            $table->string('format', 24)->default('sepa_xml'); // sepa_xml, nacha_ach, csv
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->unsignedInteger('item_count')->default(0);
            $table->string('status', 24)->default('draft'); // draft, dispatched, void
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->longText('file_content')->nullable();
            $table->string('currency', 10)->default('LKR');
            $table->string('sbu_code', 50)->nullable();
            $table->timestamps();

            $table->foreign('bank_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('ap_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('journal_entry_id')->references('id')->on($prefix . 'journal_entries')->onDelete('set null');
        });

        Schema::create($prefix . 'payment_run_items', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('payment_run_id');
            $table->string('vendor_name');
            $table->string('vendor_account', 64);
            $table->string('routing_or_bic', 32)->nullable();
            $table->string('partnerable_type')->nullable();
            $table->unsignedBigInteger('partnerable_id')->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('reference', 120)->nullable();
            $table->timestamps();

            $table->foreign('payment_run_id')->references('id')->on($prefix . 'payment_runs')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'payment_run_items');
        Schema::dropIfExists($prefix . 'payment_runs');
    }
};
