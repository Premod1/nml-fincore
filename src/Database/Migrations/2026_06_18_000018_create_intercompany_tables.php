<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'legal_entities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('functional_currency', 10)->default('LKR');
            $table->string('sbu_code', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create($prefix . 'intercompany_transactions', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('reference', 80)->unique();
            $table->date('date');
            $table->unsignedBigInteger('source_entity_id');
            $table->unsignedBigInteger('target_entity_id');
            $table->string('transaction_type', 32)->default('revenue_expense'); // revenue_expense, loan, transfer, recharge
            $table->decimal('amount', 18, 4);
            $table->string('currency', 10)->default('LKR');
            $table->decimal('exchange_rate', 15, 6)->default(1.000000);
            $table->unsignedBigInteger('source_journal_entry_id')->nullable();
            $table->unsignedBigInteger('target_journal_entry_id')->nullable();
            $table->unsignedBigInteger('due_from_account_id');
            $table->unsignedBigInteger('due_to_account_id');
            $table->unsignedBigInteger('source_counter_account_id');
            $table->unsignedBigInteger('target_counter_account_id');
            $table->boolean('is_eliminated')->default(false);
            $table->string('status', 32)->default('posted'); // posted, eliminated, void
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('source_entity_id')->references('id')->on($prefix . 'legal_entities')->onDelete('restrict');
            $table->foreign('target_entity_id')->references('id')->on($prefix . 'legal_entities')->onDelete('restrict');
            $table->foreign('source_journal_entry_id')->references('id')->on($prefix . 'journal_entries')->onDelete('set null');
            $table->foreign('target_journal_entry_id')->references('id')->on($prefix . 'journal_entries')->onDelete('set null');
            $table->foreign('due_from_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('due_to_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('source_counter_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('target_counter_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');

            $table->index(['date', 'status']);
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'intercompany_transactions');
        Schema::dropIfExists($prefix . 'legal_entities');
    }
};
