<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::create($prefix . 'journal_entry_line_tags', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('journal_entry_line_id');
            $table->string('tag_key', 64);
            $table->string('tag_value', 128);
            $table->timestamps();

            $table->foreign('journal_entry_line_id')
                ->references('id')
                ->on($prefix . 'journal_entry_lines')
                ->onDelete('cascade');

            $table->unique(['journal_entry_line_id', 'tag_key'], $prefix . 'jel_tags_unique');
            $table->index(['tag_key', 'tag_value'], $prefix . 'jel_tags_kv_idx');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'journal_entry_line_tags');
    }
};
