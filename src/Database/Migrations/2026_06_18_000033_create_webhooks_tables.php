<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url');
            $table->string('secret', 128);
            $table->json('events'); // ['JournalEntryPosted', ...] or ['*']
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('max_retries')->default(3);
            $table->unsignedTinyInteger('timeout_seconds')->default(10);
            $table->timestamps();
        });

        Schema::create($prefix . 'webhook_deliveries', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('webhook_endpoint_id');
            $table->string('event_name', 64);
            $table->json('payload');
            $table->string('signature', 64);
            $table->string('status', 24)->default('pending'); // pending, delivered, failed
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('response_body')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();

            $table->foreign('webhook_endpoint_id')
                ->references('id')
                ->on($prefix . 'webhook_endpoints')
                ->onDelete('cascade');

            $table->index(['status', 'next_retry_at'], $prefix . 'wh_deliv_retry_idx');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'webhook_deliveries');
        Schema::dropIfExists($prefix . 'webhook_endpoints');
    }
};
