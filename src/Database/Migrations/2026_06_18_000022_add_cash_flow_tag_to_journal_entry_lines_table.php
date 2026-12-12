<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'journal_entry_lines', function (Blueprint $table) use ($prefix) {
            $table->string('cash_flow_tag', 64)->nullable()->after('project_code');
            $table->index('cash_flow_tag', $prefix . 'jel_cash_flow_tag_idx');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'journal_entry_lines', function (Blueprint $table) use ($prefix) {
            $table->dropIndex($prefix . 'jel_cash_flow_tag_idx');
            $table->dropColumn('cash_flow_tag');
        });
    }
};
