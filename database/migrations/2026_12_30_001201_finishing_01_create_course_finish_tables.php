<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finishing 域：课程结课（不可变报告 + 结课剩余权益台账）。
 *
 * 拍板口径（状态机与影响矩阵 #15/#16 + 2026-12-30）：
 * - course_finish_balances 扩展为两级「结课剩余权益」（level: course 课程结课 / class 班级结课），
 *   处置动作只接受 pending；
 * - unique(course_id, student_id) 保证一课一人至多一行待处置权益。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_finish_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('finished_at');
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('class_count')->default(0);
            $table->unsignedInteger('settled_students')->default(0);
            $table->decimal('debt_settlement_amount', 10, 2)->default(0)->comment('欠课结算收款');
            $table->decimal('final_monthly_amount', 10, 2)->default(0)->comment('兼容口径：课程结课不代收当月，恒 0');
            $table->decimal('collected_amount', 10, 2)->default(0);
            $table->unsignedInteger('carried_lessons')->default(0);
            $table->unsignedInteger('canceled_installments')->default(0);
            $table->unsignedInteger('voided_schedules')->default(0);
            $table->unsignedInteger('completed_makeups')->default(0);
            $table->unsignedInteger('historical_debt_students')->default(0);
            $table->unsignedInteger('historical_debt_lessons')->default(0);
            $table->decimal('historical_debt_amount', 10, 2)->default(0);
            $table->unsignedInteger('balance_students')->default(0);
            $table->unsignedInteger('balance_lessons')->default(0);
            $table->unsignedInteger('balance_cash_lessons')->default(0);
            $table->unsignedInteger('balance_noncash_lessons')->default(0);
            $table->decimal('balance_cash_amount', 10, 2)->default(0);
            $table->json('stats')->nullable();
            $table->timestamps();
        });

        Schema::create('course_finish_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('course_finish_reports')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->unsignedInteger('lessons');
            $table->unsignedInteger('cash_lessons')->default(0);
            $table->unsignedInteger('noncash_lessons')->default(0);
            $table->decimal('cash_amount', 10, 2)->default(0);
            $table->json('source_snapshot');
            $table->string('status', 16)->default('pending')->comment('pending / transferred / refunded / void');
            $table->string('level', 8)->default('course')->comment('course 课程结课 / class 班级结课');
            $table->foreignId('target_course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignId('target_class_id')->nullable()->constrained('course_classes')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('payment_refunds')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remark', 500)->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'student_id']);
            $table->index('status');
        });

        // courses 补结课元数据（status 列已含 finished，Phase 0 预埋）
        Schema::table('courses', function (Blueprint $table) {
            $table->timestamp('finished_at')->nullable()->after('end_date')->comment('结课时间（status=finished 时写入）');
            $table->foreignId('finished_by')->nullable()->after('finished_at')->constrained('users')->nullOnDelete()->comment('执行结课人');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finished_by');
            $table->dropColumn('finished_at');
        });

        Schema::dropIfExists('course_finish_balances');
        Schema::dropIfExists('course_finish_reports');
    }
};
