<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'recognition_schedules', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('code', 64)->unique()->nullable();
            $table->string('name');
            $table->string('type', 32); // deferred_revenue, prepaid_expense
            $table->string('method', 32); // straight_line, daily_pro_rata, milestone
            $table->string('status', 32)->default('active'); // active, paused, completed, terminated
            $table->unsignedBigInteger('deferred_account_id');
            $table->unsignedBigInteger('pnl_account_id');
            $table->decimal('total_amount', 18, 4);
            $table->decimal('recognized_amount', 18, 4)->default(0);
            $table->decimal('remaining_amount', 18, 4);
            $table->string('currency', 10)->default('LKR');
            $table->decimal('exchange_rate', 15, 6)->default(1.000000);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('watermark_date')->nullable();
            $table->string('sbu_code', 50)->nullable();
            $table->string('sourceable_type')->nullable();
            $table->unsignedBigInteger('sourceable_id')->nullable();
            $table->string('partnerable_type')->nullable();
            $table->unsignedBigInteger('partnerable_id')->nullable();
            $table->date('terminated_at')->nullable();
            $table->text('termination_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('deferred_account_id')
                ->references('id')
                ->on($prefix . 'accounts')
                ->onDelete('restrict');

            $table->foreign('pnl_account_id')
                ->references('id')
                ->on($prefix . 'accounts')
                ->onDelete('restrict');

            $table->index(['status', 'type']);
            $table->index(['sourceable_type', 'sourceable_id'], $prefix . 'rec_sched_sourceable_idx');
            $table->index(['sbu_code', 'status']);
        });

        Schema::create($prefix . 'recognition_schedule_lines', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('schedule_id');
            $table->unsignedInteger('sequence');
            $table->date('period_start');
            $table->date('period_end');
            $table->date('scheduled_date');
            $table->unsignedInteger('days_count')->default(0);
            $table->string('milestone_name')->nullable();
            $table->decimal('milestone_percentage', 8, 4)->nullable();
            $table->boolean('is_milestone_completed')->default(false);
            $table->decimal('amount', 18, 4);
            $table->string('status', 32)->default('pending'); // pending, posted, skipped, cancelled
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('schedule_id')
                ->references('id')
                ->on($prefix . 'recognition_schedules')
                ->onDelete('cascade');

            $table->foreign('journal_entry_id')
                ->references('id')
                ->on($prefix . 'journal_entries')
                ->onDelete('set null');

            $table->index(['schedule_id', 'status']);
            $table->index(['status', 'scheduled_date']);
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'recognition_schedule_lines');
        Schema::dropIfExists($prefix . 'recognition_schedules');
    }
};
