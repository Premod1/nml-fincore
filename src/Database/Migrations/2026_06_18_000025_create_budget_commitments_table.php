<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'budget_commitments', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('reference', 80)->unique();
            $table->unsignedBigInteger('account_id');
            $table->unsignedInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('sbu_code', 50)->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('status', 24)->default('committed'); // committed, liquidated, released
            $table->text('description')->nullable();
            $table->string('sourceable_type')->nullable();
            $table->unsignedBigInteger('sourceable_id')->nullable();
            $table->timestamps();

            $table->foreign('account_id')->references('id')->on($prefix . 'accounts')->onDelete('cascade');
            $table->index(['account_id', 'year', 'month', 'status'], $prefix . 'budget_commit_lookup_idx');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'budget_commitments');
    }
};
