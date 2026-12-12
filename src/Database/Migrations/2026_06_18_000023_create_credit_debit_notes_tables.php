<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'credit_debit_notes', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('note_number', 64)->unique();
            $table->string('type', 24); // credit_note (customer), debit_note (vendor)
            $table->date('date');
            $table->string('partnerable_type');
            $table->unsignedBigInteger('partnerable_id');
            $table->unsignedBigInteger('control_account_id');
            $table->unsignedBigInteger('counter_account_id');
            $table->decimal('total_amount', 18, 4);
            $table->decimal('allocated_amount', 18, 4)->default(0);
            $table->decimal('remaining_amount', 18, 4);
            $table->string('currency', 10)->default('LKR');
            $table->decimal('exchange_rate', 15, 6)->default(1.000000);
            $table->text('reason')->nullable();
            $table->string('status', 32)->default('issued'); // issued, partially_allocated, fully_allocated, void
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('sbu_code', 50)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('control_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('counter_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('journal_entry_id')->references('id')->on($prefix . 'journal_entries')->onDelete('set null');
            $table->index(['partnerable_type', 'partnerable_id'], $prefix . 'cdn_partner_idx');
        });

        Schema::create($prefix . 'credit_debit_note_allocations', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('note_id');
            $table->unsignedBigInteger('target_journal_entry_line_id');
            $table->decimal('allocated_amount', 18, 4);
            $table->timestamp('allocated_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('note_id')->references('id')->on($prefix . 'credit_debit_notes')->onDelete('cascade');
            $table->foreign('target_journal_entry_line_id')->references('id')->on($prefix . 'journal_entry_lines')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'credit_debit_note_allocations');
        Schema::dropIfExists($prefix . 'credit_debit_notes');
    }
};
