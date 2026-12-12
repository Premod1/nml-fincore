<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'bank_matching_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('priority')->default(10);
            $table->boolean('match_reference')->default(true);
            $table->decimal('amount_tolerance', 18, 4)->default(0);
            $table->unsignedInteger('date_window_days')->default(3);
            $table->string('narration_regex')->nullable();
            $table->string('target_partnerable_type')->nullable();
            $table->unsignedBigInteger('target_partnerable_id')->nullable();
            $table->unsignedTinyInteger('min_confidence')->default(70);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'bank_matching_rules');
    }
};
