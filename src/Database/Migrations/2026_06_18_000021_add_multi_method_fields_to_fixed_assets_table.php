<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'fixed_assets', function (Blueprint $table) {
            $table->string('depreciation_convention', 32)->default('full_month')->after('depreciation_rate'); // full_month, half_year, mid_month
            $table->decimal('total_estimated_units', 18, 4)->nullable()->after('depreciation_convention');
            $table->decimal('units_used', 18, 4)->default(0)->after('total_estimated_units');
            $table->decimal('revaluation_surplus', 18, 4)->default(0)->after('units_used');
            $table->date('disposed_at')->nullable()->after('status');
            $table->decimal('disposal_proceeds', 18, 4)->nullable()->after('disposed_at');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'fixed_assets', function (Blueprint $table) {
            $table->dropColumn([
                'depreciation_convention',
                'total_estimated_units',
                'units_used',
                'revaluation_surplus',
                'disposed_at',
                'disposal_proceeds',
            ]);
        });
    }
};
