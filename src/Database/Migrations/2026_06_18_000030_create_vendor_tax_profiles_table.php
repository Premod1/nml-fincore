<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'vendor_tax_profiles', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('partnerable_type');
            $table->unsignedBigInteger('partnerable_id');
            $table->string('vendor_name');
            $table->string('tin', 64)->nullable();
            $table->string('classification', 32)->default('1099-NEC'); // 1099-NEC, 1099-MISC, exempt
            $table->string('w9_status', 24)->default('pending'); // pending, received, verified
            $table->decimal('statutory_threshold', 18, 4)->default(600.0000);
            $table->boolean('is_reportable')->default(true);
            $table->timestamps();

            $table->unique(['partnerable_type', 'partnerable_id'], $prefix . 'vendor_tax_partner_unique');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'vendor_tax_profiles');
    }
};
