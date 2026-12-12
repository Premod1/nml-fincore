<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'bank_statement_lines', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('bank_reconciliation_id')->nullable();
            $table->string('format', 20); // ofx, qif, mt940, camt053
            $table->string('external_id', 120)->nullable();
            $table->string('transaction_hash', 64);
            $table->date('transaction_date');
            $table->decimal('amount', 18, 4);
            $table->string('type', 16); // debit (deposit into bank), credit (withdrawal from bank)
            $table->string('reference', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 24)->default('unmatched'); // unmatched, matched, ignored
            $table->unsignedBigInteger('matched_journal_entry_line_id')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->foreign('account_id')->references('id')->on($prefix . 'accounts')->onDelete('cascade');
            $table->foreign('bank_reconciliation_id')->references('id')->on($prefix . 'bank_reconciliations')->onDelete('set null');
            $table->foreign('matched_journal_entry_line_id')->references('id')->on($prefix . 'journal_entry_lines')->onDelete('set null');

            $table->unique(['account_id', 'transaction_hash'], $prefix . 'bank_stmt_acct_hash_unique');
            $table->index(['account_id', 'status', 'transaction_date'], $prefix . 'bank_stmt_lookup_idx');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'bank_statement_lines');
    }
};
