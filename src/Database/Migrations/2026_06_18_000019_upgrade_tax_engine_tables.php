<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');

        Schema::table($prefix . 'taxes', function (Blueprint $table) use ($prefix) {
            $table->string('tax_category', 32)->default('output_vat')->after('rate'); // output_vat, input_vat, withholding, reverse_charge, levy
            $table->boolean('is_compound')->default(false)->after('tax_category');
            $table->unsignedInteger('compound_order')->default(1)->after('is_compound');
            $table->unsignedBigInteger('reverse_charge_account_id')->nullable()->after('account_id');

            $table->foreign('reverse_charge_account_id')
                ->references('id')
                ->on($prefix . 'accounts')
                ->onDelete('set null');
        });

        Schema::create($prefix . 'tax_exemptions', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('certificate_number', 80)->unique();
            $table->string('partnerable_type');
            $table->unsignedBigInteger('partnerable_id');
            $table->unsignedBigInteger('tax_id')->nullable(); // null = exempt from all taxes
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->text('reason')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('tax_id')->references('id')->on($prefix . 'taxes')->onDelete('cascade');
            $table->index(['partnerable_type', 'partnerable_id'], $prefix . 'tax_exemp_partner_idx');
        });

        Schema::create($prefix . 'withholding_tax_certificates', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->string('certificate_number', 80)->unique();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('tax_id');
            $table->string('partnerable_type')->nullable();
            $table->unsignedBigInteger('partnerable_id')->nullable();
            $table->date('payment_date');
            $table->decimal('gross_amount', 18, 4);
            $table->decimal('wht_rate', 8, 4);
            $table->decimal('wht_amount', 18, 4);
            $table->decimal('net_paid', 18, 4);
            $table->string('currency', 10)->default('LKR');
            $table->string('status', 32)->default('issued'); // issued, remitted, void
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('journal_entry_id')->references('id')->on($prefix . 'journal_entries')->onDelete('set null');
            $table->foreign('tax_id')->references('id')->on($prefix . 'taxes')->onDelete('restrict');
            $table->index(['payment_date', 'status']);
        });
    }

    public function down(): void
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        Schema::dropIfExists($prefix . 'withholding_tax_certificates');
        Schema::dropIfExists($prefix . 'tax_exemptions');
        Schema::table($prefix . 'taxes', function (Blueprint $table) {
            $table->dropForeign(['reverse_charge_account_id']);
            $table->dropColumn(['tax_category', 'is_compound', 'compound_order', 'reverse_charge_account_id']);
        });
    }
};
