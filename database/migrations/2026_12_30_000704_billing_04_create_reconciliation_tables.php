<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 对账批次
        Schema::create('payment_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->nullable();
            $table->date('date_from');
            $table->date('date_to');
            $table->string('source_filename', 200)->nullable();
            $table->unsignedInteger('line_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->unsignedInteger('ignored_count')->default(0);
            $table->unsignedInteger('system_only_count')->default(0);
            $table->decimal('bank_total', 12, 2)->default(0);
            $table->decimal('matched_total', 12, 2)->default(0);
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 对账流水行
        Schema::create('payment_reconciliation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->date('line_date');
            $table->decimal('amount', 10, 2);
            $table->string('transaction_no', 64)->nullable();
            $table->string('payment_method', 12)->nullable();
            $table->string('counterparty', 100)->nullable();
            $table->text('remark')->nullable();
            $table->string('match_status', 12)->default('unmatched');
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('matched_amount', 10, 2)->nullable();
            $table->string('match_note', 200)->nullable();
            $table->timestamps();

            $table->index(['payment_reconciliation_id', 'match_status'], 'recon_line_status_idx');
            $table->index(['payment_reconciliation_id', 'line_date'], 'recon_line_date_idx');
            $table->index('transaction_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reconciliation_lines');
        Schema::dropIfExists('payment_reconciliations');
    }
};
