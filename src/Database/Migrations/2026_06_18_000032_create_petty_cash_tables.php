<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'petty_cash_funds', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->unsignedBigInteger('petty_cash_account_id');
            $table->unsignedBigInteger('funding_bank_account_id');
            $table->unsignedBigInteger('custodian_user_id')->nullable();
            $table->string('custodian_name')->nullable();
            $table->decimal('float_limit', 18, 4);
            $table->decimal('current_balance', 18, 4);
            $table->decimal('replenishment_threshold', 18, 4)->default(0);
            $table->string('sbu_code', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('petty_cash_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('funding_bank_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
        });

        Schema::create($prefix . 'petty_cash_vouchers', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('fund_id');
            $table->string('voucher_number', 64)->unique();
            $table->date('date');
            $table->unsignedBigInteger('expense_account_id');
            $table->decimal('amount', 18, 4);
            $table->string('payee')->nullable();
            $table->string('receipt_reference')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->boolean('is_replenished')->default(false);
            $table->timestamps();

            $table->foreign('fund_id')->references('id')->on($prefix . 'petty_cash_funds')->onDelete('cascade');
            $table->foreign('expense_account_id')->references('id')->on($prefix . 'accounts')->onDelete('restrict');
            $table->foreign('journal_entry_id')->references('id')->on($prefix . 'journal_entries')->onDelete('set null');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'petty_cash_vouchers');
        Schema::dropIfExists($prefix . 'petty_cash_funds');
    }
};
