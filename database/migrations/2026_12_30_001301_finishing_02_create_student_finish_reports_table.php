<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 学员结课不可变快照（矩阵 #15）：操作人/时间/结算报名/逐课程余额构成/提示确认。
        // 存在快照且无 active 报名 = 推导态「离校」（StudentTagResolver 探针自动接通）。
        Schema::create('student_finish_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamp('finished_at');
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            // 结算报名快照：[{enrollment_id, class_name, course_name, billing_mode, collected_amount}]
            $table->json('enrollments_snapshot');
            // 逐课程余额快照：[{course_id, course_name, lessons, cash_lessons, noncash_lessons, cash_amount}]
            $table->json('balances_snapshot');
            // 确认页勾选的提示项：[{type, label}]
            $table->json('warnings_confirmed')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();

            $table->index('finished_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_finish_reports');
    }
};
