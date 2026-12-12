<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'journal_entries', function (Blueprint $table) use ($prefix) {
            $table->unsignedBigInteger('chain_sequence')->nullable()->after('approved_at');
            $table->string('previous_hash', 64)->nullable()->after('chain_sequence');
            $table->string('entry_hash', 64)->nullable()->after('previous_hash');

            $table->index('chain_sequence', $prefix . 'je_chain_seq_idx');
            $table->index('entry_hash', $prefix . 'je_entry_hash_idx');
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'journal_entries', function (Blueprint $table) use ($prefix) {
            $table->dropIndex($prefix . 'je_chain_seq_idx');
            $table->dropIndex($prefix . 'je_entry_hash_idx');
            $table->dropColumn(['chain_sequence', 'previous_hash', 'entry_hash']);
        });
    }
};
