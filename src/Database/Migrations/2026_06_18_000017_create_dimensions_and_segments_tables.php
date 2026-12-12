<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'accounting_segments', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('dimension', 32); // cost_center, profit_center, department, project
            $table->string('code', 64);
            $table->string('name');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('sbu_code', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['dimension', 'code'], $prefix . 'segments_dim_code_unique');
            $table->index(['dimension', 'is_active']);

            $table->foreign('parent_id')
                ->references('id')
                ->on($prefix . 'accounting_segments')
                ->onDelete('set null');
        });

        Schema::create($prefix . 'segment_budgets', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('dimension', 32);
            $table->string('segment_code', 64);
            $table->unsignedInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('amount', 18, 4);
            $table->string('sbu_code', 50)->nullable();
            $table->timestamps();

            $table->foreign('account_id')
                ->references('id')
                ->on($prefix . 'accounts')
                ->onDelete('cascade');

            $table->unique(
                ['account_id', 'dimension', 'segment_code', 'year', 'month'],
                $prefix . 'seg_budgets_unique'
            );
            $table->index(['dimension', 'segment_code', 'year', 'month'], $prefix . 'seg_budgets_lookup_idx');
        });

        Schema::table($prefix . 'journal_entry_lines', function (Blueprint $table) use ($prefix) {
            $table->string('cost_center_code', 64)->nullable()->after('partnerable_id');
            $table->string('profit_center_code', 64)->nullable()->after('cost_center_code');
            $table->string('department_code', 64)->nullable()->after('profit_center_code');
            $table->string('project_code', 64)->nullable()->after('department_code');

            $table->index('cost_center_code', $prefix . 'jel_cost_center_idx');
            $table->index('profit_center_code', $prefix . 'jel_profit_center_idx');
            $table->index('department_code', $prefix . 'jel_department_idx');
            $table->index('project_code', $prefix . 'jel_project_idx');
        });

        Schema::table($prefix . 'accounts', function (Blueprint $table) {
            $table->json('required_dimensions')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'accounts', function (Blueprint $table) {
            $table->dropColumn('required_dimensions');
        });

        Schema::table($prefix . 'journal_entry_lines', function (Blueprint $table) use ($prefix) {
            $table->dropIndex($prefix . 'jel_cost_center_idx');
            $table->dropIndex($prefix . 'jel_profit_center_idx');
            $table->dropIndex($prefix . 'jel_department_idx');
            $table->dropIndex($prefix . 'jel_project_idx');
            $table->dropColumn([
                'cost_center_code',
                'profit_center_code',
                'department_code',
                'project_code',
            ]);
        });

        Schema::dropIfExists($prefix . 'segment_budgets');
        Schema::dropIfExists($prefix . 'accounting_segments');
    }
};
