<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_periods', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name', 200)->default('CV. Maju Bersama');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('scope_key', 40);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('scheme', 32);
            $table->string('base_mode', 32);
            $table->decimal('pph_rate', 7, 4)->default(0);
            $table->decimal('ppn_rate', 7, 4)->default(0);
            $table->string('ppn_mode', 32);
            $table->string('status', 32)->default('draft');
            $table->string('payment_reference', 100)->nullable();
            $table->text('payment_note')->nullable();
            $table->text('reported_note')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('pulled_at')->nullable();
            $table->foreignId('pulled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['scope_key', 'period_start', 'period_end'], 'uq_tax_periods_scope_range');
            $table->index(['branch_id', 'period_start']);
        });

        Schema::create('tax_period_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_period_id')->constrained('tax_periods')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('line_role', 16);
            $table->string('document_number', 100);
            $table->date('document_date');
            $table->string('customer_name')->nullable();
            $table->string('description')->nullable();
            foreach (['gross', 'discount', 'net', 'dpp', 'tax', 'exempt'] as $column) {
                $table->decimal('original_'.$column, 15, 2)->default(0);
                $table->decimal('adjusted_'.$column, 15, 2)->default(0);
                $table->decimal('pending_'.$column, 15, 2)->nullable();
            }
            $table->string('inclusion_status', 16)->default('included');
            $table->string('exclusion_reason')->nullable();
            $table->string('adjustment_reason')->nullable();
            $table->boolean('is_user_touched')->default(false);
            $table->string('sync_status', 32)->default('synced');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tax_period_id', 'source_type', 'source_id'], 'uq_tax_items_source');
            $table->index(['tax_period_id', 'document_date']);
            $table->index('branch_id');
        });

        Schema::create('tax_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_period_id')->constrained('tax_periods')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('direction', 16);
            $table->decimal('amount', 15, 2);
            $table->string('effect', 16);
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tax_period_id', 'branch_id']);
        });

        Schema::create('tax_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_period_id')->constrained('tax_periods')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->timestamps();

            $table->index(['tax_period_id', 'created_at']);
            $table->index('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_audit_logs');
        Schema::dropIfExists('tax_adjustments');
        Schema::dropIfExists('tax_period_items');
        Schema::dropIfExists('tax_periods');
    }
};
